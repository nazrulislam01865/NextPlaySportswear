<?php

namespace App\Support;

/** Custom structured metadata must not advertise a price in another market. */
final class MarketPriceSchema
{
    public static function safe(mixed $schema, string $currency): mixed
    {
        if (!is_array($schema)) return null;
        foreach ($schema as $key => $value) {
            if ($key === 'priceCurrency' && (!is_string($value) || strtoupper($value) !== $currency)) {
                return null;
            }
            if (is_array($value) && self::safe($value, $currency) === null) {
                return null;
            }
        }
        return $schema;
    }
}
