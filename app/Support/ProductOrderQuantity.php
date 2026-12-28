<?php

namespace App\Support;

/** The same purchasable quantity range for the builder and authoritative cart. */
final class ProductOrderQuantity
{
    public static function minimum(array $product): int
    {
        return max(1, (int) ($product['minimum_quantity'] ?? 1));
    }

    public static function maximum(array $product): int
    {
        $maximum = min(999, max(self::minimum($product), (int) ($product['maximum_quantity'] ?? 999)));
        return ($product['track_inventory'] ?? false) && ! ($product['allow_backorder'] ?? false)
            ? min($maximum, max(0, (int) ($product['stock_quantity'] ?? 0)))
            : $maximum;
    }

    public static function issue(int $quantity, array $product): ?string
    {
        $minimum = self::minimum($product);
        $maximum = self::maximum($product);

        return match (true) {
            $maximum < $minimum => 'This product is currently unavailable in the required minimum quantity.',
            $quantity < $minimum => 'Minimum order quantity is '.$minimum.' piece'.($minimum === 1 ? '' : 's').'.',
            $quantity > $maximum => 'The maximum order quantity for this product is '.$maximum.'.',
            default => null,
        };
    }
}
