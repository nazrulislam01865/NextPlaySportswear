<?php

namespace App\Support;

/**
 * Calculate shipping for the cart from each line's active catalogue table and
 * quantity. Standard/urgent table rates are per piece; expressly fixed legacy
 * bases and the remote-area surcharge still apply once per shipment.
 * No catalog or remote-area queries are performed by this calculator.
 */
final class OrderShippingCharges
{
    /**
     * @param array<string, string> $currencySymbols Resolved, trusted master-data symbols supplied by the caller.
     * @return array{items:array, shipping:float, remote_rate:?float, has_configured_shipping:bool}
     */
    public static function forCart(array $items, array $currencySymbols = []): array
    {
        $quantity = array_sum(array_map(static fn (array $item): int => max(0, (int) ($item['quantity'] ?? 0)), $items));
        $baseRate = 0.0;
        $baseIndex = null;
        $remoteRate = null;
        $missingRegionalRemoteRate = false;
        $hasConfiguredShipping = false;
        $extras = [];
        $unpricedShipping = false;

        foreach ($items as $index => $item) {
            $pricing = (array) ($item['shipping_pricing'] ?? []);
            $table = (array) ($pricing['table'] ?? []);
            $headers = (array) ($table['headers'] ?? []);
            $rows = (array) ($table['rows'] ?? []);
            $tiers = (array) ($table['price_tiers'] ?? []);
            $isRegional = ($item['product']['currency'] ?? 'USD') !== 'USD' || ! empty($item['product']['independent_market_book']);
            $remote = null;
            if ($quantity > 0 && $headers !== [] && $rows !== []) {
                $remote = PriceTableShipping::remoteSurcharge($headers, $rows, $tiers, $quantity, exactBand: $isRegional);
                if ($remote !== null) {
                    $remoteRate = max($remoteRate ?? 0.0, $remote);
                }
            }

            if ($isRegional && $remote === null) {
                $missingRegionalRemoteRate = true;
            }
            $method = (array) ($pricing['method'] ?? []);
            $extras[$index] = 0.0;
            if ($method === []) {
                continue;
            }
            $hasConfiguredShipping = true;
            $lineQuantity = max(0, (int) ($item['quantity'] ?? 0));
            if ($lineQuantity === 0) {
                continue;
            }
            // Use the line's own quantity, just like the configured product's
            // merchandise pricing and its visible estimate. Another unrelated
            // cart line must not change this product's applicable shipping tier.
            $rate = PriceTableShipping::perUnitRate(
                $headers, $rows, $tiers, $lineQuantity,
                (string) ($method['label'] ?? ''), (string) ($method['id'] ?? ''), exactBand: $isRegional
            );
            if ($rate !== null || ($method['price_source'] ?? null) === 'price_table'
                || ($method['requires_price_table'] ?? false) || ($method['charge_type'] ?? null) === 'price_table') {
                if ($rate === null) {
                    $unpricedShipping = true;
                    $items[$index]['configuration_error'] = $items[$index]['configuration_error']
                        ?? 'The selected shipping option has no price for this order quantity. Please update the product or contact us.';
                    if (is_array($items[$index]['customization']['fulfillment']['shipping'] ?? null)) {
                        $items[$index]['customization']['fulfillment']['shipping']['price_status'] = 'contact_us';
                    }
                } else {
                    $extraPerPiece = max(0, (float) ($method['extra_charge_per_piece'] ?? $method['price_delta'] ?? 0));
                    $extras[$index] = round((max(0, $rate) + $extraPerPiece) * $lineQuantity, 2);
                }
            } elseif (($method['charge_type'] ?? '') === 'fixed_order') {
                $rate = max(0, (float) ($method['price_delta'] ?? 0));
                if ($baseIndex === null || $rate > $baseRate) {
                    $baseRate = $rate;
                    $baseIndex = $index;
                }
            } else {
                // Preserve existing master/per-unit configurations, but do not
                // charge a separate fixed order base for every product line.
                $perItem = max(0, (float) ($method['per_item_price'] ?? 0));
                if (($method['charge_type'] ?? '') === 'master_method') {
                    $rate = max(0, (float) ($method['base_price'] ?? 0) - $perItem);
                    if ($baseIndex === null || $rate > $baseRate) {
                        $baseRate = $rate;
                        $baseIndex = $index;
                    }
                    $extras[$index] = $perItem * $lineQuantity;
                } elseif (($method['charge_type'] ?? '') !== 'included') {
                    $extras[$index] = max(0, (float) ($method['price_delta'] ?? 0)) * $lineQuantity;
                }
            }
        }

        // Allocate only the explicit fixed shipment base to one line; all
        // per-piece charges have already been extended on their own line.
        $total = 0.0;
        foreach ($items as $index => &$item) {
            $shipping = round((float) ($extras[$index] ?? 0)
                + ($index === $baseIndex ? $baseRate : 0), 2);
            $total += $shipping;
            $item['product_shipping_total'] = $shipping;
            $item['shipping_unit_price'] = ((int) ($item['quantity'] ?? 0)) > 0
                ? round($shipping / (int) $item['quantity'], 4) : 0.0;
            $item['line_total'] = round((float) ($item['line_subtotal'] ?? 0)
                + (float) ($item['customization_total'] ?? 0) + $shipping, 2);
            if (is_array($item['customization']['fulfillment']['shipping'] ?? null)) {
                $item['customization']['fulfillment']['shipping']['amount'] = $shipping;
                $currency = (string) ($item['product']['currency'] ?? 'USD');
                // The calculator remains independent of Laravel's request and
                // database. Preserve the legacy USD display when no context is
                // provided; use the explicit ISO label for another denomination
                // rather than falsely calling a standalone amount dollars.
                $symbol = $currencySymbols[$currency] ?? ($currency === 'USD' ? '$' : $currency.' ');
                $item['customization']['fulfillment']['shipping']['display_amount'] =
                    ($item['customization']['fulfillment']['shipping']['price_status'] ?? 'priced') === 'contact_us'
                        ? 'Contact us for price'
                        : $symbol.number_format($shipping, 2, '.', ',');
            }
        }
        unset($item);

        return [
            'items' => $items,
            'shipping' => round($total, 2),
            'remote_rate' => $missingRegionalRemoteRate ? null : $remoteRate,
            'has_configured_shipping' => $hasConfiguredShipping,
            'unpriced_shipping' => $unpricedShipping,
        ];
    }
}
