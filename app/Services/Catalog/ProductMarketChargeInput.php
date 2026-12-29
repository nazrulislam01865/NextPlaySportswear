<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Support\ProductSizing;
use Illuminate\Validation\ValidationException;

/** Map original editor fields to stable, persisted product identities, never row positions. */
final class ProductMarketChargeInput
{
    /** @return array<string, array<string, string|null>> */
    public static function collect(Product $product, array $data): array
    {
        $product->loadMissing(['optionGroups.values', 'sizeGroups.sizes', 'productionSpeeds', 'shippingMethods']);
        $enabled = array_values(array_diff($data['market_enabled'] ?? [], [strtoupper((string) $product->currency)]));
        $result = [];
        $existing = null;
        $write = static function (string $key, array $amounts, string $path) use (&$result, $enabled): void {
            foreach ($amounts as $currency => $amount) {
                if (!in_array($currency, $enabled, true)) {
                    throw ValidationException::withMessages([$path.'.'.$currency => 'Choose an enabled market for this amount.']);
                }
                if (array_key_exists($key, $result[$currency] ?? [])) {
                    throw ValidationException::withMessages([$path.'.'.$currency => 'This additional charge appears more than once.']);
                }
                // Null is deliberately not zero: clearing an amount leaves the local book incomplete.
                $result[$currency][$key] = $amount === null || $amount === '' ? null : (string) $amount;
            }
        };

        if ($product->sample_available) $write('sample', $data['market_sample_charges'] ?? [], 'market_sample_charges');
        foreach ($data['option_groups'] ?? [] as $g => $group) {
            $persisted = $product->optionGroups->firstWhere('code', $group['code'] ?? '');
            if (!$persisted || !$persisted->is_active) continue;
            foreach ($group['values'] ?? [] as $v => $value) {
                $amounts = $value['market_price_adjustments'] ?? [];
                if (!$amounts) continue;
                $option = $persisted->values->firstWhere('code', $value['code'] ?? '');
                $path = "option_groups.$g.values.$v.market_price_adjustments";
                if (!$option || !$option->is_active) throw ValidationException::withMessages([$path => 'Choose a valid active product option.']);
                $write('option:'.$persisted->code.':'.$option->code, $amounts, $path);
                if ($persisted->display_mode === ProductSizing::QUANTITY_MODE) {
                    $basis = $option->charge_type ?: 'per_unit';
                    foreach ($amounts as $currency => $amount) {
                        if ($basis === 'fixed_order' && $amount !== null && (float) $amount != 0) {
                            throw ValidationException::withMessages([$path.'.'.$currency => 'Fixed order charges cannot be assigned to individual size quantities.']);
                        }
                    }
                    // The existing quantity feature derives one physical size group from its values.
                    // Its amounts and currency identity must follow the same original editor control.
                    $sizeKey = 'size:'.ProductSizing::featureSizeCode($persisted->jersey_customization_type).':'.$option->code;
                    $write($sizeKey, $basis === 'included' ? array_fill_keys(array_keys($amounts), '0.00') : $amounts, $path);
                }
            }
        }
        foreach ($data['size_groups'] ?? [] as $g => $input) {
            $masterId = (int) ($input['size_option_group_id'] ?? 0);
            $group = $masterId
                ? $product->sizeGroups->firstWhere('size_option_group_id', $masterId)
                : $product->sizeGroups->firstWhere('code', $input['code'] ?? '');
            if (!$group || !$group->is_active) continue;
            if (!($input['has_size_extra_charges'] ?? false)) {
                // Turning off the shared charge toggle means all *enabled* currencies are free.
                // Keep disabled currencies untouched for a future re-enable.
                $existing ??= $product->marketPrices()->whereIn('currency', $enabled)->get()->keyBy('currency');
                foreach ($group->sizes->where('is_active', true) as $size) {
                    $key = 'size:'.$group->code.':'.$size->code;
                    $clear = [];
                    foreach ($enabled as $currency) {
                        if (array_key_exists($key, $existing->get($currency)?->data['adjustments'] ?? [])) {
                            $clear[$currency] = '0.00';
                        }
                    }
                    // A never-authored free size should remain absent; only clear previously saved amounts.
                    $write($key, $clear, "size_groups.$g.has_size_extra_charges");
                }
                continue;
            }
            foreach ($input['size_charges'] ?? [] as $n => $row) {
                $amounts = $row['market_price_adjustments'] ?? [];
                if (!$amounts) continue;
                $path = "size_groups.$g.size_charges.$n.market_price_adjustments";
                $size = $group->sizes->firstWhere('code', $row['code'] ?? '');
                if (!$size || !$size->is_active) throw ValidationException::withMessages([$path => 'Choose a valid active size.']);
                $write('size:'.$group->code.':'.$size->code, $amounts, $path);
            }
        }
        if ($product->production_methods_enabled) {
            foreach ($data['production_speeds'] ?? [] as $n => $row) {
                $amounts = $row['market_price_adjustments'] ?? [];
                if (!$amounts) continue;
                $speed = $product->productionSpeeds->firstWhere('code', $row['code'] ?? '');
                $path = "production_speeds.$n.market_price_adjustments";
                if (!$speed || !$speed->is_active) throw ValidationException::withMessages([$path => 'Choose an active production tier.']);
                $write('production:'.$speed->code.':'.($speed->minimum_quantity ?: 1).':'.($speed->maximum_quantity ?? 'open'), $amounts, $path);
            }
        }
        if ($product->shipping_methods_enabled) {
            foreach ($data['shipping_method_market_charges'] ?? [] as $code => $fields) {
                $method = $product->shippingMethods->firstWhere('code', $code);
                $path = "shipping_method_market_charges.$code.price_adjustment";
                if (!$method || !$method->is_active) throw ValidationException::withMessages([$path => 'Choose an active shipping method.']);
                $write('shipping:'.$method->code.':price_adjustment', $fields['price_adjustment'] ?? [], $path);
            }
        }
        return $result;
    }
}
