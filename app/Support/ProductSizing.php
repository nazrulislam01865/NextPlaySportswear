<?php

namespace App\Support;

class ProductSizing
{
    /**
     * Product profiles without generic Master Data size navigation.
     * The misspelled aliases are kept as defensive guards for old/manual data.
     *
     * @var array<int, string>
     */
    public const EXCLUDED_PRODUCT_PROFILES = [
        'bag',
        'headwear',
        'drinkware',
        'lanyard',
        'lyniard',
        'headband',
    ];

    /**
     * Customization groups with dedicated physical-size Master Data.
     * Keep their existing Master Data navigation instead of duplicating menus.
     *
     * @var array<int, string>
     */
    public const DEDICATED_CUSTOMIZATION_SIZE_PROFILES = [
        'towel',
        'training_vest',
        'silicone_wristband',
        'armsleeve',
        'baseball_belt',
        'fabric_wristband',
        'knitted_gloves',
        'bandana',
        'premium_scarf',
        'wristbands',
    ];

    // Explicit product dimensions only; never include imprint, print, or charge types.
    public const PHYSICAL_TYPES = [
        'shorts_size', 'uniform_size', 'pants_size', 'hoodie_size', 'quarter_zip_size',
        'tank_top_size', 'sweatshirt_size', 'jacket_size', 'bag_size_option', 'beanie_size_option',
        'lanyard_product_size_option', 'headband_size_option', 'silicone_wristband_product_size_option',
        'baseball_belt_size_option', 'towel_size_option', 'armsleeve_size_option', 'fabric_wristband_size_option',
        'wristbands_size_option', 'knitted_gloves_size_option', 'bandana_size_option',
        'training_vest_size_option', 'premium_scarf_size_option',
    ];

    public static function physicalType(?string $type): bool
    {
        return in_array($type, self::PHYSICAL_TYPES, true)
            || ($type !== null && str_starts_with($type, 'world_cup_')
                && str_ends_with($type, '_size_option')
                && \App\Enums\WorldCupCustomizationType::tryFrom($type) !== null);
    }

    public static function physicalGroupCode(string $type): string
    {
        return 'physical-'.str_replace('_', '-', $type);
    }

    public const QUANTITY_MODE = 'quantity';
    public const FEATURE_SIZE_PREFIX = 'feature-size-';

    public static function featureSizeCode(string $type): string
    {
        return self::FEATURE_SIZE_PREFIX.str_replace('_', '-', $type);
    }

    /** Keep order-wide features and per-piece sizes mutually exclusive. */
    public static function featureSizeError(array $group): ?string
    {
        $type = $group['jersey_customization_type'] ?? null;
        if (! is_string($type) || ! self::physicalType($type)) {
            return 'Only physical product size features can control quantities.';
        }
        if (! in_array($group['type'] ?? '', ['image', 'swatch', 'buttons', 'select'], true)) {
            return 'Choose a single-choice input style before using this feature for quantities.';
        }
        $values = $group['values'] ?? [];
        if (! is_array($values) || count($values) > 200) return 'Select valid size items (maximum 200).';
        $codes = $labels = [];
        foreach ($values as $value) {
            if (! is_array($value)) return 'Select valid size items.';
            if (! filter_var($value['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN)) continue;
            $label = $value['label'] ?? null;
            $code = $value['code'] ?? null;
            if (! is_string($label) || ! self::isSizeLabel($label) || mb_strlen($label) > 80
                || ! is_string($code) || mb_strlen($code) > 80 || ! preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $code)
                || isset($codes[$code]) || isset($labels[$label])) {
                return 'Size labels and identifiers must be valid, unique and at most 80 characters.';
            }
            if (($value['stock_quantity'] ?? '') !== '') return 'Stock-limited size features must remain customizable features.';
            $charge = $value['price_adjustment'] ?? 0;
            if (($value['charge_type'] ?? 'per_unit') === 'fixed_order' && is_numeric($charge) && (float) $charge !== 0.0) {
                return 'Fixed per-order charges are not supported for individual size quantities. Keep this as a customizable feature or change the charge basis explicitly.';
            }
            $codes[$code] = true;
            $labels[$label] = true;
        }
        return $codes === [] ? 'Select at least one active size item.' : null;
    }

    /** Derived size group, regenerated only when saving this product. No new master records. */
    public static function featureSizeGroup(array $feature): array
    {
        $entries = $charges = [];
        foreach ($feature['values'] ?? [] as $value) {
            if (! filter_var($value['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN)) continue;
            $entries[] = ['label' => $value['label'], 'code' => $value['code']];
            $charges[$value['code']] = ($value['charge_type'] ?? 'per_unit') === 'per_unit'
                ? (float) ($value['price_adjustment'] ?? 0) : 0;
        }
        return [
            'name' => $feature['name'],
            'code' => self::featureSizeCode($feature['jersey_customization_type']),
            'size_entries' => $entries,
            'size_price_adjustments' => $charges,
            'chart_enabled' => false,
            'is_active' => true,
        ];
    }

    public static function isSizeLabel(?string $label): bool
    {
        return ! in_array(strtolower(trim((string) $label)), ['', 'description', 'dimension', 'dimensions'], true);
    }

    public static function supports(?string $productProfile): bool
    {
        return true; // Every product may have explicitly assigned purchasable sizes.
    }

    public static function supportsMasterDataSizeOptions(?string $productProfile): bool
    {
        $profile = strtolower(trim((string) $productProfile));

        return ! in_array($profile, self::EXCLUDED_PRODUCT_PROFILES, true)
            && ! in_array($profile, self::DEDICATED_CUSTOMIZATION_SIZE_PROFILES, true);
    }
}
