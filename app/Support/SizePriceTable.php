<?php

namespace App\Support;

final class SizePriceTable
{
    /** Keep the primary table in its existing storage; attach its scope at read time. */
    public static function withMainTable(array $tables, ?array $scope, array $main): array
    {
        if (empty($scope['key'])) {
            return $tables;
        }
        return array_merge([array_merge($main, $scope)], $tables);
    }

    /** A master-linked size selection takes precedence over a manually chosen tab. */
    public static function selection(array $product, array $quantities, string $requested = ''): array
    {
        $tables = (array) ($product['size_price_tables'] ?? []);
        $scoped = ! empty($product['main_price_scoped']);
        if ($tables === []) {
            return ['key' => '', 'mixed' => false, 'automatic' => false, 'missing_size' => false, 'unavailable' => $scoped];
        }
        $byKey = array_column($tables, null, 'key');
        $hasApplicableTable = false;
        $keys = [];
        $groups = (array) ($product['size_groups'] ?? []);
        foreach ($groups as $group) {
            foreach ((array) ($group['sizes'] ?? []) as $size) {
                $key = '';
                $best = 0;
                foreach ($tables as $table) {
                    $score = self::matchScore($table, $group, $size, (string) ($product['pricing_gender'] ?? $product['gender'] ?? ''));
                    if ($score > $best) {
                        $best = $score;
                        $key = $table['key'];
                    }
                }
                $hasApplicableTable = $hasApplicableTable || $key !== '';
                if ((int) ($quantities[$group['id'].':'.$size['code']] ?? 0) > 0) {
                    $keys[$key] = true;
                }
            }
        }
        // Products with physical sizes must never use a manually requested table.
        // Only actual, valid size quantities can activate a scoped price.
        if ($groups !== []) {
            $mixed = count($keys) > 1;
            return [
                'key' => $mixed ? '' : (string) (array_key_first($keys) ?? ''),
                'mixed' => $mixed,
                'automatic' => true,
                'missing_size' => ($hasApplicableTable || $scoped) && $keys === [],
                'unavailable' => $scoped && isset($keys['']),
            ];
        }
        return ['key' => isset($byKey[$requested]) ? $requested : '', 'mixed' => false, 'automatic' => false, 'missing_size' => false,
            'unavailable' => $scoped && ! isset($byKey[$requested])];
    }

    public static function token(?string $value): string
    {
        $token = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $value)), '-');
        return match ($token) {
            'male', 'man', 'mens', 'men-s' => 'men',
            'female', 'woman', 'womens', 'women-s' => 'women',
            'kid', 'child', 'children' => 'kids',
            'young', 'young-youth' => 'youth',
            'toddlers' => 'toddler',
            default => $token,
        };
    }

    /** Match a category by the chart's full identity, not an arbitrary substring.
     * Product-specific/legacy charts may have no master audience at all.
     */
    private static function chartCategoryToken(?string $value): string
    {
        $token = self::token($value);
        return self::token(preg_replace('/-(?:size-charts?|size-groups?|size-guides?|size-tables?)$/', '', $token));
    }

    /** Generic size code wins over category; existing chart-linked scopes remain readable. */
    public static function matchScore(array $table, array $group, array $size, string $productGender = ''): int
    {
        if (empty($table['scope_type'])) {
            if ((int) ($table['group_id'] ?? 0) !== (int) ($group['master_group_id'] ?? 0)) return 0;
            $code = (string) ($table['size_code'] ?? '');
            return $code === '' ? 2 : ($code === (string) $size['code'] ? 4 : 0);
        }
        $token = (string) ($table['match_token'] ?? '');
        if ($token === '') return 0;
        if ($table['scope_type'] === 'size' && in_array($token, [self::token($size['code'] ?? ''), self::token($size['label'] ?? '')], true)) return 4;
        $chartNames = [$group['label'] ?? '', $group['id'] ?? ''];
        $identities = array_map(self::chartCategoryToken(...), $chartNames);
        if (in_array($token, $identities, true) || in_array($token, array_map(self::token(...), $chartNames), true)) return 3;
        $audience = self::token($group['audience'] ?? '');
        if ($token === $audience) return 2;
        // The product's explicit master gender is a fallback for generic charts.
        // Unisex products may use adult men's/women's measurement charts.
        $gender = self::token($productGender);
        if ($table['scope_type'] === 'gender' && $token === $gender) {
            $groupCategory = $audience;
            if (in_array($groupCategory, ['', 'custom'], true)) {
                foreach ($identities as $candidate) {
                    if (in_array($candidate, ['men', 'women', 'youth', 'kids', 'toddler', 'unisex'], true)) { $groupCategory = $candidate; break; }
                }
            }
            if (in_array($groupCategory, ['', 'custom', 'unisex'], true) || ($gender === 'unisex' && in_array($groupCategory, ['men', 'women'], true))) return 1;
        }
        return 0;
    }

    public static function table(array $product, array $configuration): ?array
    {
        $selection = self::selection($product, (array) ($configuration['quantities'] ?? []), (string) ($configuration['size_price_key'] ?? ''));
        if ($selection['mixed'] || $selection['missing_size'] || ! empty($selection['unavailable'])) {
            return null;
        }
        foreach ((array) ($product['size_price_tables'] ?? []) as $table) {
            if ($table['key'] === $selection['key']) {
                return $table;
            }
        }
        return null;
    }
}
