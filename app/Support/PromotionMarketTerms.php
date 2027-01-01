<?php

namespace App\Support;

/** Independently authored promotion amounts. Missing markets have no offer. */
final class PromotionMarketTerms
{
    public static function rules(array $currencies, string $discountType, bool $coupon): array
    {
        $rules = [
            'market_terms' => ['required', 'array:'.implode(',', $currencies), function ($attribute, $rows, $fail) {
                foreach ((array) $rows as $row) {
                    if (is_array($row) && in_array($row['enabled'] ?? null, [true, 1, '1'], true)) {
                        return;
                    }
                }
                $fail('Enable at least one shopping currency.');
            }],
        ];
        $fields = $coupon ? 'enabled,discount_value,minimum_subtotal,maximum_discount' : 'enabled,discount_value,maximum_discount';
        $limit = $coupon ? 'max:999999.99' : 'max:9999999999.99';
        foreach ($currencies as $code) {
            $key = "market_terms.$code";
            $rules[$key] = ['sometimes', "array:$fields"];
            $rules["$key.enabled"] = ["required_with:$key", 'boolean'];
            $active = "exclude_unless:$key.enabled,1,true";
            $rules["$key.discount_value"] = [$active, 'required', 'numeric', 'decimal:0,2', 'gt:0', $discountType === 'percentage' ? 'max:100' : $limit];
            $rules["$key.maximum_discount"] = [$active, $coupon && $discountType === 'percentage' ? 'required' : 'nullable', 'numeric', 'decimal:0,2', $coupon ? 'min:0' : 'gt:0', $limit];
            if ($coupon) {
                $rules["$key.minimum_subtotal"] = [$active, 'nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:999999.99'];
            }
        }

        return $rules;
    }

    /** Return only enabled, validated terms. No implicit copies or exchange rates. */
    public static function normalize(array $validated): array
    {
        $terms = [];
        $amount = static fn ($v): string => number_format((float) $v, 2, '.', '');
        foreach ($validated['market_terms'] as $currency => $row) {
            if (! in_array($row['enabled'] ?? null, [true, 1, '1'], true)) {
                continue;
            }
            $terms[$currency] = [
                'discount_value' => $amount($row['discount_value']),
                'maximum_discount' => isset($row['maximum_discount']) ? $amount($row['maximum_discount']) : null,
            ];
            if (array_key_exists('minimum_subtotal', $row)) {
                $terms[$currency]['minimum_subtotal'] = $amount($row['minimum_subtotal'] ?? 0);
            }
        }

        return $terms;
    }

    /** Compatibility columns represent USD only, never values copied from another market. */
    public static function legacyColumns(array $terms, bool $coupon): array
    {
        $usd = $terms['USD'] ?? [];

        return ['discount_value' => $usd['discount_value'] ?? 0, 'maximum_discount' => $usd['maximum_discount'] ?? null]
            + ($coupon ? ['minimum_subtotal' => $usd['minimum_subtotal'] ?? 0] : []);
    }
}
