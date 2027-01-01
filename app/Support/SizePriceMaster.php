<?php

namespace App\Support;

use App\Models\CatalogAttribute;
use App\Models\Gender;

/** Master-data pricing scopes, restricted to the product's configured charts when editing. */
final class SizePriceMaster
{
    public static function options(iterable $genders, iterable $attributes): array
    {
        $options = [];
        $seen = [];
        foreach ($genders as $gender) {
            if (! $gender->is_active) continue;
            $token = SizePriceTable::token($gender->slug);
            if ($token === '' || isset($seen[$token])) continue;
            $seen[$token] = true;
            $options[] = ['key' => 'gender:'.$gender->id, 'label' => $gender->name, 'match_token' => $token, 'scope_type' => 'gender'];
        }
        foreach ($attributes as $attribute) {
            if ($attribute->slug !== 'size' || ! $attribute->is_active) continue;
            foreach ($attribute->values as $value) {
                if (! $value->is_active) continue;
                $token = SizePriceTable::token($value->slug);
                if ($token === '' || isset($seen[$token])) continue;
                $seen[$token] = true;
                $options[] = ['key' => 'catalog-size:'.$value->id, 'label' => $value->label, 'match_token' => $token, 'scope_type' => 'size'];
            }
        }
        return $options;
    }

    /** Return the category represented by this chart, not every individual size.
     * Prefer the chart identity over a generic master audience. Never fall back
     * to the product gender or expose unrelated Master Data categories.
     */
    public static function chartKeys(array $options, array $chart): array
    {
        if (empty($chart['sizes'])) return [];
        $keys = [];
        $best = 0;
        foreach ($options as $option) {
            $score = SizePriceTable::matchScore($option, $chart, []);
            if ($score <= 0 || $score < $best) continue;
            if ($score > $best) $keys = [];
            $best = $score;
            $keys[] = $option['key'];
        }
        return $keys;
    }

    public static function masterChart(\App\Models\SizeOptionGroup $group): array
    {
        return [
            'id' => $group->slug, 'label' => $group->name,
            'audience' => $group->audience?->value,
            'sizes' => $group->sizes->filter(fn ($size) => ProductSizing::isSizeLabel($size->label))->map(fn ($size) => ['code' => $size->code, 'label' => $size->label])->all(),
        ];
    }

    public static function legacyChart(array $group): array
    {
        $sizes = preg_split('/[,\r\n]+/', (string) ($group['sizes_text'] ?? '')) ?: [];
        return [
            'id' => $group['code'] ?? '', 'label' => $group['name'] ?? '',
            'sizes' => $group['size_entries'] ?? array_values(array_map(fn ($label) => ['label' => $label, 'code' => \Illuminate\Support\Str::slug($label)], array_filter(array_map('trim', $sizes), fn ($label) => ProductSizing::isSizeLabel($label)))),
        ];
    }

    public static function activeOptions(bool $currentRead = false): array
    {
        $genders = Gender::query()->active()->ordered();
        $attributes = CatalogAttribute::query()->active()->where('slug', 'size');
        if ($currentRead) {
            // Use shared current reads only while validating an authored
            // price book; ordinary public and editor renders stay unlocked.
            $genders->sharedLock();
            $attributes->sharedLock();
        }

        return self::options(
            $genders->get(),
            $attributes->with(['values' => static function ($query) use ($currentRead): void {
                $query->active();
                if ($currentRead) {
                    $query->sharedLock();
                }
            }])->get(),
        );
    }
}
