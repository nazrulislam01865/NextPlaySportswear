<?php

namespace App\Services\Catalog;

use App\Enums\JerseyCustomizationType;
use App\Models\Product;
use App\Models\ProductFabricPriceTable;
use App\Models\ProductFabricPriceTier;
use App\Models\ProductMarketPrice;
use App\Models\ProductPriceTier;
use App\Services\Storefront\ProductCatalogInvalidation;
use App\Support\MarketContext;
use App\Support\PriceTableUnitPrice;
use App\Support\SizePriceMaster;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

/** Independent price books; a product retains one SKU, stock pool and media set. */
final class ProductMarketPricing
{
    private const CHARGE_RELATIONS = ['optionGroups.values','sizeGroups.sizes','productionSpeeds','shippingMethods'];

    /**
     * Restrict a query to products with a usable (enabled) price book in the market.
     * This is the "genuinely priced here" predicate — used by pricing-dependent views
     * (sale listings, quotes, order integrations), NOT by the public catalogue, which
     * shows every product and renders unpriced ones view-only (see self::apply()).
     */
    public static function forMarket(Builder $products, string $currency): Builder
    {
        if (!isset(MarketContext::markets()[$currency])) return $products->whereRaw('1 = 0');

        // On managed products, absence of a complete enabled book NEVER falls back to another currency.
        return $products->where(static function (Builder $query) use ($currency) {
            $query->where(static fn (Builder $q) => $q->whereNull('products.market_default_currency')->where('products.currency', $currency))
                ->orWhereExists(static fn ($q) => $q->selectRaw('1')->from('product_market_prices as available_price')
                    ->whereColumn('available_price.product_id','products.id')->where('available_price.currency',$currency)
                    ->where('available_price.enabled',true)->where('available_price.ready',true));
        });
    }

    public static function book(Product $product, string $currency): ?ProductMarketPrice
    {
        if (!$product->exists || !MarketContext::isKnown($currency)) return null;
        if ($product->relationLoaded('marketPrices')) return $product->marketPrices->firstWhere('currency',$currency);
        // No price-book rows exist for unmanaged native products. Avoid extra queries on the legacy path.
        if (array_key_exists('market_default_currency',$product->getAttributes()) && $product->market_default_currency === null) return null;
        return $product->marketPrices()->where('currency',$currency)->first();
    }

    /** Recheck independently authored books when older import tools change native assignments or charges. */
    public static function refreshManaged(Product $product): void
    {
        if (!$product->exists) return;
        DB::transaction(static function () use ($product) {
            $source = Product::query()->whereKey($product->getKey())->whereNotNull('market_default_currency')->lockForUpdate()->first();
            if (!$source) return;
            // The caller's outer transaction may already have established a
            // repeatable-read snapshot. After taking the source row lock, use
            // a locking/current read for the actual enabled market selection.
            $active = $source->marketPrices()->where('enabled', true)->orderBy('currency')
                ->lockForUpdate()->pluck('currency')->all();
            self::sync($source, $active, $source->market_default_currency, [], true);
        });
    }

    public static function sync(Product $product, array $enabledCurrencies, string $defaultCurrency, array $books, bool $refresh = false, ?array $localCharges = null): void
    {
        $configured=MarketContext::configuredMarkets();
        $active=MarketContext::markets();
        $codes=array_keys($configured);
        foreach ($enabledCurrencies as $c) if (!is_string($c) || !isset(($refresh ? $configured : $active)[$c])) self::error('market_availability','Unknown or inactive market selection.');
        if (array_diff(array_keys($books),$codes)) self::error('market_books','Unknown price-book currency.');
        if (!in_array($defaultCurrency,$enabledCurrencies,true)) self::error('market_default_currency','Choose a default from the enabled markets.');
        DB::transaction(static function () use ($product,$enabledCurrencies,$defaultCurrency,$books,$codes,$active,$localCharges) {
            $source = Product::query()->whereKey($product->getKey())->lockForUpdate()->firstOrFail();
            $native = strtoupper((string)$source->currency);
            // Read current committed books under the same product lock; an
            // earlier snapshot must not resurrect old regional amounts when
            // deriving readiness for newly changed native options or charges.
            $existing = $source->marketPrices()->orderBy('currency')->lockForUpdate()->get()->keyBy('currency');
            $fields = $billable = $requiredFabric = $validFabric = $validScopes = null;
            // Only applicable, active original charge fields can require local authoring.
            // A paid charge in one enabled price book does not permit an absent amount in another.
            if (array_diff($enabledCurrencies, [$native])) {
                self::loadCurrentChargeInputs($source);
                $fields = self::chargeFields($source);
                $billable = self::chargeFields($source, true);
                foreach ($enabledCurrencies as $enabledCode) {
                    if ($enabledCode === $native || !isset($active[$enabledCode])) continue;
                    $rawData = $books[$enabledCode] ?? ($existing->get($enabledCode)?->data ?? []);
                    $rawCharges = $localCharges === null
                        ? (array) ($rawData['adjustments'] ?? [])
                        : array_replace((array) ($existing->get($enabledCode)?->data['adjustments'] ?? []), $localCharges[$enabledCode] ?? []);
                    foreach ($rawCharges as $key => $amount) {
                        if (isset($billable[$key]) && is_numeric($amount) && (float) $amount != 0) $fields[$key] = $billable[$key];
                    }
                }
            }
            foreach ($codes as $currency) {
                $enabled = in_array($currency,$enabledCurrencies,true);
                $record = $existing->get($currency);
                // Global disable is reversible, independent of the product's own market selection.
                if (!isset($active[$currency])) {
                    if (!$record) continue;
                    $enabled=(bool)$record->enabled;
                    unset($books[$currency]); // globally disabled prices cannot be overwritten from a stale editor
                }
                if ($currency !== $native && !$record && !$enabled && !array_key_exists($currency,$books)) continue;
                if (!$enabled && $record && $currency !== $native && !array_key_exists($currency,$books)) {
                    // Turning a market off must be lossless, including unfinished or orphaned drafts.
                    if ($record->enabled) $record->update(['enabled'=>false]);
                    continue;
                }
                if ($currency === $native) {
                    // Existing relations remain the editable source for the native market.
                    $source->loadMissing(['priceTiers'=>static fn ($relation) => $relation->sharedLock()]);
                    $explicit = PriceTableUnitPrice::startingPrice(['rows'=>$source->price_table_rows ?? [],'highlight_column'=>$source->price_table_highlight_column ?: 1])
                        ?? $source->priceTiers->last()?->unit_price;
                    $display = $explicit ?? $source->base_price;
                    $hasNativePrice = is_numeric($explicit) || (float)$source->base_price > 0;
                    $compare = $source->compare_at_price;
                    $lastDiscount = $source->priceTiers->last()?->compare_at_price;
                    $off = $lastDiscount > 0 && $lastDiscount < $display ? $lastDiscount : $compare;
                    $values = ['data'=>null,'ready'=>$hasNativePrice, 'base_price'=>$source->base_price, 'minimum_quantity'=>$source->minimum_quantity, 'compare_at_price'=>$compare,
                        'listing_price'=>($off > 0 && $off < $display) ? $off : $display];
                } else {
                    $recordData = $books[$currency] ?? ($record?->data ?? []);
                    if (!is_array($recordData)) self::error("market_books.$currency", 'Invalid market price book.');
                    if ($localCharges !== null) {
                        // The new original-field editor is authoritative, not a stale copy in the
                        // price-table tab. Omitted inputs preserve existing authorship; a submitted
                        // null explicitly clears an amount. Legacy clients still use their book.
                        $recordData['adjustments'] = array_replace((array) ($record?->data['adjustments'] ?? []),
                            $localCharges[$currency] ?? []);
                    }
                    // Even a disabled regional draft may be revalidated by a
                    // direct editor. Load the actual current native children
                    // under the source lock before deriving its readiness.
                    self::loadCurrentChargeInputs($source);
                    $source->loadMissing(['fabricPriceTables'=>static fn ($relation) => $relation
                        ->select('id','product_id','jersey_customization_option_id','fabric_key','fabric_code','fabric_label','is_active','sort_order')
                        ->sharedLock()]);
                    $validator = new MarketPriceBookValidator($currency);
                    $fabricSource = self::deriveFabricGeneral($source,$recordData);
                    $data = $validator->normalize($recordData);
                    if ($fabricSource !== null) $data['general_source_fabric']=$fabricSource;
                    $fields ??= self::chargeFields($source);
                    $billable ??= self::chargeFields($source, true);
                    $requiredFabric ??= $source->fabricPriceTables->where('is_active',true)->pluck('fabric_key')->all();
                    $staleFabric = false;
                    if ($data['fabrics']) {
                        $validFabric ??= self::fabricIdentities($source);
                        foreach ($data['fabrics'] as &$f) {
                            if (!isset($validFabric[$f['key']])) { $staleFabric=true; continue; }
                            $f = array_replace($f,$validFabric[$f['key']]);
                        }
                        unset($f);
                    }
                    $staleScope=false;
                    if ($data['main_price_scope'] || $data['size_price_tables']) {
                        $validScopes ??= self::sizeScopes($source);
                        if ($data['main_price_scope']) {
                            $k=$data['main_price_scope']['key'];
                            if (!isset($validScopes[$k])) $staleScope=true;
                            else $data['main_price_scope']=$validScopes[$k];
                        }
                        foreach ($data['size_price_tables'] as &$st) {
                            if (!isset($validScopes[$st['key']])) { $staleScope=true; continue; }
                            $st = array_replace($st,$validScopes[$st['key']]);
                        }
                        unset($st);
                    }
                    $missingCharges = self::missingChargeKeys($fields, $billable, $data['adjustments']);
                    // Keep a machine-readable subset so cart pricing cannot confuse a missing
                    // additional amount with a free one even on an otherwise partial price table.
                    if ($missingCharges) $data['missing_adjustments'] = array_values($missingCharges);
                    $missingFabric = array_diff($requiredFabric,array_column($data['fabrics'],'key'));
                    $issues = [];
                    if (!$validator->complete()) $issues[] = 'Complete the unit prices, shipping cells and tier ranges.';
                    if ($missingCharges) $issues[] = 'Enter local amounts for: '.implode(', ',array_intersect_key($billable,array_flip($missingCharges))).'.';
                    if ($missingFabric) $issues[] = 'Add a local table for each fabric with independent pricing.';
                    if ($staleFabric) $issues[] = 'A fabric table no longer matches an assigned fabric. Choose an available fabric.';
                    if ($staleScope) $issues[] = 'A size table no longer matches an assigned size chart. Choose an available scope.';
                    $data['incomplete_reasons'] = $issues;
                    $base = PriceTableUnitPrice::startingPrice($data['general']);
                    $compare = $data['compare_at_price'];
                    $values = ['data'=>$data,'ready'=>$base !== null && !$issues,'base_price'=>$base,'minimum_quantity'=>self::quantityBounds($data)[0],'compare_at_price'=>$compare,
                        'listing_price'=>($compare > 0 && $compare < $base) ? $compare : $base];
                }
                // Update the exact record from the current locking read.
                // updateOrCreate would perform another, non-locking lookup
                // that can return the outer transaction's older snapshot.
                if ($record) {
                    $record->update(['enabled'=>$enabled]+$values);
                } else {
                    $source->marketPrices()->create(['currency'=>$currency,'enabled'=>$enabled]+$values);
                }
            }
            $source->forceFill(['market_default_currency'=>$defaultCurrency])->save();
            $product->market_default_currency=$defaultCurrency;
            $product->unsetRelation('marketPrices');
            // The pricing service is also called by importers and background tools.
            ProductCatalogInvalidation::afterCommit();
        });
    }

    /** Lock only pricing-write inputs; ordinary catalogue projections retain their read-only queries. */
    private static function loadCurrentChargeInputs(Product $source): void
    {
        // Explicit parent and nested relation constraints are both required:
        // applying a lock just to optionGroups.values would leave the group
        // assignment itself on the transaction's earlier consistent snapshot.
        $current = static fn ($relation) => $relation->sharedLock();
        $source->loadMissing([
            'optionGroups'=>$current,
            'optionGroups.values'=>$current,
            'sizeGroups'=>$current,
            'sizeGroups.sizes'=>$current,
            'productionSpeeds'=>$current,
            'shippingMethods'=>$current,
        ]);
    }

    /** Stable option codes, not auto-increment IDs (existing product editing can recreate child rows). */
    public static function chargeFields(Product $p, bool $includeZero = false): array
    {
        if ($p->exists) $p->loadMissing(self::CHARGE_RELATIONS);
        $fields = [];
        if ($p->sample_available && ($includeZero || (float)$p->sample_charge != 0)) $fields['sample']='Sample charge';
        foreach (($p->getRelations()['optionGroups'] ?? []) as $group) {
            if (!$group->is_active || $group->display_mode === 'hidden') continue;
            foreach ($group->values as $v) {
                if ($v->is_active && $v->charge_type !== 'included' && ($includeZero || (float)$v->price_adjustment != 0)) $fields['option:'.$group->code.':'.$v->code]=$group->name.' · '.$v->label;
            }
        }
        foreach (($p->getRelations()['sizeGroups'] ?? []) as $group) {
            if (!$group->is_active) continue;
            foreach ($group->sizes as $size) {
                if ($size->is_active && ($includeZero || (float)$size->price_adjustment != 0)) $fields['size:'.$group->code.':'.$size->code]=$group->name.' · '.$size->label;
            }
        }
        foreach (($p->getRelations()['productionSpeeds'] ?? []) as $speed) {
            if ($p->production_methods_enabled && $speed->is_active && ($includeZero || (float)$speed->price_adjustment != 0)) {
                $fields[self::speedKey($speed)]=$speed->name.' · production ('.($speed->minimum_quantity ?: 1).'–'.($speed->maximum_quantity ?? '∞').')';
            }
        }
        foreach (($p->getRelations()['shippingMethods'] ?? []) as $method) {
            if (!$p->shipping_methods_enabled || !$method->is_active) continue;
            foreach (self::shippingFields($method) as $field) {
                if ($includeZero ? ($field === 'price_adjustment' || $method->{$field} !== null) : (float)$method->{$field} != 0) $fields['shipping:'.$method->code.':'.$field]=$method->name.' · '.str_replace('_',' ',$field);
            }
        }
        return $fields;
    }

    /** @return list<string> Missing and expressly cleared billable amounts, not free charges. */
    private static function missingChargeKeys(array $required, array $billable, array $adjustments): array
    {
        $missing = [];
        foreach ($billable as $key => $label) {
            if ((isset($required[$key]) || array_key_exists($key, $adjustments)) && !isset($adjustments[$key])) $missing[] = $key;
        }
        return $missing;
    }

    /** With a complete fabric-only book, the actual default fabric supplies the summary; no new price is invented. */
    private static function deriveFabricGeneral(Product $p, array &$book): ?string
    {
        if (!empty($book['general']['rows']) && empty($book['general_source_fabric'])) return null;
        if (empty($book['fabrics']) || !is_array($book['fabrics'])) return null;
        // A previously derived summary must be recalculated if the merchant changes the default or removes a table.
        if (!empty($book['general_source_fabric'])) unset($book['general']);
        $known=self::fabricIdentities($p);
        if (!$known) return null;
        $byKey=[];
        foreach ($book['fabrics'] as $f) {
            if (is_array($f) && is_string($f['key'] ?? null) && !empty($f['rows'])) $byKey[$f['key']]=$f;
        }
        if (array_diff_key($known,$byKey)) return null;
        $defaultKey=null;
        foreach ($p->optionGroups->where('is_active',true) as $g) {
            if (!in_array((string)$g->jersey_customization_type,JerseyCustomizationType::fabricTypeValues(),true)
                && !preg_match('/fabric|material/i',$g->name.' '.$g->code)) continue;
            $active=$g->values->where('is_active',true);
            $v=($g->fixed_value_code ? $active->firstWhere('code',$g->fixed_value_code) : null)
                ?? $active->firstWhere('is_default',true) ?? $active->first();
            if ($v) {
                $defaultKey=$v->jersey_customization_option_id ? 'master:'.$v->jersey_customization_option_id : 'code:'.Str::slug($v->code ?: $v->label);
                break;
            }
        }
        $defaultKey ??= array_key_first($known);
        if (!isset($byKey[$defaultKey])) return null;
        $book['general']=$byKey[$defaultKey];
        return $defaultKey;
    }

    /** Same bounds used by the indexed catalogue facets and by the storefront/cart projection. */
    private static function quantityBounds(array $data): array
    {
        $tiers=$data['general']['price_tiers'] ?? [];
        foreach (array_merge($data['fabrics'] ?? [],$data['size_price_tables'] ?? []) as $scoped) $tiers=array_merge($tiers,$scoped['price_tiers'] ?? []);
        if (!$tiers) return [null,null];
        $caps=array_column($tiers,'max');
        return [min(array_column($tiers,'min')), in_array(null,$caps,true) ? null : max($caps)];
    }

    private static function fabricIdentities(Product $p): array
    {
        $p->loadMissing(['fabricPriceTables','optionGroups.values']);
        $identities=[];
        foreach ($p->fabricPriceTables->where('is_active',true) as $table) {
            $identities[$table->fabric_key]=['label'=>$table->fabric_label,'fabric_code'=>$table->fabric_code,'fabric_id'=>$table->jersey_customization_option_id];
        }
        foreach ($p->optionGroups->where('is_active',true) as $group) {
            if (!in_array((string)$group->jersey_customization_type,JerseyCustomizationType::fabricTypeValues(),true)
                && !preg_match('/fabric|material/i',$group->name.' '.$group->code)) continue;
            foreach ($group->values->where('is_active',true) as $value) {
                $id=$value->jersey_customization_option_id;
                $key=$id ? 'master:'.$id : 'code:'.Str::slug($value->code ?: $value->label);
                $identities[$key]=['label'=>$value->label,'fabric_code'=>$value->code,'fabric_id'=>$id];
            }
        }
        return $identities;
    }

    private static function sizeScopes(Product $p): array
    {
        // The product-owned groups/sizes were already loaded with current
        // shared locks. Shared current locks on the assigned master chart and
        // scope options allow unrelated product editors to read concurrently.
        $p->loadMissing(['sizeGroups.masterGroup'=>static fn ($relation) => $relation->sharedLock()]);
        $options=SizePriceMaster::activeOptions(currentRead: true);
        $byKey=array_column($options,null,'key');
        $assigned=[];
        foreach ($p->sizeGroups->where('is_active',true) as $group) {
            $master=$group->masterGroup;
            if ($master && !$master->is_active) continue;
            $chart=['id'=>$master?->slug ?? $group->code,'label'=>$master?->name ?? $group->name,
                'audience'=>$master?->audience?->value,'sizes'=>$group->sizes->where('is_active',true)->values()->all()];
            foreach (SizePriceMaster::chartKeys($options,$chart) as $key) $assigned[$key]=$byKey[$key];
        }
        return $assigned;
    }

    private static function speedKey($speed): string
    {
        return 'production:'.$speed->code.':'.($speed->minimum_quantity ?: 1).':'.($speed->maximum_quantity ?? 'open');
    }

    private static function shippingFields($method): array
    {
        return ['price_adjustment','base_price','per_item_price','free_shipping_minimum'];
    }

    /**
     * Build a detached representation for existing mappers; never write substituted fields to the product.
     * Detail callers must request full pricing relations; listing callers can project their existing eager loads.
     */
    public static function apply(Product $p, string $currency, bool $detail = false): Product
    {
        if (isset($p->marketProjectionCurrency)) {
            if ($p->marketProjectionCurrency !== $currency) throw new \LogicException('Cannot reuse a product projection across markets.');
            if ($detail && !$p->marketProjectionHasDetails) {
                // Do not lazily add native-priced relations to an abbreviated regional card.
                $source=$p->fresh(['marketPrices']);
                if (!$source) self::unavailable($p);
                return self::apply($source,$currency,true);
            }
            return $p;
        }
        if (!isset(MarketContext::markets()[$currency])) self::unavailable($p);
        $native = strtoupper((string)($p->currency ?? 'USD'));
        $book = self::book($p,$currency);
        $managed = $p->market_default_currency !== null;
        $usableBook = $book !== null && $book->enabled
            && ($native !== $currency || $book->ready); // A blank native base default is not an authored free price.
        // Native market keeps the product's own authored pricing.
        if ($native === $currency && (! $managed || $usableBook)) return $p;
        // No usable regional book for this market: never hide the product. Project it
        // view-only with a blank price table so the storefront disables add-to-cart
        // (while still allowing wishlisting) and the cart refuses to price the line.
        $incomplete = ! $usableBook || ! $book->ready;
        $data = $usableBook ? ($book->data ?? []) : [];
        $table = $data['general'] ?? [];
        if (!is_array($table) || $table === []) {
            $table = ['headers'=>['Quantity','Product price'],'rows'=>[],'ranges'=>[],'price_tiers'=>[],'highlight_column'=>1,'note'=>''];
        }
        if (empty($table['price_tiers'])) $incomplete = true;
        $copy = clone $p;
        $copy->marketProjectionCurrency = $currency;
        $copy->marketProjectionHasDetails = $detail;
        if ($detail) {
            $copy->loadMissing(array_merge(self::CHARGE_RELATIONS, ['fabricPriceTables']));
            // A later legacy import may have added fabric choices or price overrides after publication.
            // Never dispense a generic regional price for a newly distinct, independently priced fabric.
            $needed = $copy->fabricPriceTables->where('is_active',true)->pluck('fabric_key')->all();
            $localKeys = array_column(array_filter($data['fabrics'] ?? [], static fn (array $fabric): bool => !empty($fabric['price_tiers'])), 'key');
            // A book that no longer covers an assigned fabric must never dispense a generic
            // regional price: keep the product view-only (never hidden) so the cart refuses it.
            $missingFabricKeys = array_diff($needed, $localKeys);
            if ($missingFabricKeys) {
                $incomplete = true;
                // Keep the identity, never the native prices, of choices which lack their own regional table.
                $aliases = [];
                foreach ($copy->fabricPriceTables->whereIn('fabric_key', $missingFabricKeys) as $fabric) {
                    $aliases[$fabric->fabric_key] = [];
                    if ($fabric->jersey_customization_option_id) $aliases['master:'.$fabric->jersey_customization_option_id] = [];
                    if (filled($fabric->fabric_code)) $aliases['code:'.Str::slug($fabric->fabric_code)] = [];
                }
                $copy->market_missing_fabric_keys = $aliases;
            }
            $billable = self::chargeFields($copy, true);
            $required = self::chargeFields($copy);
            $missingCharges = self::missingChargeKeys($required, $billable, $data['adjustments'] ?? []);
            $recordedMissing = array_intersect(array_keys($billable), $data['missing_adjustments'] ?? []);
            $copy->market_charge_incomplete = (bool) ($missingCharges || $recordedMissing);
            if ($copy->market_charge_incomplete) $incomplete = true;
        }
        $copy->market_price_incomplete = $incomplete;
        // No enabled book at all for this market (the product used to be hidden here). The
        // storefront still shows it view-only, but the cart treats it as unavailable-in-market
        // rather than repricing a stored line against a blank table.
        $copy->market_unpriced = ! $usableBook;
        $nativeFabricTables = $copy->relationLoaded('fabricPriceTables')
            ? $copy->fabricPriceTables->keyBy('fabric_key') : collect();
        $tiers = $table['price_tiers'];
        [$minimum,$maximum] = self::quantityBounds($data);
        $copy->forceFill([
            'currency'=>$currency,'base_price'=>$usableBook ? $book->base_price : null,'compare_at_price'=>$usableBook ? $book->compare_at_price : null,'cost_price'=>null,
            'minimum_quantity'=>$minimum,
            'maximum_quantity'=>$maximum,
            'price_table_headers'=>$table['headers'],'price_table_rows'=>$table['rows'],'price_table_note'=>$table['note'],
            'price_table_highlight_column'=>$table['highlight_column'],'main_price_scope'=>$data['main_price_scope'] ?? null,
            'size_price_tables'=>$data['size_price_tables'] ?? [],
            'sample_charge'=>self::adjustment($p,'sample',$p->sample_charge,$data,!$incomplete,(bool)$p->sample_available),
        ]);
        $copy->setRelation('priceTiers',self::tiers($tiers,ProductPriceTier::class));
        $fabricTables = [];
        foreach ($data['fabrics'] ?? [] as $i=>$f) {
            $ft = new ProductFabricPriceTable(['product_id'=>$p->getKey(),'fabric_key'=>$f['key'],'fabric_code'=>$f['fabric_code'],
                'jersey_customization_option_id'=>$f['fabric_id'],'fabric_label'=>$f['label'],'is_active'=>true,'sort_order'=>$i,
                'price_table_rows'=>$f['rows'],'price_table_headers'=>$f['headers'],'price_table_ranges'=>$f['ranges'],
                'price_table_highlight_column'=>$f['highlight_column'],'price_table_note'=>$f['note']]);
            if (($existing = $nativeFabricTables->get($f['key'])) !== null) {
                // Preserve the original row's identity for matching real saved options and carts.
                $ft->setAttribute($ft->getKeyName(), $existing->getKey());
            }
            $ft->setRelation('tiers',self::tiers($f['price_tiers'],ProductFabricPriceTier::class)); $fabricTables[]=$ft;
        }
        $copy->setRelation('fabricPriceTables',new Collection($fabricTables));
        foreach (['optionGroups'=>['values','option'],'sizeGroups'=>['sizes','size']] as $relation=>[$children,$type]) {
            if (!$copy->relationLoaded($relation)) continue;
            $groups=[];
            foreach ($copy->{$relation} as $group) {
                $g=clone $group;
                if ($g->relationLoaded($children)) {
                    $values=[];
                    foreach ($g->{$children} as $value) {
                        $v=clone $value; $key=$type.':'.$g->code.':'.$v->code;
                        $v->price_adjustment=self::adjustment($p,$key,$v->price_adjustment,$data,!$incomplete,
                            $g->is_active && $v->is_active && ($type !== 'option' || ($g->display_mode !== 'hidden' && $v->charge_type !== 'included')));
                        $values[]=$v;
                    }
                    $g->setRelation($children,new Collection($values));
                }
                $groups[]=$g;
            }
            $copy->setRelation($relation,new Collection($groups));
        }
        if ($copy->relationLoaded('productionSpeeds')) {
            $items=[];
            foreach ($copy->productionSpeeds as $speed) {
                $s=clone $speed;
                $s->price_adjustment=self::adjustment($p,self::speedKey($s),$s->price_adjustment,$data,!$incomplete,$p->production_methods_enabled && $s->is_active);
                $items[]=$s;
            }
            $copy->setRelation('productionSpeeds',new Collection($items));
        }
        if ($copy->relationLoaded('shippingMethods')) {
            $items=[];
            foreach ($copy->shippingMethods as $method) {
                $m=clone $method;
                foreach (self::shippingFields($m) as $field) {
                    if ($m->{$field} !== null || isset($data['adjustments']['shipping:'.$m->code.':'.$field])) {
                        $m->{$field}=self::adjustment($p,'shipping:'.$m->code.':'.$field,$m->{$field},$data,!$incomplete,$p->shipping_methods_enabled && $m->is_active);
                    }
                }
                $items[]=$m;
            }
            $copy->setRelation('shippingMethods',new Collection($items));
        }
        return $copy;
    }

    private static function tiers(array $tiers, string $class): Collection
    {
        return new Collection(array_map(static fn ($t)=>new $class(['label'=>$t['label'],'minimum_quantity'=>$t['min'],
            'maximum_quantity'=>$t['max'],'unit_price'=>$t['unit'],'compare_at_price'=>$t['compare_at'] ?? null,'savings_label'=>$t['savings_label'] ?? null]),$tiers));
    }

    private static function adjustment(Product $p, string $key, mixed $nativeValue,array $data, bool $strict = true, bool $active = true): string
    {
        if (!$active) return '0.00';
        if (isset($data['adjustments'][$key])) return (string)$data['adjustments'][$key];
        // On a ready book a native extra with no regional amount is a mispricing risk, so stay unavailable.
        // An incomplete (view-only) book is already blocked from checkout, so fall back to 0.00 for display.
        if ($strict && (float)$nativeValue != 0) self::unavailable($p);
        return '0.00';
    }

    private static function unavailable(Product $p): never
    {
        throw (new ModelNotFoundException)->setModel(Product::class,[$p->getKey()]);
    }
    private static function error(string $field,string $message): never
    {
        throw ValidationException::withMessages([$field=>$message]);
    }
}
