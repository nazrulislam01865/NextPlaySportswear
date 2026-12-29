<?php

namespace App\Services\Payments;

use App\Models\PaymentMethod;
use App\Models\User;
use App\Payments\PaymentGatewayManager;
use App\Payments\StorefrontPaymentCurrencies;
use App\Payments\StripePresentmentCurrencies;
use App\Support\MarketContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class PaymentMethodService
{
    public function __construct(private readonly PaymentGatewayManager $gateways)
    {
    }

    public function availableMethods(array $summary, ?User $user = null, bool $existingOrder = false): array
    {
        $total = max(0, (float) ($summary['total'] ?? 0));

        $currency = strtoupper((string) ($summary['currency'] ?? 'USD'));

        return $this->methodRecords()
            ->filter(function (PaymentMethod $method) use ($total, $currency, $existingOrder): bool {
                if (! $this->gateways->isAvailable((string) $method->provider)) {
                    return false;
                }

                if (!self::currencyAllowed($method, $currency, $existingOrder)) {
                    return false;
                }

                if ($method->minimum_total !== null && $total < (float) $method->minimum_total) {
                    return false;
                }

                if ($method->maximum_total !== null && $total > (float) $method->maximum_total) {
                    return false;
                }

                return true;
            })
            ->map(fn (PaymentMethod $method): array => $this->toCheckoutOption($method, $total, $currency))
            ->values()
            ->all();
    }

    /** One eligibility rule for checkout, immutable orders and direct invoices. */
    public static function currencyAllowed(PaymentMethod $method, string $currency, bool $existingOrder = false): bool
    {
        $currency = strtoupper(trim($currency));
        $provider = (string) $method->provider;
        if ($provider === 'stripe' && !($existingOrder
            ? StripePresentmentCurrencies::accepts($currency)
            : StorefrontPaymentCurrencies::stripeAccepts($currency))) {
            return false;
        }

        // Existing offline instructions and untyped amount bounds were authored in USD.
        // No conversion, arbitrary limit, or reinterpretation is allowed for a different denomination.
        return $currency === 'USD' || ($provider === 'stripe'
            && $method->minimum_total === null && $method->maximum_total === null);
    }

    public function defaultMethod(array $methods): ?array
    {
        if ($methods === []) {
            return null;
        }

        $default = collect($methods)->firstWhere('is_default', true);

        return $default ?: $methods[0];
    }

    public function savedCardGateway(array $methods): ?array
    {
        return collect($methods)
            ->filter(fn (array $method): bool => (bool) ($method['allows_saved_methods'] ?? false))
            ->sortBy([['is_default', 'desc'], ['sort_order', 'asc']])
            ->first();
    }

    private function methodRecords(): Collection
    {
        if (! Schema::hasTable('payment_methods')) {
            return collect($this->fallbackMethods());
        }

        $records = PaymentMethod::query()
            ->active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return $records->isNotEmpty() ? $records : collect($this->fallbackMethods());
    }

    private function toCheckoutOption(PaymentMethod $method, float $total, string $currency): array
    {
        $capabilities = $this->gateways->capabilities((string) $method->provider);

        return [
            'id' => $method->id,
            'code' => $method->normalizedCode(),
            'method' => $method->normalizedCode(),
            'title' => (string) $method->name,
            'label' => (string) $method->name,
            'provider' => (string) $method->provider,
            'payment_type' => (string) $method->payment_type,
            'description' => (string) ($method->description ?: 'Complete payment using this method.'),
            'instructions' => (string) ($method->instructions ?: ''),
            'badge' => (string) ($method->badge ?: ucfirst((string) $method->payment_type)),
            'amount' => round($total, 2),
            'display_amount' => MarketContext::format($total, $currency),
            'minimum_total' => $method->minimum_total === null ? null : (float) $method->minimum_total,
            'maximum_total' => $method->maximum_total === null ? null : (float) $method->maximum_total,
            'is_online' => (bool) $capabilities['is_online'],
            'requires_provider_redirect' => (bool) $capabilities['requires_provider_redirect'],
            'requires_manual_review' => (bool) $capabilities['requires_manual_review'],
            'allows_saved_methods' => (bool) $capabilities['allows_saved_methods'],
            'is_default' => (bool) $method->is_default,
            'is_active' => (bool) $method->is_active,
            'sort_order' => (int) $method->sort_order,
        ];
    }

    private function fallbackMethods(): array
    {
        return collect([
            new PaymentMethod([
                'name' => 'Credit / Debit Card',
                'code' => 'card',
                'provider' => 'stripe',
                'payment_type' => 'card',
                'badge' => 'Stripe Secure Checkout',
                'description' => 'Pay securely on Stripe-hosted Checkout.',
                'instructions' => 'Raw card number and CVV never pass through this application.',
                'is_online' => true,
                'requires_provider_redirect' => true,
                'requires_manual_review' => false,
                'allows_saved_methods' => false,
                'is_default' => true,
                'is_active' => true,
                'sort_order' => 10,
            ]),
            new PaymentMethod([
                'name' => 'Request Invoice for Bulk Order',
                'code' => 'invoice',
                'provider' => 'manual',
                'payment_type' => 'invoice',
                'badge' => 'Invoice',
                'description' => 'Submit the order for manual invoice review.',
                'instructions' => 'Admin reviews and confirms payment terms before production starts.',
                'is_online' => false,
                'requires_provider_redirect' => false,
                'requires_manual_review' => true,
                'allows_saved_methods' => false,
                'is_default' => false,
                'is_active' => true,
                'sort_order' => 20,
            ]),
        ])->map(fn (PaymentMethod $method): PaymentMethod => tap($method, fn ($m) => $m->exists = true))->all();
    }
}
