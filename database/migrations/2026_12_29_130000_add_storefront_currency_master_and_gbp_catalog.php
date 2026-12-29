<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Existing native amounts are GBP (merchant-confirmed). Never merge an independently authored
        // GBP price book with the old USD native marker. Stop before changing any catalogue data.
        $nativeUsd = static fn () => DB::table('products')->where('currency', 'USD');
        if (!$this->converted()) $this->assertNoConflict($nativeUsd);
        $columns = [
            'storefront_enabled' => static fn (Blueprint $t) => $t->boolean('storefront_enabled')->default(false),
            'storefront_legacy_gbp_converted' => static fn (Blueprint $t) => $t->boolean('storefront_legacy_gbp_converted')->default(false),
            'storefront_default' => static fn (Blueprint $t) => $t->boolean('storefront_default')->default(false),
            'storefront_region' => static fn (Blueprint $t) => $t->string('storefront_region', 12)->nullable(),
            'storefront_label' => static fn (Blueprint $t) => $t->string('storefront_label', 100)->nullable(),
            'storefront_flag' => static fn (Blueprint $t) => $t->string('storefront_flag', 32)->nullable(),
            'storefront_symbol' => static fn (Blueprint $t) => $t->string('storefront_symbol', 12)->nullable(),
            'storefront_sort_order' => static fn (Blueprint $t) => $t->unsignedInteger('storefront_sort_order')->default(0),
        ];
        foreach ($columns as $name => $definition) {
            if (!Schema::hasColumn('invoice_currencies',$name)) Schema::table('invoice_currencies',$definition);
        }
        $currencyColumn=collect(Schema::getColumns('products'))->firstWhere('name','currency');
        if (trim((string)($currencyColumn['default'] ?? ''),"'\"")!=='GBP') {
            Schema::table('products',static fn (Blueprint $t) => $t->char('currency',3)->default('GBP')->change());
        }

        DB::transaction(function () use ($nativeUsd): void {
            // Lock the durable migration marker together with the conversion so a later replay
            // cannot relabel a new, genuinely USD-authored native catalogue product.
            DB::table('invoice_currencies')->where('code','GBP')->lockForUpdate()->first();
            $presets = [
                'GBP'=>['UK','United Kingdom','🇬🇧','£',10],
                'USD'=>['US','United States','🇺🇸','$',20],
                'EUR'=>['EU','Euro market','🇪🇺','€',30],
                'AUD'=>['AU','Australia','🇦🇺','A$',40],
            ];
            foreach ($presets as $code=>[$region,$label,$flag,$symbol,$sort]) {
                DB::table('invoice_currencies')->where('code',$code)->whereNull('storefront_region')->update([
                    'storefront_enabled'=>true,'storefront_region'=>$region,'storefront_label'=>$label,
                    'storefront_flag'=>$flag,'storefront_symbol'=>$symbol,'storefront_sort_order'=>$sort,
                    'updated_at'=>now(),
                ]);
            }
            // Idempotent seeding: after a successful switch, do not reset the merchant's chosen default.
            if (!DB::table('invoice_currencies')->where('storefront_enabled',true)->where('storefront_default',true)->exists()) {
                DB::table('invoice_currencies')->where('code','GBP')->update(['storefront_enabled'=>true,'storefront_default'=>true]);
            }

            if ($this->converted()) return;
            $this->assertNoConflict($nativeUsd);
            // A managed native marker carries only the index fields, never a separate data payload.
            // Empty placeholder books have no authored monetary or table data. Merge only their
            // availability flag into a native marker, retaining that native marker's prices.
            DB::table('product_market_prices')->where('currency','GBP')->whereIn('product_id',$nativeUsd()->select('id'))
                ->select('id','product_id','enabled')->chunkById(200,function ($rows): void {
                    foreach ($rows as $row) {
                        $native=DB::table('product_market_prices')->where('currency','USD')->where('product_id',$row->product_id);
                        if ($native->exists()) {
                            if ($row->enabled) $native->update(['enabled'=>true]);
                            DB::table('product_market_prices')->where('id',$row->id)->delete();
                        } else {
                            $product=DB::table('products')->where('id',$row->product_id)->first();
                            if ($product->market_default_currency!==null) {
                                DB::table('product_market_prices')->where('id',$row->id)->update(
                                    $this->nativeMarker($product,(bool)$row->enabled || in_array($product->market_default_currency,['GBP','USD'],true)));
                            } else {
                                DB::table('product_market_prices')->where('id',$row->id)->delete();
                            }
                        }
                    }
                });
            DB::table('product_market_prices')->where('currency','USD')->whereIn('product_id',$nativeUsd()->select('id'))->update(['currency'=>'GBP']);
            // Repair a managed native-default product with no marker at all, but never enable a
            // previously unchecked native market when the chosen product default was another currency.
            $nativeUsd()->whereIn('market_default_currency',['GBP','USD'])->whereNotIn('id',
                DB::table('product_market_prices')->where('currency','GBP')->select('product_id'))
                ->chunkById(200,function ($rows): void {
                    foreach ($rows as $product) {
                        DB::table('product_market_prices')->insert(['product_id'=>$product->id,'currency'=>'GBP','created_at'=>now()]
                            + $this->nativeMarker($product,true));
                    }
                });
            $nativeUsd()->where('market_default_currency','USD')->update(['market_default_currency'=>'GBP']);
            $nativeUsd()->update(['currency'=>'GBP']);
            DB::table('invoice_currencies')->where('code','GBP')->update(['storefront_legacy_gbp_converted'=>true]);
            // Money, stock, quantity/fabric/size/shipping tables and immutable financial records are untouched.
        });
        \App\Support\MarketContext::invalidateAvailability();
        app(\App\Services\Storefront\ProductCatalogCacheService::class)->flush();
    }

    private function converted(): bool
    {
        return Schema::hasColumn('invoice_currencies','storefront_legacy_gbp_converted')
            && (bool)DB::table('invoice_currencies')->where('code','GBP')->value('storefront_legacy_gbp_converted');
    }

    private function nativeMarker(object $product,bool $enabled): array
    {
        $tier=DB::table('product_price_tiers')->where('product_id',$product->id)->orderByDesc('minimum_quantity')->first();
        $explicit=\App\Support\PriceTableUnitPrice::startingPrice([
            'rows'=>json_decode($product->price_table_rows ?? '[]',true) ?: [],
            'highlight_column'=>$product->price_table_highlight_column ?: 1,
        ]) ?? ($tier->unit_price ?? null);
        $display=$explicit ?? $product->base_price;
        $compare=$product->compare_at_price;
        $tierDiscount=$tier->compare_at_price ?? null;
        $offer=($tierDiscount>0 && $tierDiscount<$display) ? $tierDiscount : $compare;
        return ['enabled'=>$enabled,'ready'=>is_numeric($explicit)||(float)$product->base_price>0,'base_price'=>$product->base_price,
            'minimum_quantity'=>$product->minimum_quantity,'compare_at_price'=>$compare,
            'listing_price'=>($offer>0&&$offer<$display)?$offer:$display,'data'=>null,'updated_at'=>now()];
    }

    private function assertNoConflict(callable $nativeUsd): void
    {
        $conflicts = [];
        DB::table('product_market_prices')->whereIn('product_id',$nativeUsd()->select('id'))
            ->where(static fn ($q)=>$q->where('currency','GBP')->orWhere(static fn ($w)=>$w->where('currency','USD')->whereNotNull('data')))
            ->chunkById(200,function ($rows) use (&$conflicts): bool {
                foreach ($rows as $row) {
                    if ($row->currency === 'USD' || !$this->isBlankGbp($row)) {
                        $sku=DB::table('products')->where('id',$row->product_id)->value('sku');
                        $conflicts[]=$row->product_id.' ('.$sku.')';
                        if (count($conflicts)>=20) return false;
                    }
                }
                return true;
            });
        if ($conflicts) {
            throw new \RuntimeException('GBP catalogue migration stopped: USD-native products contain independently authored GBP or unexpected native price books. Product IDs/SKUs: '.implode(', ',$conflicts).'. Back up and reconcile these price books explicitly before retrying migration. No authored price books or financial records were deleted.');
        }
    }

    private function isBlankGbp(object $row): bool
    {
        if ($row->ready || $row->base_price !== null || $row->compare_at_price !== null || $row->listing_price !== null || $row->minimum_quantity !== null) return false;
        if ($row->data === null) return true;
        $book=json_decode($row->data,true);
        if (!is_array($book)) return false; // unknown JSON payload is never silently treated as blank
        foreach (['fabrics','size_price_tables','main_price_scope','adjustments','general_source_fabric','compare_at_price'] as $key) {
            if (array_key_exists($key,$book) && $book[$key] !== null && $book[$key] !== '' && $book[$key] !== []) return false;
        }
        // Missing-charge keys are derived readiness diagnostics, never authored
        // prices. Recognize this later metadata without relaxing the explicit
        // amount/table checks above (even an authored zero remains a conflict).
        if (array_key_exists('missing_adjustments', $book)) {
            $missing = $book['missing_adjustments'];
            if (!is_array($missing) || !array_is_list($missing)) return false;
            foreach ($missing as $key) {
                if (!is_string($key) || strlen($key)>350 || !preg_match('/^(?:sample|(?:option|size|production|shipping):.+)$/D', $key)) return false;
            }
        }
        $general=$book['general'] ?? [];
        if (!is_array($general) || array_diff(array_keys($book),['general','fabrics','size_price_tables','main_price_scope','adjustments','compare_at_price','general_source_fabric','incomplete_reasons','missing_adjustments'])) return false;
        $headers=$general['headers'] ?? [];
        $rows=$general['rows'] ?? [];
        $ranges=$general['ranges'] ?? [];
        $defaultRows=count($rows)===1 && is_array($rows[0]) && in_array($rows[0][0] ?? null,['1','1+'],true)
            && count(array_filter(array_slice($rows[0],1),static fn ($cell)=>$cell!==null && trim((string)$cell)!==''))===0
            && count($ranges)===1 && (int)($ranges[0]['minimum_quantity'] ?? 0)===1
            && ($ranges[0]['maximum_quantity'] ?? null)===null;
        return ((!$rows && !$ranges) || $defaultRows) && empty($general['price_tiers']) && empty($general['note'])
            && in_array($headers,[[],['Quantity','Product price'],['Quantity','Price'],['Quantity','Product price','Normal shipping','Urgent shipping']],true)
            && ((int)($general['highlight_column'] ?? 1)===1)
            && !array_diff(array_keys($general),['rows','ranges','price_tiers','note','headers','highlight_column']);
    }

    public function down(): void
    {
        // A reverse label would silently turn later legitimately authored prices into USD.
        throw new \RuntimeException('The GBP catalogue denomination migration is intentionally irreversible. Restore a verified pre-upgrade backup to roll back; do not relabel prices.');
    }
};
