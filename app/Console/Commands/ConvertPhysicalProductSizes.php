<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\Storefront\ProductCatalogInvalidation;
use App\Support\ProductSizing;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Move existing physical options to the same persisted sizes used by apparel. */
final class ConvertPhysicalProductSizes extends Command
{
    protected $signature = 'catalog:convert-physical-sizes {--apply : Persist eligible conversions} {--product= : Restrict to one product ID}';
    protected $description = 'Preview or convert physical customization sizes into product quantity groups';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $id = $this->option('product');
        if ($id !== null && (! ctype_digit((string) $id) || (int) $id < 1)) {
            $this->error('Provide a valid product ID.');
            return self::FAILURE;
        }
        $converted = 0;
        $review = 0;
        $cleaned = 0;
        $query = Product::query()->select('id')->when($id !== null, fn ($q) => $q->whereKey((int) $id));
        $query->where(function ($q) {
            $q->whereHas('optionGroups', fn ($g) => $g->where('is_active', true)
                ->where('display_mode', '!=', ProductSizing::QUANTITY_MODE)
                ->where(function ($types) {
                    $types->whereIn('jersey_customization_type', ProductSizing::PHYSICAL_TYPES)
                        ->orWhere('jersey_customization_type', 'like', 'world_cup_%_size_option');
                }))->orWhereHas('sizeGroups.sizes', fn ($s) => $s->where('is_active', true)
                    ->whereIn(DB::raw('LOWER(TRIM(label))'), ['description', 'dimension', 'dimensions']));
        });
        try {
            $query->chunkById(100, function ($products) use ($apply, &$converted, &$review, &$cleaned): void {
                foreach ($products as $row) {
                    $result = DB::transaction(function () use ($row, $apply) {
                        $product = Product::query()->lockForUpdate()->findOrFail($row->id);
                        $product->load(['optionGroups.values', 'sizeGroups.sizes']);
                        $features = $product->optionGroups->where('is_active', true)
                            ->filter(fn ($group) => $group->display_mode !== ProductSizing::QUANTITY_MODE && ProductSizing::physicalType($group->jersey_customization_type))->values();
                        $headers = $product->sizeGroups->where('is_active', true)->flatMap(fn ($group) => $group->sizes->where('is_active', true)
                            ->reject(fn ($size) => ProductSizing::isSizeLabel($size->label)));
                        $scopedPricing = ! empty($product->main_price_scope) || ! empty($product->size_price_tables);
                        $safeHeaders = ! $scopedPricing && ! $headers->contains(fn ($size) => (float) $size->price_adjustment !== 0.0);
                        if ($features->isEmpty()) {
                            if ($headers->isEmpty()) return 'UNCHANGED';
                            if (! $safeHeaders) return 'REVIEW: invalid chart headers with existing charges or scoped prices';
                            if ($apply) {
                                DB::table('product_sizes')->whereIn('id', $headers->pluck('id'))->update(['is_active' => false, 'updated_at' => now()]);
                                \App\Services\Catalog\ProductMarketPricing::refreshManaged($product);
                                ProductCatalogInvalidation::afterCommit();
                            }
                            return 'CLEANUP: '.$headers->count().' invalid size labels (chart data retained)';
                        }
                        if ($features->count() !== 1 || $product->sizeGroups->where('is_active', true)->contains(fn ($g) => $g->sizes->where('is_active', true)->contains(fn ($s) => ProductSizing::isSizeLabel($s->label)))) {
                            return 'REVIEW: multiple physical sources or existing valid sizes; automatic merge could double-count quantities';
                        }
                        if ($scopedPricing || ! $safeHeaders) {
                            return 'REVIEW: existing scoped price tables require explicit size mapping';
                        }
                        $feature = $features->first();
                        $values = $feature->values->where('is_active', true)->values();
                        if (($feature->display_mode ?: 'customer') !== 'customer'
                            || ! in_array($feature->type, ['image', 'swatch', 'buttons', 'select'], true)
                            || $feature->use_as_filter || $feature->catalog_attribute_id
                            || $values->isEmpty() || $values->count() > 200
                            || $values->contains(fn ($v) => ! ProductSizing::isSizeLabel($v->label)
                                || mb_strlen($v->label) > 80 || mb_strlen($v->code) > 80
                                || ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $v->code)
                                || $v->stock_quantity !== null
                                || (($v->charge_type ?? 'per_unit') === 'fixed_order' && (float) $v->price_adjustment !== 0.0))
                            || $values->pluck('code')->unique()->count() !== $values->count()
                            || $values->pluck('label')->unique()->count() !== $values->count()) {
                            return 'REVIEW: unsupported selection, stock, filter, label or fixed-order fee; existing feature retained';
                        }
                        $code = ProductSizing::physicalGroupCode($feature->jersey_customization_type);
                        if ($product->sizeGroups->contains('code', $code)) {
                            return 'REVIEW: target size group already exists';
                        }
                        if ($apply) {
                            // Preserve chart groups and historical snapshots. Deactivate only the converted
                            // feature after the new quantity group and all of its rows have been created.
                            $groupId = DB::table('product_size_groups')->insertGetId([
                                'product_id' => $product->id, 'name' => $feature->name, 'code' => $code,
                                'chart_enabled' => false, 'is_active' => true,
                                'sort_order' => (int) $product->sizeGroups->max('sort_order') + 1,
                                'created_at' => now(), 'updated_at' => now(),
                            ]);
                            DB::table('product_sizes')->insert($values->map(fn ($v, $index) => [
                                'product_size_group_id' => $groupId, 'label' => $v->label, 'code' => $v->code,
                                'price_adjustment' => ($v->charge_type ?? 'per_unit') === 'per_unit' ? $v->price_adjustment : 0,
                                'is_active' => true, 'sort_order' => $index, 'created_at' => now(), 'updated_at' => now(),
                            ])->all());
                            DB::table('product_option_groups')->where('id', $feature->id)->update(['is_active' => false, 'updated_at' => now()]);
                            if ($headers->isNotEmpty()) DB::table('product_sizes')->whereIn('id', $headers->pluck('id'))->update(['is_active' => false, 'updated_at' => now()]);
                            \App\Services\Catalog\ProductMarketPricing::refreshManaged($product);
                            ProductCatalogInvalidation::afterCommit();
                        }
                        return 'ELIGIBLE: '.$feature->name.' ('.$values->count().' sizes)'.($headers->isNotEmpty() ? '; invalid size labels deactivated on apply (chart retained)' : '');
                    });
                    if ($result === 'UNCHANGED') continue;
                    $this->line($row->id.' '.$result);
                    if (str_starts_with($result, 'ELIGIBLE:')) $converted++;
                    elseif (str_starts_with($result, 'CLEANUP:')) $cleaned++;
                    else $review++;
                }
            });
        } finally {
            if ($apply && ($converted + $cleaned) > 0) {
                app(\App\Services\Catalog\CategoryTreeService::class)->flushCache();
            }
        }
        $this->info(($apply ? 'Converted: ' : 'Eligible (no writes): ').$converted.'; header-only cleanup: '.$cleaned.'; manual review: '.$review);
        return self::SUCCESS;
    }
}
