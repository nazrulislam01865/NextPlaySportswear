<?php

namespace App\Support;

use App\Models\CatalogAttribute;
use App\Models\Gender;

/** Generic catalog master data, independent of customization charts. */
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

    public static function activeOptions(): array
    {
        return self::options(
            Gender::query()->active()->ordered()->get(),
            CatalogAttribute::query()->active()->where('slug', 'size')->with(['values' => fn ($query) => $query->active()])->get(),
        );
    }
}
