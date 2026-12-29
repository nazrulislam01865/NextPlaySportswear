<?php

namespace Tests\Unit;

use App\Support\OrderShippingCharges;
use App\Support\PriceTableShipping;
use PHPUnit\Framework\TestCase;

class OrderShippingChargesTest extends TestCase
{
    private function table(): array
    {
        return [
            'headers' => ['Quantity', 'Product Price (USD)', 'Normal Shipping (USD)', 'Urgent Shipping (USD)', 'Remote Area Surcharge (USD)'],
            'rows' => [
                ['1-4', '4.11', '35.56', '38.92', '35.00'],
                ['5-11', '3.81', '9.18', '12.63', '7.00'],
                ['12-23', '3.81', '5.54', '5.50', '2.92'],
                ['24-49', '3.81', '4.19', '4.62', '1.46'],
                ['50-99', '3.81', '3.51', '3.98', '0.70'],
                ['1000', '3.20', '2.88', '3.13', '0.20'],
            ],
            'price_tiers' => [],
        ];
    }

    private function line(string $key, int $quantity, float $extra = 0, string $method = 'normal'): array
    {
        return [
            'key' => $key,
            'quantity' => $quantity,
            'line_subtotal' => 10.0 * $quantity,
            'customization_total' => 0.0,
            'shipping_pricing' => [
                'table' => $this->table(),
                'method' => [
                    'id' => $method,
                    'label' => $method === 'urgent' ? 'Urgent Shipping' : 'Normal Shipping',
                    'price_source' => 'price_table',
                    'extra_charge_per_piece' => $extra,
                ],
            ],
            'customization' => ['fulfillment' => ['shipping' => ['label' => 'Shipping', 'amount' => 0]]],
        ];
    }

    public function test_single_product_uses_per_piece_shipping_and_one_remote_tier_fee(): void
    {
        $quote = OrderShippingCharges::forCart([$this->line('a', 5)]);
        $this->assertSame(45.90, $quote['shipping']);
        $this->assertSame(7.0, $quote['remote_rate']);
        $this->assertSame(95.90, $quote['items'][0]['line_total']);
        $this->assertSame(9.18, $quote['items'][0]['shipping_unit_price']);
        $this->assertSame(45.90, $quote['items'][0]['customization']['fulfillment']['shipping']['amount']);
        $this->assertSame('$45.90', $quote['items'][0]['customization']['fulfillment']['shipping']['display_amount']);
    }

    public function test_currency_presentation_uses_supplied_symbols_without_a_laravel_request(): void
    {
        $line = $this->line('a', 5);
        $line['product'] = ['currency' => 'CAD', 'independent_market_book' => true];
        $quote = OrderShippingCharges::forCart([$line], ['CAD' => 'C$']);
        $this->assertSame(45.90, $quote['shipping']);
        $this->assertSame('C$45.90', $quote['items'][0]['customization']['fulfillment']['shipping']['display_amount']);
        $this->assertSame('CAD 45.90', OrderShippingCharges::forCart([$line])['items'][0]['customization']['fulfillment']['shipping']['display_amount']);
        $line['product'] = ['currency' => 'GBP'];
        $quote = OrderShippingCharges::forCart([$line], ['GBP' => '£']);
        $this->assertSame(45.90, $quote['shipping']);
        $this->assertSame('£45.90', $quote['items'][0]['customization']['fulfillment']['shipping']['display_amount']);
    }

    public function test_multiple_products_use_their_own_quantity_tier_and_remote_combined_tier(): void
    {
        $quote = OrderShippingCharges::forCart([$this->line('a', 3), $this->line('b', 3)]);
        $this->assertSame(213.36, $quote['shipping']);
        $this->assertSame(7.0, $quote['remote_rate']);
        $this->assertSame(213.36, array_sum(array_column($quote['items'], 'product_shipping_total')));
        $this->assertSame(273.36, array_sum(array_column($quote['items'], 'line_total')));
    }

    public function test_admin_per_piece_extra_adds_to_base_rate_without_duplicate_charge(): void
    {
        $quote = OrderShippingCharges::forCart([$this->line('a', 5, 2.00)]);
        $this->assertSame(55.90, $quote['shipping']);
        $this->assertSame(7.0, $quote['remote_rate']);
    }

    public function test_remote_column_is_not_replaced_by_a_regular_shipping_column(): void
    {
        $table = $this->table();
        unset($table['headers'][4]);
        $this->assertNull(PriceTableShipping::remoteSurcharge(array_values($table['headers']), $table['rows'], [], 5));
    }

    public function test_missing_shipping_tier_is_not_silently_treated_as_free(): void
    {
        $item = $this->line('a', 5);
        $item['shipping_pricing']['table']['headers'] = ['Quantity', 'Product Price (USD)', 'Remote Area Surcharge (USD)'];
        $item['shipping_pricing']['table']['rows'] = [['1-4', '4.11', '35'], ['5-11', '3.81', '7']];
        $quote = OrderShippingCharges::forCart([$item]);
        $this->assertTrue($quote['unpriced_shipping']);
        $this->assertNotEmpty($quote['items'][0]['configuration_error']);
    }

    public function test_urgent_shipping_uses_urgent_column(): void
    {
        $quote = OrderShippingCharges::forCart([$this->line('a', 5, 0, 'urgent')]);
        $this->assertSame(63.15, $quote['shipping']);
        $this->assertSame(7.0, $quote['remote_rate']);
    }

    public function test_shipping_rates_recalculate_at_quantity_threshold_and_method_changes(): void
    {
        foreach ([[4, 142.24, 155.68], [5, 45.90, 63.15], [12, 66.48, 66.00], [50, 175.50, 199.00]] as [$quantity, $normal, $urgent]) {
            $this->assertSame($normal, OrderShippingCharges::forCart([$this->line('n', $quantity)])['shipping']);
            $this->assertSame($urgent, OrderShippingCharges::forCart([$this->line('u', $quantity, 0, 'urgent')])['shipping']);
        }
    }

    public function test_mixed_methods_keep_own_rate_and_preserve_fixed_base_once(): void
    {
        $normal = $this->line('n', 5, 2.0);
        $urgent = $this->line('u', 4, 1.0, 'urgent');
        $urgent['shipping_pricing']['table']['rows'][0][3] = '2.50';
        $fixed = $this->line('fixed', 2);
        $fixed['shipping_pricing'] = ['method' => ['charge_type' => 'fixed_order', 'price_delta' => 8]];
        $otherFixed = $fixed;
        $otherFixed['key'] = 'other-fixed';
        $otherFixed['shipping_pricing']['method']['price_delta'] = 3;
        $quote = OrderShippingCharges::forCart([$normal, $urgent, $fixed, $otherFixed]);
        // 5 × ($9.18 + $2) + 4 × ($2.50 + $1) + one highest fixed fee.
        $this->assertSame(77.90, $quote['shipping']);
        $this->assertEquals([55.90, 14.00, 8.00, 0.00], array_column($quote['items'], 'product_shipping_total'));
        $this->assertSame(2.92, $quote['remote_rate']); // Combined 13 pcs: unchanged remote policy.
        $this->assertEqualsWithDelta(207.90, array_sum(array_column($quote['items'], 'line_total')), 0.001);
    }

    public function test_different_catalog_rates_apply_to_own_line_quantity(): void
    {
        $first = $this->line('first-sku', 5);
        $second = $this->line('second-sku', 7);
        $first['shipping_pricing']['table']['rows'][1][2] = '2.00';
        $second['shipping_pricing']['table']['rows'][1][2] = '3.00';
        $quote = OrderShippingCharges::forCart([$first, $second]);
        $this->assertSame(31.00, $quote['shipping']);
        $this->assertEquals([10.00, 21.00], array_column($quote['items'], 'product_shipping_total'));
        $this->assertEquals([2.00, 3.00], array_column($quote['items'], 'shipping_unit_price'));
        $this->assertSame(2.92, $quote['remote_rate']);
        $this->assertEqualsWithDelta(151.00, array_sum(array_column($quote['items'], 'line_total')), 0.001);
    }

    public function test_free_shipping_cell_is_distinct_from_an_unpriced_cell(): void
    {
        $free = $this->line('free', 5);
        $free['shipping_pricing']['table']['rows'][1][2] = 'Free';
        $quote = OrderShippingCharges::forCart([$free]);
        $this->assertFalse($quote['unpriced_shipping']);
        $this->assertSame(0.0, $quote['shipping']);
        $this->assertSame(7.0, $quote['remote_rate']);
        $free['shipping_pricing']['table']['rows'][1][2] = 'Contact us';
        $quote = OrderShippingCharges::forCart([$free]);
        $this->assertTrue($quote['unpriced_shipping']);
        $this->assertNotEmpty($quote['items'][0]['configuration_error']);
    }
}
