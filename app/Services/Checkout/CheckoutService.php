<?php

namespace App\Services\Checkout;

use App\Models\CustomerAddress;
use App\Models\CustomerPaymentMethod;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\MarketContext;
use App\Services\Cart\CartService;
use App\Services\Storefront\AddressGeography;
use App\Services\Shipping\RuralAreaSurchargeService;
use App\Services\Shipping\ShippingMethodService;
use App\Services\Payments\PaymentMethodService;
use App\Services\Referrals\ReferralOfferService;
use App\Services\Rewards\RewardService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Services\Email\TransactionalEmailManager;
use App\Services\Integrations\FlowTrack\FlowTrackOrderSyncManager;
use App\Services\Order\OrderProductSnapshotFactory;

class CheckoutService
{
    private const SESSION_KEY = 'nextplay_checkout';

    // Retire unplaced review-page keys issued before the per-piece shipping
    // policy so a shopper cannot unknowingly authorize the newly priced cart.
    private const SHIPPING_PRICING_VERSION = 2;

    public function __construct(
        private readonly CartService $cart,
        private readonly AddressGeography $geography,
        private readonly RuralAreaSurchargeService $ruralSurcharges,
        private readonly ShippingMethodService $shipping,
        private readonly PaymentMethodService $payments,
        private readonly TransactionalEmailManager $emails,
        private readonly FlowTrackOrderSyncManager $flowTrackSync,
        private readonly OrderProductSnapshotFactory $productSnapshots,
        private readonly ReferralOfferService $referrals,
        private readonly RewardService $rewards,
    ) {
    }

    public static function sessionKey(): string
    {
        $currency = MarketContext::current();
        return $currency === 'USD' ? self::SESSION_KEY : 'nextplay_market_checkout.'.$currency;
    }

    public function pageData(?User $user = null, bool $reviewing = false): array
    {
        $cart = $this->cart->summary();
        $state = $this->state();
        $summary = $this->checkoutSummary($cart, $state);
        $paymentOptions = $this->paymentOptions($summary, $user);
        $savedCardGateway = $this->payments->savedCardGateway($paymentOptions);
        $reviewKey = $this->orderIdempotencyKey();
        if ($reviewing) {
            $state = $this->state();
            $fingerprint = $this->quoteFingerprint($summary);
            if (isset($state['reviewed_prices']) && ! hash_equals($state['reviewed_prices'], $fingerprint)) {
                $state['order_idempotency_key'] = $reviewKey = Str::random(40);
            }
            $state['reviewed_prices'] = $fingerprint;
            session()->put(self::sessionKey(), $state);
        }

        $addresses = $this->savedAddresses($user);

        return [
            'cart' => $cart,
            'state' => $state,
            'steps' => $this->steps(),
            'savedContact' => $this->savedContact($user),
            'savedAddresses' => $addresses,
            'savedShippingAddresses' => array_values(array_filter($addresses, fn ($a) => in_array($a['type_raw'], ['shipping', 'both'], true))),
            'savedBillingAddresses' => array_values(array_filter($addresses, fn ($a) => in_array($a['type_raw'], ['billing', 'both'], true))),
            'savedPaymentMethods' => $savedCardGateway ? $this->savedPaymentMethods($user) : [],
            'savedCardGateway' => $savedCardGateway,
            // Shipping is selected per product in the configurator and carried
            // through the cart/order automatically. Keep this key for legacy
            // view compatibility, but do not ask the customer to choose again.
            'shippingMethods' => [],
            'paymentOptions' => $paymentOptions,
            'summary' => $summary,
            'orderIdempotencyKey' => $reviewKey,
        ];
    }

    public function hasCheckoutItems(): bool
    {
        return (bool) $this->cart->summary()['checkout_ready'];
    }

    public function firstIncompleteStepBefore(string $currentStep): ?array
    {
        $stepKeys = collect($this->steps())->pluck('key')->values()->all();
        $currentIndex = array_search($currentStep, $stepKeys, true);

        if ($currentIndex === false || $currentIndex === 0) {
            return null;
        }

        foreach (array_slice($stepKeys, 0, $currentIndex) as $stepKey) {
            if (! $this->isStepComplete($stepKey)) {
                return [
                    'key' => $stepKey,
                    'route' => $this->stepRoute($stepKey),
                    'message' => $this->stepMessage($stepKey),
                ];
            }
        }

        return null;
    }

    public function validateReadyToPlaceOrder(?User $user = null): void
    {
        if (! $user instanceof User || ! $user->isCustomer()) {
            throw ValidationException::withMessages([
                'checkout' => 'Please sign in with a customer account before continuing checkout.',
            ]);
        }

        if (! $this->hasCheckoutItems()) {
            throw ValidationException::withMessages([
                'checkout' => 'Add a product or resolve any product configuration issues in your cart before checkout.',
            ]);
        }

        foreach (['information', 'shipping', 'billing', 'payment', 'review'] as $stepKey) {
            if (! $this->isStepComplete($stepKey)) {
                throw ValidationException::withMessages([
                    'checkout' => $this->stepMessage($stepKey),
                ]);
            }
        }
    }

    public function storeInformation(array $payload, ?User $user = null): void
    {
        if (($payload['contact_choice'] ?? 'new') === 'saved' && $user instanceof User) {
            $saved = $this->savedContact($user);

            if (! ($saved['is_complete'] ?? false)) {
                throw ValidationException::withMessages([
                    'contact_choice' => 'Enter contact details and a phone number for the selected shopping region. Your saved account details will not be changed.',
                ]);
            }

            $information = [
                'source' => 'saved',
                'email' => $saved['email'],
                'phone' => $saved['phone'],
                'first_name' => $saved['first_name'],
                'last_name' => $saved['last_name'],
                'order_note' => Str::limit(trim((string) ($payload['order_note'] ?? '')), 1200, ''),
                'shipment_plan' => ($payload['shipment_plan'] ?? null) === 'together' ? 'together' : 'separate',
            ];
        } else {
            $information = [
                'source' => 'new',
                'email' => Str::lower(trim((string) $payload['email'])),
                'phone' => trim((string) $payload['phone']),
                'first_name' => trim((string) $payload['first_name']),
                'last_name' => trim((string) $payload['last_name']),
                'order_note' => Str::limit(trim((string) ($payload['order_note'] ?? '')), 1200, ''),
                'shipment_plan' => ($payload['shipment_plan'] ?? null) === 'together' ? 'together' : 'separate',
            ];

            if (! $this->geography->allowsCheckoutPhone($information['phone'])) {
                throw ValidationException::withMessages(['phone' => 'Enter a phone number for the selected shopping region.']);
            }
            if ($user instanceof User && (bool) ($payload['save_to_account'] ?? false)) {
                $user->forceFill([
                    'name' => trim($information['first_name'].' '.$information['last_name']) ?: $user->name,
                    'phone' => $information['phone'],
                ])->save();

                $information['source'] = 'new_saved';
            }
        }

        $this->mergeState('information', $information);
    }

    public function storeShippingAddress(array $payload, ?User $user = null): void
    {
        $primary = $this->resolveAddressPayload($payload, $user, 'shipping');
        $state = $this->state();
        $separate = ($state['information']['shipment_plan'] ?? 'separate') === 'separate';
        $items = $this->cart->summary()['items'] ?? [];
        $expected = $separate ? count($items) : 1;
        $secondary = array_values((array) ($payload['shipments'] ?? []));

        if (count($secondary) !== $expected - 1) {
            throw ValidationException::withMessages(['shipments' => 'Complete the delivery details for each product shipment.']);
        }

        $shipments = [[
            'item_key' => $separate ? (string) ($items[0]['key'] ?? '') : null,
            'address' => $primary['address'],
            'needed_by' => $payload['needed_by'] ?? null,
            'shipping_notes' => $payload['delivery_instruction'] ?? null,
        ]];
        foreach ($secondary as $index => $shipment) {
            $address = (bool) ($shipment['same_as_first'] ?? false)
                ? $primary['address']
                : $this->resolveAddressPayload(array_merge($shipment, [
                    'address_choice' => 'new', 'save_to_account' => false,
                ]), $user, 'shipping')['address'];
            $shipments[] = [
                'item_key' => (string) ($items[$index + 1]['key'] ?? ''),
                'address' => $address,
                'needed_by' => $shipment['needed_by'] ?? null,
                'shipping_notes' => $shipment['delivery_instruction'] ?? null,
            ];
        }
        $primary['shipments'] = $shipments;
        $primary['shipment_plan'] = $separate ? 'separate' : 'together';
        $this->mergeState('shipping_address', $primary);
    }

    public function previewShippingCharges(array $payload, ?User $user = null): array
    {
        // Do not save addresses or mutate checkout state while previewing charges.
        $payload['save_to_account'] = false;
        $state = $this->state();
        $state['shipping_address'] = $this->resolveAddressPayload($payload, $user, 'shipping');
        $summary = $this->checkoutSummary($this->cart->summary(), $state);

        return [
            'total' => \App\Support\MarketContext::format((float) $summary['total']),
            'rural' => \App\Support\MarketContext::format((float) $summary['rural_surcharge']),
            'remote_price_missing' => (bool) ($summary['remote_price_missing'] ?? false),
            'message' => ($summary['remote_price_missing'] ?? false)
                ? 'The remote-area charge is not configured for this quantity. Please contact support.'
                : ((float) $summary['rural_surcharge'] > 0
                    ? 'Remote-area delivery charge included in your total.'
                    : 'Address checked. No additional remote-area charge.'),
        ];
    }

    public function storeBillingAddress(array $payload, ?User $user = null): void
    {
        $invoiceDetails = [
            'company_name' => trim((string) ($payload['invoice_company'] ?? '')),
            'tax_number' => trim((string) ($payload['invoice_tax_number'] ?? '')),
        ];
        if ((bool) ($payload['same_as_shipping'] ?? false)) {
            $shipping = $this->state()['shipping_address']['address'] ?? [];
            if (! $this->addressFitsMarket($shipping)) {
                throw ValidationException::withMessages(['same_as_shipping' => 'Complete delivery for the selected shopping region first.']);
            }
            $this->mergeState('billing_address', [
                'invoice_details' => $invoiceDetails,
                'same_as_shipping' => true,
                'label' => 'Same as shipping address',
                'address' => $shipping,
            ]);

            return;
        }

        $billing = $this->resolveAddressPayload($payload, $user, 'billing');
        $billing['same_as_shipping'] = false;
        $billing['invoice_details'] = $invoiceDetails;

        $this->mergeState('billing_address', $billing);
    }

    public function storeShippingMethod(array $payload): void
    {
        $methodCode = (string) $payload['shipping_method'];
        $methods = collect($this->shippingMethods($this->cart->summary(), $this->state()))->keyBy('code');
        $method = $methods->get($methodCode);

        if (! is_array($method)) {
            throw ValidationException::withMessages([
                'shipping_method' => 'Please choose an available shipping method for this cart and shipping address.',
            ]);
        }

        $this->mergeState('shipping_method', $method);
    }

    public function storePaymentMethod(array $payload, ?User $user = null): void
    {
        $state = $this->state();
        $cart = $this->cart->summary();
        $summary = $this->checkoutSummary($cart, $state);
        $availableMethods = $this->paymentOptions($summary, $user);
        $methodsByCode = collect($availableMethods)->keyBy('code');
        $method = (string) $payload['payment_method'];
        $savedPaymentMethodId = null;
        $display = null;

        if ($method === 'saved_card') {
            $savedGateway = $this->payments->savedCardGateway($availableMethods);

            if (! $savedGateway) {
                throw ValidationException::withMessages([
                    'payment_method' => 'Saved payment methods are not available for this order total.',
                ]);
            }

            if (! $user instanceof User) {
                throw ValidationException::withMessages([
                    'payment_method' => 'Please sign in before using a saved payment method.',
                ]);
            }

            $saved = $user->customerPaymentMethods()->whereKey((int) ($payload['saved_payment_method_id'] ?? 0))->first();

            if (! $saved instanceof CustomerPaymentMethod) {
                throw ValidationException::withMessages([
                    'saved_payment_method_id' => 'Please choose a valid saved payment method from your account.',
                ]);
            }

            $savedPaymentMethodId = $saved->id;
            $display = [
                'brand' => $saved->brand,
                'last_four' => $saved->last_four,
                'expiry' => $saved->expiryLabel(),
            ];

            $payment = array_merge($savedGateway, [
                'method' => 'saved_card',
                'code' => (string) $savedGateway['code'],
                'label' => $saved->maskedLabel(),
                'gateway_label' => $savedGateway['label'] ?? $savedGateway['title'] ?? 'Saved card',
                'saved_payment_method_id' => $savedPaymentMethodId,
                'display' => $display,
                'amount' => round((float) ($summary['total'] ?? 0), 2),
                'display_amount' => \App\Support\MarketContext::format((float) ($summary['total'] ?? 0)),
            ]);
        } else {
            $selected = $methodsByCode->get($method);

            if (! is_array($selected)) {
                throw ValidationException::withMessages([
                    'payment_method' => 'Please choose an available payment method for this order total.',
                ]);
            }

            $payment = array_merge($selected, [
                'method' => (string) $selected['code'],
                'label' => $selected['label'] ?? $selected['title'] ?? 'Payment method',
                'saved_payment_method_id' => null,
                'display' => [
                    'note' => $selected['instructions'] ?: ($selected['requires_provider_redirect']
                        ? 'Payment details will be collected by the secure payment provider.'
                        : 'Admin will review payment details for this method.'),
                ],
                'amount' => round((float) ($summary['total'] ?? 0), 2),
                'display_amount' => \App\Support\MarketContext::format((float) ($summary['total'] ?? 0)),
            ]);
        }

        $this->mergeState('payment_method', $payment);
    }

    public function selectStripePayment(?User $user = null): void
    {
        $summary = $this->checkoutSummary($this->cart->summary(), $this->state());
        $stripe = collect($this->paymentOptions($summary, $user))
            ->first(fn (array $option): bool => ($option['provider'] ?? '') === 'stripe'
                && ($option['requires_provider_redirect'] ?? false));
        if (! is_array($stripe)) {
            throw ValidationException::withMessages([
                'payment_method' => 'Secure Stripe payment is currently unavailable for '.MarketContext::current().'. Please contact support.',
            ]);
        }
        $this->storePaymentMethod(['payment_method' => $stripe['code']], $user);
    }

    public function confirmReview(array $payload): void
    {
        $this->mergeState('review', [
            'confirmed' => (bool) ($payload['confirm_details'] ?? false),
            'confirmed_at' => now()->toIso8601String(),
        ]);
    }

    public function placeOrder(array $payload, ?User $user = null): array
    {
        $this->validateReadyToPlaceOrder($user);

        $state = $this->state();
        $cart = $this->cart->summary();
        $summary = $this->checkoutSummary($cart, $state);
        if ($summary['remote_price_missing'] ?? false) {
            throw ValidationException::withMessages([
                'shipping_address' => 'Your postal code is classified as remote, but the product price table has no remote-area surcharge for this quantity. Please contact us before placing the order.',
            ]);
        }
        $idempotencyKey = trim((string) ($payload['idempotency_key'] ?? ''));
        $issuedKey = $state['order_idempotency_key'] ?? null;
        if (! is_string($issuedKey) || $issuedKey === '' || ! hash_equals($issuedKey, $idempotencyKey)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Your checkout has changed. Refresh the review page before placing the order.',
            ]);
        }
        if (($state['shipping_pricing_version'] ?? null) !== self::SHIPPING_PRICING_VERSION
            && ! Order::query()->where('user_id', $user->id)->where('idempotency_key', $idempotencyKey)->exists()) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'Shipping pricing has changed. Refresh the review page and confirm the updated amount before placing the order.',
            ]);
        }
        if ((isset($state['reviewed_prices']) || MarketContext::current() !== 'USD')
            && ! hash_equals((string) ($state['reviewed_prices'] ?? ''), $this->quoteFingerprint($summary))
            && ! Order::query()->where('user_id', $user->id)->where('idempotency_key', $idempotencyKey)->exists()) {
            throw ValidationException::withMessages(['idempotency_key' => 'Prices have changed. Refresh the review page and confirm the new total before payment.']);
        }
        $customerEmail = (string) ($state['information']['email'] ?? $user?->email ?? '');
        $couponValidation = $this->cart->appliedCouponValidation($customerEmail, $user);
        $this->validateSelectedPaymentMethod($summary, $user);

        if ($couponValidation !== null && ! ($couponValidation['valid'] ?? false)) {
            throw ValidationException::withMessages([
                'coupon_code' => $couponValidation['message'] ?? 'The selected promo code is no longer valid for this order.',
            ]);
        }

        $orderInformation = (array) ($state['information'] ?? []);
        $referralOffer = (array) ($cart['referral_offer'] ?? []);
        if ((bool) ($referralOffer['applied'] ?? false)) {
            if (! $user instanceof User) {
                throw ValidationException::withMessages([
                    'referral' => 'Create and sign in to the new customer account that claimed this referral before checkout.',
                ]);
            }

            $activeOffer = $this->referrals->assertEligibleForCheckout(
                $user,
                $customerEmail,
                (float) ($cart['merchandise_total'] ?? 0),
                (bool) ($couponValidation['valid'] ?? false),
            );

            $expectedReferralDiscount = round((float) ($activeOffer['discount_amount'] ?? 0), 2);
            if (abs($expectedReferralDiscount - round((float) ($referralOffer['amount'] ?? 0), 2)) > 0.009) {
                throw ValidationException::withMessages([
                    'referral' => 'The referral offer changed while you were checking out. Review the updated total and try again.',
                ]);
            }

            $orderInformation['referral_offer'] = [
                'applied' => true,
                'amount' => $expectedReferralDiscount,
                'currency' => $activeOffer['currency'],
                'minimum_order' => round((float) $activeOffer['minimum_order'], 2),
                'referrer_reward_amount' => round((float) ($activeOffer['referrer_reward_amount'] ?? 0), 2),
                'referrer_id' => (int) ($activeOffer['referrer_id'] ?? 0),
            ];
        }

        $rewardDiscount = round((float) ($cart['reward_discount'] ?? 0), 2);
        if ($rewardDiscount > 0 && $user instanceof User) {
            $orderInformation['reward_redemption'] = [
                'applied' => true,
                'amount' => $rewardDiscount,
                'currency' => $cart['currency'],
            ];
        }

        $existingSnapshot = $state['placed_order'] ?? null;
        if (is_array($existingSnapshot) && ($existingSnapshot['user_id'] ?? null) === $user->id && hash_equals((string) ($existingSnapshot['idempotency_key'] ?? ''), $idempotencyKey)) {
            return $existingSnapshot;
        }

        $existingOrder = Order::query()->where('user_id', $user->id)->where('idempotency_key', $idempotencyKey)->first();
        if ($existingOrder instanceof Order) {
            $snapshot = $this->orderSnapshot($existingOrder->load('items'));
            $this->mergeState('placed_order', $snapshot);
            return $snapshot;
        }
        $createdNewOrder = true;

        try {
            $order = DB::transaction(function () use ($state, $cart, $summary, $idempotencyKey, $user, $couponValidation, $orderInformation, $rewardDiscount, $customerEmail): Order {
                $lockedCustomer = null;
                if ($user instanceof User) {
                    $lockedCustomer = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                }

                if ($couponValidation !== null) {
                    $couponValidation = $this->cart->validateCouponForOrder($couponValidation, $cart, $lockedCustomer, $customerEmail);
                }

                if ((bool) data_get($orderInformation, 'referral_offer.applied', false)) {
                    if (! $lockedCustomer instanceof User) {
                        throw ValidationException::withMessages([
                            'referral' => 'The referral customer account could not be validated.',
                        ]);
                    }

                    // Re-check after locking the customer row so two browser tabs
                    // cannot both consume the one-time first-order referral.
                    $lockedOffer = $this->referrals->assertEligibleForCheckout(
                        $lockedCustomer,
                        $customerEmail,
                        (float) ($cart['merchandise_total'] ?? 0),
                        (bool) ($couponValidation['valid'] ?? false),
                    );

                    if (abs(
                        round((float) ($lockedOffer['discount_amount'] ?? 0), 2)
                        - round((float) data_get($orderInformation, 'referral_offer.amount', 0), 2)
                    ) > 0.009 || $lockedOffer['currency'] !== $cart['currency']
                        || (int) $lockedOffer['referrer_id'] !== (int) $orderInformation['referral_offer']['referrer_id']
                        || (float) $lockedOffer['referrer_reward_amount'] !== (float) $orderInformation['referral_offer']['referrer_reward_amount']
                        || (float) $lockedOffer['minimum_order'] !== (float) $orderInformation['referral_offer']['minimum_order']) {
                        throw ValidationException::withMessages([
                            'referral' => 'The referral offer changed before the order was placed. Review the updated total and try again.',
                        ]);
                    }
                }

                $paymentMethod = (string) ($summary['payment_method']['method'] ?? '');
                $paymentRequiresManualReview = (bool) ($summary['payment_method']['requires_manual_review'] ?? false);
                $paymentType = (string) ($summary['payment_method']['payment_type'] ?? '');
                $isManualPaymentFlow = $paymentRequiresManualReview || in_array($paymentType, ['invoice', 'bank_transfer', 'manual'], true);

                // Cart quantities are checked per line, but different customizations
                // of one product share its stock. Check the combined quantity against
                // the current database row before creating a new order.
                $products = $this->currentCheckoutProducts($cart['items']);

                $order = Order::create([
                    'user_id' => $user?->id,
                    'order_number' => $this->uniqueOrderNumber(),
                    'status' => $isManualPaymentFlow ? 'quote_invoice_requested' : 'pending_payment',
                    'payment_status' => 'pending',
                    'fulfillment_status' => 'unfulfilled',
                    'currency' => $cart['currency'],
                    'coupon_id' => $couponValidation['coupon_id'] ?? null,
                    'coupon_code' => $couponValidation['code'] ?? null,
                    'coupon_snapshot' => $couponValidation['snapshot'] ?? null,
                    'customer_email' => $state['information']['email'] ?? $user?->email ?? '',
                    'customer_name' => trim(($state['information']['first_name'] ?? '') . ' ' . ($state['information']['last_name'] ?? '')) ?: ($user?->name ?? 'Customer'),
                    'customer_phone' => $state['information']['phone'] ?? null,
                    'subtotal' => $summary['subtotal'],
                    'customization_total' => $summary['customization_total'],
                    'discount_total' => $summary['discount'],
                    'shipping_total' => $summary['shipping'],
                    'rural_surcharge_total' => $summary['rural_surcharge'],
                    'is_remote_area' => $summary['rural_surcharge_details'] !== null,
                    'product_shipping_total' => $summary['product_shipping_total'] ?? 0,
                    'tax_total' => $summary['tax'],
                    'grand_total' => $summary['total'],
                    'total_quantity' => $summary['quantity'],
                    'information' => $orderInformation,
                    'shipping_address' => $state['shipping_address'] ?? [],
                    'billing_address' => $state['billing_address'] ?? [],
                    'shipping_method' => $summary['shipping_method'] ?? ($state['shipping_method'] ?? []),
                    'payment_method' => $summary['payment_method'],
                    'customer_note' => $state['information']['order_note'] ?? null,
                    'idempotency_key' => $idempotencyKey,
                    'placed_at' => now(),
                ]);

                $holidayService = app(\App\Services\Shipping\HolidayCalendarService::class);
                $country = $holidayService->resolveOrderCountry($order);
                [$minDays, $maxDays] = $holidayService->resolveOrderDays($order);
                $anchor = $holidayService->resolveEtaAnchor($order);
                if ($anchor !== null) {
                    $deliveryWindow = $holidayService->calculateDeliveryWindow($anchor, $minDays, $maxDays, $country);
                    $order->estimated_delivery_start_at = $deliveryWindow['start_date'];
                    $order->estimated_delivery_end_at = $deliveryWindow['end_date'];
                    $order->holiday_adjustment_applied = $deliveryWindow['is_holiday_adjusted'];
                    $order->holiday_adjustment_reason = $deliveryWindow['adjustment_reason'];
                    $order->holiday_adjustment_meta = [
                        'holidays' => $deliveryWindow['affected_holidays'],
                        'range' => $deliveryWindow['formatted_range'], 'country' => $country,
                        'eta_state' => 'confirmed', 'anchor_at' => $anchor->toIso8601String(),
                    ];
                } else {
                    // Artwork-dependent production is not anchored to the placement date.
                    $order->estimated_delivery_start_at = null;
                    $order->estimated_delivery_end_at = null;
                    $order->holiday_adjustment_applied = false;
                    $order->holiday_adjustment_reason = null;
                    $order->holiday_adjustment_meta = [
                        'country' => $country, 'eta_state' => 'awaiting_artwork_approval',
                    ];
                }
                $order->save();

                if ($user instanceof User && $rewardDiscount > 0) {
                    $this->rewards->reserveForOrder($order, $user, $rewardDiscount);
                }

                if ((bool) data_get($orderInformation, 'referral_offer.applied', false)) {
                    $this->rewards->recordReferralOrder($order, $lockedCustomer, (array) $orderInformation['referral_offer']);
                }

                foreach ($cart['items'] as $itemIndex => $cartItem) {
                    $productData = (array) ($cartItem['product'] ?? []);
                    $product = $products->get($productData['slug'] ?? $cartItem['product_slug'] ?? '');
                    $customization = (array) ($cartItem['customization'] ?? []);
                    $shipmentEntries = (array) data_get($state, 'shipping_address.shipments', []);
                    $shipment = ($state['information']['shipment_plan'] ?? 'separate') === 'together'
                        ? ($shipmentEntries[0] ?? null)
                        : ($shipmentEntries[$itemIndex] ?? null);
                    if (is_array($shipment)) {
                        // Keep individual recipient details attached to each order item,
                        // using existing JSON metadata rather than adding database tables.
                        $customization['shipping_recipient'] = $shipment;
                    }
                    $orderContext = [
                        'currency' => $order->currency,
                        'quantity' => (int) ($cartItem['quantity'] ?? 1),
                        'unit_price' => (float) ($cartItem['unit_price'] ?? 0),
                        'customization_unit_price' => (float) ($cartItem['customization_unit_price'] ?? 0),
                        'line_subtotal' => (float) ($cartItem['line_subtotal'] ?? 0),
                        'customization_total' => (float) ($cartItem['customization_total'] ?? 0),
                        'product_shipping_total' => (float) ($cartItem['product_shipping_total'] ?? 0),
                        'line_total' => (float) ($cartItem['line_total'] ?? 0),
                    ];
                    $productSnapshot = $product
                        ? $this->productSnapshots->make($product, $customization, $orderContext, 'checkout')
                        : $this->productSnapshots->makeFallback($productData, $customization, $orderContext);

                    $order->items()->create([
                        'product_id' => $product?->id,
                        'product_slug' => $cartItem['product_slug'] ?? $productData['slug'] ?? null,
                        'product_name' => $productData['title'] ?? $productData['short_title'] ?? 'Custom Product',
                        'sku' => $productData['sku'] ?? $product?->sku,
                        'image_url' => $productData['image'] ?? null,
                        'quantity' => (int) ($cartItem['quantity'] ?? 1),
                        'unit_price' => (float) ($cartItem['unit_price'] ?? 0),
                        'customization_unit_price' => (float) ($cartItem['customization_unit_price'] ?? 0),
                        'line_total' => (float) ($cartItem['line_total'] ?? 0),
                        'customization' => $customization,
                        'product_snapshot_schema_version' => OrderProductSnapshotFactory::SCHEMA_VERSION,
                        'product_snapshot' => $productSnapshot,
                        'resolved_customization' => (array) ($productSnapshot['selected_configuration'] ?? []),
                        'product_snapshot_captured_at' => now(),
                        'is_digital' => false,
                    ]);
                }

                $order->histories()->create([
                    'actor_id' => $user?->id,
                    'status' => $order->status,
                    'title' => 'Order placed',
                    'description' => $isManualPaymentFlow
                        ? 'The order was submitted for manual payment review.'
                        : 'The order was created and is waiting for secure payment confirmation.',
                    'occurred_at' => now(),
                ]);

                if ($couponValidation !== null) {
                    $this->cart->recordCouponRedemption($order, $couponValidation, (float) ($cart['coupon_discount'] ?? 0), $lockedCustomer);
                }

                return $order->load('items');
            });
        } catch (QueryException $exception) {
            $order = Order::query()
                ->where('user_id', $user->id)
                ->where('idempotency_key', $idempotencyKey)
                ->with('items')
                ->first();

            if (! $order) {
                throw $exception;
            }
            $createdNewOrder = false;
        }

        $snapshot = $this->orderSnapshot($order);
        $this->mergeState('placed_order', $snapshot);
        $this->cart->clear(true);
        $this->rewards->clearCartRedemption($order->currency);
        if ((bool) data_get($snapshot, 'information.referral_offer.applied', false)) {
            $this->referrals->clear($order->currency);
        }

        Log::info('Checkout order persisted', [
            'order_number' => $order->order_number,
            'currency' => $order->currency,
            'status' => $order->status,
            'user_id' => $order->user_id,
        ]);
        if ($createdNewOrder) {
            $this->emails->orderPlaced($order);
            $this->flowTrackSync->dispatch($order);
        }

        return $snapshot;
    }

    /** @return Collection<string, Product> */
    private function currentCheckoutProducts(array $items): Collection
    {
        $linesByProduct = collect($items)->groupBy(
            fn (array $item): string => (string) (data_get($item, 'product.slug') ?? $item['product_slug'] ?? '')
        );

        // A shared locking read uses the current committed product row, not an
        // earlier transaction snapshot or a cached listing. It also prevents
        // an admin stock edit during placement without serializing other readers.
        $products = Product::query()
            ->published()
            ->whereIn('slug', $linesByProduct->keys()->all())
            ->orderBy('id')
            ->sharedLock()
            ->get()
            ->keyBy('slug');

        foreach ($linesByProduct as $slug => $lines) {
            $product = $products->get($slug);
            if ($lines->contains(fn (array $line): bool => (int) data_get($line, 'product.id') > 0
                && (int) data_get($line, 'product.id') !== (int) $product?->id)) {
                throw ValidationException::withMessages([
                    'checkout' => 'A product is no longer available. Review your cart before placing the order.',
                ]);
            }

            if ($product && $product->track_inventory && ! $product->allow_backorder
                && $lines->sum('quantity') > max(0, (int) $product->stock_quantity)) {
                throw ValidationException::withMessages([
                    'checkout' => 'Not enough stock for '.$product->name.' across all cart items. Reduce the quantity in your cart before placing the order.',
                ]);
            }
        }

        // Reuse these rows when capturing the order snapshots. There is no new
        // stock deduction, reservation or restoration in this checkout flow.
        return $products;
    }

    private function orderSnapshot(Order $order): array
    {
        return [
            'currency' => $order->currency,
            'id' => $order->id,
            'order_number' => $order->order_number,
            'status' => $order->status,
            'payment_status' => $order->payment_status,
            'idempotency_key' => $order->idempotency_key,
            'user_id' => $order->user_id,
            'customer_email' => $order->customer_email,
            'customer_name' => $order->customer_name,
            'items' => $order->items->map(fn ($item): array => [
                'product' => [
                    'title' => $item->product_name,
                    'image' => $item->image_url,
                    'alt' => $item->product_name,
                    'slug' => $item->product_slug,
                    'sku' => $item->sku,
                ],
                'quantity' => $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'customization_unit_price' => (float) $item->customization_unit_price,
                'line_total' => (float) $item->line_total,
                'customization' => $item->customization ?? [],
                'selected_options' => $item->selectedOptions(),
            ])->all(),
            'totals' => [
                'subtotal' => (float) $order->subtotal,
                'customization_total' => (float) $order->customization_total,
                'discount' => (float) $order->discount_total,
                'referral_discount' => (float) data_get($order->information, 'referral_offer.amount', 0),
                'reward_discount' => (float) data_get($order->information, 'reward_redemption.amount', 0),
                'coupon_code' => $order->coupon_code,
                'shipping' => (float) $order->shipping_total,
                'rural_surcharge' => (float) $order->rural_surcharge_total,
                'product_shipping_total' => (float) ($order->product_shipping_total ?? 0),
                'tax' => (float) $order->tax_total,
                'total' => (float) $order->grand_total,
                'quantity' => $order->total_quantity,
            ],
            'information' => $order->information ?? [],
            'shipping_address' => $order->shipping_address ?? [],
            'billing_address' => $order->billing_address ?? [],
            'shipping_method' => $order->shipping_method ?? [],
            'payment_method' => $order->payment_method ?? [],
            'placed_at' => $order->placed_at?->toIso8601String(),
            'next_step' => $order->status === 'quote_invoice_requested' ? 'admin_invoice_review' : 'payment_provider_redirect',
        ];
    }

    private function uniqueOrderNumber(): string
    {
        do {
            $number = 'NP-'.now()->format('ymd').'-'.Str::upper(Str::random(6));
        } while (Order::query()->where('order_number', $number)->exists());

        return $number;
    }

    /** Tie the reviewed amounts and line identities to their currency and quantities. */
    private function quoteFingerprint(array $summary): string
    {
        $components = Arr::only($summary, ['currency', 'quantity', 'subtotal', 'customization_total', 'discount', 'shipping', 'rural_surcharge', 'tax', 'total']);
        foreach ($summary['items'] ?? [] as $item) {
            $components['lines'][] = Arr::only($item, ['key', 'product_slug', 'quantity', 'unit_price', 'line_subtotal', 'customization_total', 'product_shipping_total', 'line_total']);
        }
        return hash('sha256', json_encode($components, JSON_THROW_ON_ERROR));
    }

    public function orderIdempotencyKey(): string
    {
        $state = $this->state();
        $key = (string) ($state['order_idempotency_key'] ?? '');

        $legacyPricingKey = ($state['shipping_pricing_version'] ?? null) !== self::SHIPPING_PRICING_VERSION;
        // In case the prior HTTP response was lost after committing an order,
        // a legacy key that already belongs to this account must still retry
        // the same stored order instead of authorizing a different charge.
        $legacyPlacedKey = $legacyPricingKey && strlen($key) === 40 && auth()->id() !== null
            && Order::query()->where('user_id', auth()->id())->where('idempotency_key', $key)->exists();

        if (isset($state['placed_order']) || strlen($key) !== 40 || ($legacyPricingKey && ! $legacyPlacedKey)) {
            unset($state['placed_order']);
            $key = Str::random(40);
            $state['order_idempotency_key'] = $key;
            $state['shipping_pricing_version'] = self::SHIPPING_PRICING_VERSION;
            session()->put(self::sessionKey(), $state);
        }

        return $key;
    }

    public function clear(): void
    {
        session()->forget(self::sessionKey());
    }

    public function state(): array
    {
        $state = session(self::sessionKey(), []);

        // Product shipping is now sourced from each cart line. Remove any
        // legacy checkout-level selection left in an older session so it can
        // never override or duplicate the product configuration.
        if (isset($state['shipping_method'])) {
            unset($state['shipping_method']);
            session()->put(self::sessionKey(), $state);
        }

        if (isset($state['information']) && is_array($state['information'])) {
            $information = Arr::only($state['information'], [
                'email',
                'phone',
                'first_name',
                'last_name',
                'order_note',
                'shipment_plan',
                'source',
            ]);

            if ($information !== $state['information']) {
                $state['information'] = $information;
                session()->put(self::sessionKey(), $state);
            }
        }

        // Ignore incompatible pending snapshots from older checkouts. Never turn a foreign
        // street/postcode into a local address just by changing its country label.
        if ($this->geography->restrictedCheckoutIso() === null) {
            return $state;
        }
        if (isset($state['information']['phone']) && ! $this->geography->allowsCheckoutPhone($state['information']['phone'])) {
            unset($state['information']['phone']);
            $this->forgetDependentSteps($state, 'information');
        }
        foreach (['shipping_address', 'billing_address'] as $step) {
            if (! isset($state[$step])) {
                continue;
            }
            $primary = $this->storedCheckoutAddress($state[$step]['address'] ?? []);
            if ($primary !== null) {
                $state[$step]['address'] = $primary;
                foreach ($state[$step]['shipments'] ?? [] as $index => $shipment) {
                    $address = $this->storedCheckoutAddress($shipment['address'] ?? []);
                    if ($address === null) {
                        $primary = null;
                        break;
                    }
                    $state[$step]['shipments'][$index]['address'] = $address;
                }
            }
            if ($primary === null) {
                unset($state[$step]);
                $this->forgetDependentSteps($state, $step);
            }
        }

        return $state;
    }

    private function storedCheckoutAddress(array $address): ?array
    {
        $address['country'] = $this->geography->savedCountryName($address['country'] ?? null);

        return $this->addressFitsMarket($address) ? $address : null;
    }

    private function addressFitsMarket(array $address): bool
    {
        return $this->geography->allowsCheckoutCountry($address['country'] ?? null)
            && (blank($address['phone'] ?? null) || $this->geography->allowsCheckoutPhone($address['phone']));
    }

    private function mergeState(string $key, array $value): void
    {
        $state = $this->state();

        if ($key !== 'placed_order' && isset($state['placed_order'])) {
            unset($state['placed_order']);
            $state['order_idempotency_key'] = Str::random(40);
            $state['shipping_pricing_version'] = self::SHIPPING_PRICING_VERSION;
        }

        $this->forgetDependentSteps($state, $key);

        $state[$key] = $value;
        $state['updated_at'] = now()->toIso8601String();

        session()->put(self::sessionKey(), $state);
    }

    private function forgetDependentSteps(array &$state, string $key): void
    {
        $dependencies = [
            'information' => ['shipping_address', 'billing_address', 'payment_method', 'review'],
            'shipping_address' => ['billing_address', 'payment_method', 'review'],
            'billing_address' => ['payment_method', 'review'],
            'payment_method' => ['review'],
        ];

        foreach ($dependencies[$key] ?? [] as $dependentKey) {
            unset($state[$dependentKey]);
        }
    }

    private function resolveAddressPayload(array $payload, ?User $user, string $purpose): array
    {
        if (($payload['address_choice'] ?? 'new') === 'saved' && $user instanceof User) {
            $saved = $user->customerAddresses()
                ->whereKey((int) ($payload['saved_address_id'] ?? 0))
                ->whereIn('type', [$purpose, 'both'])
                ->first();

            $address = $saved ? $this->storedCheckoutAddress($this->addressArrayFromModel($saved)) : null;
            if ($address === null) {
                throw ValidationException::withMessages(['saved_address_id' => 'Choose an address for the selected shopping region.']);
            }

            return [
                'source' => 'saved',
                'saved_address_id' => $saved->id,
                'label' => $saved->company_name ?: $saved->formattedName(),
                'address' => $address,
            ];
        }

        $address = [
            'first_name' => trim((string) ($payload['first_name'] ?? '')),
            'last_name' => trim((string) ($payload['last_name'] ?? '')),
            'company_name' => trim((string) ($payload['company_name'] ?? '')),
            'address_line_1' => trim((string) ($payload['address_line_1'] ?? '')),
            'address_line_2' => trim((string) ($payload['address_line_2'] ?? '')),
            'city' => trim((string) ($payload['city'] ?? '')),
            'state' => trim((string) ($payload['state'] ?? '')),
            'country' => trim((string) ($payload['country'] ?? '')),
            'postal_code' => trim((string) ($payload['postal_code'] ?? '')),
            'phone' => trim((string) ($payload['phone'] ?? '')),
            'email' => Str::lower(trim((string) ($payload['email'] ?? ''))),
            'delivery_instruction' => trim((string) ($payload['delivery_instruction'] ?? '')),
        ];

        if (! $this->geography->allowsCheckoutCountry($address['country'])) {
            throw ValidationException::withMessages(['country' => 'Choose the country for the selected shopping region.']);
        }
        if (filled($address['phone']) && ! $this->geography->allowsCheckoutPhone($address['phone'])) {
            throw ValidationException::withMessages(['phone' => 'Enter a phone number for the selected shopping region.']);
        }
        if ($user instanceof User && (bool) ($payload['save_to_account'] ?? false)) {
            $type = $purpose === 'billing' ? 'billing' : 'shipping';
            $makeDefault = $user->customerAddresses()->whereIn('type', [$type, 'both'])->where('is_default', true)->doesntExist();

            if ($makeDefault) {
                $user->customerAddresses()->whereIn('type', [$type, 'both'])->update(['is_default' => false]);
            }

            $record = $user->customerAddresses()->create([
                'type' => $type,
                'first_name' => $address['first_name'],
                'last_name' => $address['last_name'],
                'company_name' => $address['company_name'] ?: null,
                'address_line_1' => $address['address_line_1'],
                'address_line_2' => $address['address_line_2'] ?: null,
                'city' => $address['city'],
                'state' => $address['state'] ?: null,
                'country' => $address['country'],
                'postal_code' => $address['postal_code'],
                'phone' => $address['phone'] ?: null,
                'email' => $address['email'] ?: null,
                'delivery_instruction' => $address['delivery_instruction'] ?: null,
                'is_default' => $makeDefault,
            ]);

            return [
                'source' => 'new_saved',
                'saved_address_id' => $record->id,
                'label' => $record->company_name ?: $record->formattedName(),
                'address' => $this->addressArrayFromModel($record),
            ];
        }

        return [
            'source' => 'new',
            'saved_address_id' => null,
            'label' => $address['company_name'] ?: trim($address['first_name'] . ' ' . $address['last_name']),
            'address' => $address,
        ];
    }

    private function addressArrayFromModel(CustomerAddress $address): array
    {
        return [
            'first_name' => $address->first_name,
            'last_name' => $address->last_name,
            'company_name' => $address->company_name,
            'address_line_1' => $address->address_line_1,
            'address_line_2' => $address->address_line_2,
            'city' => $address->city,
            'state' => $address->state,
            'country' => $address->country,
            'postal_code' => $address->postal_code,
            'phone' => $address->phone,
            'email' => $address->email,
            'delivery_instruction' => $address->delivery_instruction,
        ];
    }

    private function savedContact(?User $user): array
    {
        if (! $user instanceof User) {
            return ['is_complete' => false];
        }

        [$firstName, $lastName] = $this->splitName((string) $user->name);

        return [
            'is_complete' => filled($user->email) && filled($user->phone) && $this->geography->allowsCheckoutPhone($user->phone) && filled($firstName) && filled($lastName),
            'email' => (string) $user->email,
            'phone' => (string) ($user->phone ?? ''),
            'first_name' => $firstName,
            'last_name' => $lastName,
            'label' => trim($firstName.' '.$lastName) ?: $user->email,
        ];
    }

    private function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name), 2) ?: [];

        return [
            $parts[0] ?? '',
            $parts[1] ?? '',
        ];
    }

    private function savedAddresses(?User $user): array
    {
        if (! $user instanceof User) {
            return [];
        }

        $query = $user->customerAddresses();

        if ($this->geography->restrictedCheckoutIso() !== null) {
            $query->whereIn(DB::raw('UPPER(TRIM(country))'), $this->geography->savedCountryNames());
        }

        return $query
            ->latest('is_default')
            ->latest()
            ->get()
            ->filter(fn (CustomerAddress $address) => blank($address->phone) || $this->geography->allowsCheckoutPhone($address->phone))
            ->values()
            ->map(fn (CustomerAddress $address): array => [
                'id' => $address->id,
                'first_name' => $address->first_name,
                'last_name' => $address->last_name,
                'company_name' => $address->company_name,
                'address_line_1' => $address->address_line_1,
                'address_line_2' => $address->address_line_2,
                'phone' => $address->phone,
                'email' => $address->email,
                'label' => $address->company_name ?: $address->formattedName(),
                'type' => $address->typeLabel(),
                'type_raw' => $address->type,
                'is_default' => $address->is_default,
                'postal_code' => $address->postal_code,
                'country' => $this->geography->savedCountryName($address->country),
                'city' => $address->city,
                'state' => $address->state,
                'lines' => array_filter([
                    $address->formattedName(),
                    $address->company_name,
                    $address->address_line_1,
                    $address->address_line_2,
                    trim($address->city . ', ' . $address->state . ' ' . $address->postal_code),
                    $this->geography->savedCountryName($address->country),
                    $address->phone ? 'Phone: '.$address->phone : null,
                ]),
            ])
            ->all();
    }

    private function savedPaymentMethods(?User $user): array
    {
        if (! $user instanceof User) {
            return [];
        }

        return $user->customerPaymentMethods()
            ->latest('is_default')
            ->latest()
            ->get()
            ->map(fn (CustomerPaymentMethod $method): array => [
                'id' => $method->id,
                'label' => $method->nickname ?: $method->maskedLabel(),
                'brand' => strtoupper($method->brand),
                'last_four' => $method->last_four,
                'expiry' => $method->expiryLabel(),
                'is_default' => $method->is_default,
            ])
            ->all();
    }

    private function isStepComplete(string $stepKey): bool
    {
        $state = $this->state();

        return match ($stepKey) {
            'information' => filled(Arr::get($state, 'information.email'))
                && filled(Arr::get($state, 'information.phone'))
                && filled(Arr::get($state, 'information.first_name'))
                && filled(Arr::get($state, 'information.last_name')),
            'shipping' => filled(Arr::get($state, 'shipping_address.address.first_name'))
                && filled(Arr::get($state, 'shipping_address.address.last_name'))
                && filled(Arr::get($state, 'shipping_address.address.address_line_1'))
                && filled(Arr::get($state, 'shipping_address.address.city'))
                && filled(Arr::get($state, 'shipping_address.address.postal_code'))
                && filled(Arr::get($state, 'shipping_address.address.country')),
            'billing' => filled(Arr::get($state, 'billing_address.address.address_line_1'))
                || (bool) Arr::get($state, 'billing_address.same_as_shipping'),
            'payment' => filled(Arr::get($state, 'payment_method.method')),
            'review' => (bool) Arr::get($state, 'review.confirmed')
                && filled(Arr::get($state, 'payment_method.method')),
            default => true,
        };
    }

    private function stepRoute(string $stepKey): string
    {
        return (string) (Arr::get(collect($this->steps())->firstWhere('key', $stepKey), 'route') ?: 'checkout.information');
    }

    private function stepMessage(string $stepKey): string
    {
        return match ($stepKey) {
            'information' => 'Please complete your contact information before continuing checkout.',
            'shipping' => 'Please complete your shipping address before continuing checkout.',
            'billing' => 'Please complete your billing address before continuing checkout.',
            'payment' => 'Please select a secure payment method before continuing checkout.',
            'review' => 'Please review and confirm your order details before placing the order.',
            default => 'Please complete the previous checkout step before continuing.',
        };
    }

    private function checkoutSummary(array $cart, array $state): array
    {
        $productShipping = $this->shipping->productShippingTotal($cart);
        $productShippingTotal = (float) ($productShipping['total'] ?? 0);
        $productionWindow = $this->shipping->productionWindow($cart);
        $fulfillmentLines = $this->fulfillmentLines($cart, $productShipping, $productionWindow);
        $ruralSurchargeDetails = $this->ruralSurchargeForState($state);
        // The remote-area list identifies eligible destinations; the charge
        // itself comes from the selected product/fabric price tables, once per
        // shipment at the combined cart quantity tier.
        $ruralSurcharge = $ruralSurchargeDetails !== null
            ? max(0, (float) ($cart['remote_table_surcharge'] ?? 0))
            : 0.0;
        if ($ruralSurchargeDetails !== null) {
            $ruralSurchargeDetails['amount'] = round($ruralSurcharge, 2);
            $ruralSurchargeDetails['extra_charge'] = round($ruralSurcharge, 2);
            $ruralSurchargeDetails['source'] = 'product_price_table';
        }
        $automaticShippingBase = max(0, (float) ($cart['additional_shipping'] ?? 0));
        $selectedShippingPrice = round($productShippingTotal + $automaticShippingBase + $ruralSurcharge, 2);
        $shippingMethod = $this->configuredShippingSnapshot(
            $fulfillmentLines,
            $productShippingTotal,
            $automaticShippingBase,
            $ruralSurchargeDetails
        );
        $paymentMethod = $state['payment_method'] ?? [
            'method' => null,
            'code' => null,
            'label' => 'Payment method not selected',
            'amount' => null,
        ];

        // Shipping is a separate charge category. Product-level shipping,
        // automatic delivery, and remote area surcharges are combined once here.
        $total = round(max(0, $cart['subtotal'] + $cart['customization_total'] - $cart['discount'] + $selectedShippingPrice + $cart['tax']), 2);

        if (is_array($paymentMethod) && filled($paymentMethod['method'] ?? null)) {
            $paymentMethod['amount'] = $total;
            $paymentMethod['display_amount'] = \App\Support\MarketContext::format($total);
        }

        return [
            'currency' => $cart['currency'] ?? MarketContext::current(),
            'items' => $cart['items'],
            'quantity' => $cart['quantity'],
            'subtotal' => $cart['subtotal'],
            'customization_total' => $cart['customization_total'],
            'discount' => $cart['discount'],
            'sale_savings' => $cart['sale_savings'] ?? 0,
            'total_discount' => $cart['total_discount'] ?? $cart['discount'],
            'merchandise_before_offers' => $cart['merchandise_before_offers'] ?? ($cart['subtotal'] + $cart['customization_total']),
            'referral_discount' => $cart['referral_discount'] ?? 0,
            'referral_offer' => $cart['referral_offer'] ?? [],
            'reward_discount' => $cart['reward_discount'] ?? 0,
            'reward' => $cart['reward'] ?? [],
            'coupon_code' => $cart['coupon_code'] ?? null,
            'shipping_base' => round($productShippingTotal + $automaticShippingBase, 2),
            'rural_surcharge' => round($ruralSurcharge, 2),
            'rural_surcharge_details' => $ruralSurchargeDetails,
            'remote_price_missing' => $ruralSurchargeDetails !== null && ($cart['remote_table_surcharge'] ?? null) === null,
            'product_shipping_total' => round($productShippingTotal, 2),
            'product_shipping_lines' => $productShipping['lines'] ?? [],
            'production_lines' => $productionWindow['lines'] ?? [],
            'fulfillment_lines' => $fulfillmentLines,
            'shipping' => round($selectedShippingPrice, 2),
            'tax' => $cart['tax'],
            'total' => $total,
            'shipping_method' => $shippingMethod,
            'payment_method' => $paymentMethod,
        ];
    }

    private function fulfillmentLines(array $cart, array $productShipping, array $productionWindow): array
    {
        $shippingByKey = collect((array) ($productShipping['lines'] ?? []))->keyBy('item_key');
        $productionByKey = collect((array) ($productionWindow['lines'] ?? []))->keyBy('item_key');

        return collect((array) ($cart['items'] ?? []))->map(function (array $item) use ($shippingByKey, $productionByKey): array {
            $itemKey = (string) ($item['key'] ?? '');
            $snapshot = (array) Arr::get($item, 'customization.fulfillment', []);
            $production = is_array($snapshot['production'] ?? null)
                ? $snapshot['production']
                : (array) ($productionByKey->get($itemKey) ?? []);
            $shipping = is_array($snapshot['shipping'] ?? null)
                ? $snapshot['shipping']
                : (array) ($shippingByKey->get($itemKey) ?? []);

            if ($shipping !== []) {
                $shippingLine = (array) ($shippingByKey->get($itemKey) ?? []);
                $shipping = array_merge($shipping, [
                    'code' => (string) ($shipping['code'] ?? $shippingLine['code'] ?? ''),
                    'label' => (string) ($shipping['label'] ?? $shippingLine['method'] ?? 'Selected shipping'),
                    'amount' => round((float) ($shippingLine['amount'] ?? $shipping['amount'] ?? 0), 2),
                    'display_amount' => (string) ($shippingLine['display_amount'] ?? $shipping['display_amount'] ?? \App\Support\MarketContext::format((float) ($shippingLine['amount'] ?? $shipping['amount'] ?? 0))),
                    'price_status' => (string) ($shippingLine['price_status'] ?? $shipping['price_status'] ?? 'priced'),
                    'minimum_days' => max(0, (int) ($shipping['minimum_days'] ?? $shippingLine['minimum_days'] ?? 0)),
                    'maximum_days' => max(0, (int) ($shipping['maximum_days'] ?? $shippingLine['maximum_days'] ?? $shipping['minimum_days'] ?? 0)),
                ]);
            }

            if ($production !== []) {
                $productionLine = (array) ($productionByKey->get($itemKey) ?? []);
                $production = array_merge($production, [
                    'code' => (string) ($production['code'] ?? $productionLine['code'] ?? ''),
                    'label' => (string) ($production['label'] ?? $productionLine['production_option'] ?? 'Standard production'),
                    'amount' => round((float) ($production['amount'] ?? $productionLine['amount'] ?? 0), 2),
                    'display_amount' => (string) ($production['display_amount'] ?? $productionLine['display_amount'] ?? (((float) ($production['amount'] ?? $productionLine['amount'] ?? 0)) > 0
                        ? \App\Support\MarketContext::format((float) ($production['amount'] ?? $productionLine['amount'] ?? 0))
                        : 'Included')),
                    'minimum_days' => max(0, (int) ($production['minimum_days'] ?? $productionLine['minimum_days'] ?? 0)),
                    'maximum_days' => max(0, (int) ($production['maximum_days'] ?? $productionLine['maximum_days'] ?? $production['minimum_days'] ?? 0)),
                ]);
            }

            $productionMin = max(0, (int) ($production['minimum_days'] ?? 0));
            $productionMax = max($productionMin, (int) ($production['maximum_days'] ?? $productionMin));
            $shippingMin = max(0, (int) ($shipping['minimum_days'] ?? 0));
            $shippingMax = max($shippingMin, (int) ($shipping['maximum_days'] ?? $shippingMin));

            return [
                'item_key' => $itemKey,
                'product' => (string) Arr::get($item, 'product.short_title', Arr::get($item, 'product.title', 'Product')),
                'quantity' => max(1, (int) ($item['quantity'] ?? 1)),
                'production' => $production !== [] ? $production : null,
                'shipping' => $shipping !== [] ? $shipping : null,
                'estimated_minimum_days' => $productionMin + $shippingMin,
                'estimated_maximum_days' => $productionMax + $shippingMax,
            ];
        })->values()->all();
    }

    private function configuredShippingSnapshot(
        array $fulfillmentLines,
        float $productShippingTotal,
        float $automaticShippingBase,
        ?array $ruralSurcharge
    ): array {
        $shippingLabels = collect($fulfillmentLines)
            ->pluck('shipping.label')
            ->filter()
            ->unique()
            ->values();
        $minimumDays = (int) collect($fulfillmentLines)->max('estimated_minimum_days');
        $maximumDays = (int) collect($fulfillmentLines)->max('estimated_maximum_days');
        // No configured durations: keep the previous 8-12-day fallback.
        $snapshotMin = ($minimumDays > 0 || $maximumDays > 0) ? max(1, $minimumDays) : 8;
        $snapshotMax = ($minimumDays > 0 || $maximumDays > 0)
            ? max($snapshotMin, $maximumDays) : 12;
        // A mixed order is conservatively anchored to artwork approval when any
        // selected line requires it. The original line-level choices remain saved.
        $requiresArtwork = collect($fulfillmentLines)->contains(fn (array $line) =>
            (bool) data_get($line, 'shipping.starts_after_artwork_approval', false));
        $productionMin = (int) collect($fulfillmentLines)->max('production.minimum_days');
        $productionMax = (int) collect($fulfillmentLines)->max('production.maximum_days');
        $transitMin = (int) collect($fulfillmentLines)->max('shipping.minimum_days');
        $transitMax = (int) collect($fulfillmentLines)->max('shipping.maximum_days');
        $ruralAmount = max(0, (float) ($ruralSurcharge['amount'] ?? 0));
        $additionalCharge = round(max(0, $automaticShippingBase) + $ruralAmount, 2);
        $selectedShippingTotal = round(max(0, $productShippingTotal) + $additionalCharge, 2);

        $title = match ($shippingLabels->count()) {
            0 => $automaticShippingBase > 0 ? 'Automatic standard delivery' : 'Shipping included with configured products',
            1 => (string) $shippingLabels->first(),
            default => 'Shipping selected per product',
        };

        $eta = ($minimumDays > 0 || $maximumDays > 0)
            ? 'Production and delivery estimate: '.$minimumDays.'–'.max($minimumDays, $maximumDays).' business days'
            : 'Delivery timing follows the production and shipping methods selected for each product.';

        return [
            'code' => 'product-configured-shipping',
            'title' => $title,
            'description' => 'Shipping methods were selected while configuring the products in this order.',
            'eta' => $eta,
            'base_price' => round(max(0, $productShippingTotal + $automaticShippingBase), 2),
            'price' => $selectedShippingTotal,
            'display_price' => $selectedShippingTotal > 0
                ? \App\Support\MarketContext::format($selectedShippingTotal)
                : 'Included',
            'additional_display_price' => \App\Support\MarketContext::format($additionalCharge),
            'product_shipping_total' => round(max(0, $productShippingTotal), 2),
            'rural_surcharge' => $ruralSurcharge,
            'source' => 'product_configuration',
            'totals_separated' => true,
            // Immutable business-day duration contract for future recalculation.
            'minimum_days' => $snapshotMin,
            'maximum_days' => $snapshotMax,
            'delivery_estimate' => [
                'start_event' => $requiresArtwork ? 'artwork_confirmation' : 'order_placement',
                'production_minimum_days' => $productionMin,
                'production_maximum_days' => $productionMax,
                'transit_minimum_days' => $transitMin,
                'transit_maximum_days' => $transitMax,
                'total_minimum_business_days' => $snapshotMin,
                'total_maximum_business_days' => $snapshotMax,
                'product_lines' => $fulfillmentLines,
            ],
            'lines' => $fulfillmentLines,
        ];
    }

    private function shippingMethods(array $cart, array $state = []): array
    {
        $address = (array) Arr::get($state, 'shipping_address.address', []);
        $surcharge = $this->ruralSurchargeForState($state);

        return $this->shipping->availableMethods($cart, $address, $surcharge);
    }

    private function ruralSurchargeForState(array $state): ?array
    {
        $addresses = [(array) Arr::get($state, 'shipping_address.address', [])];
        foreach ((array) Arr::get($state, 'shipping_address.shipments', []) as $shipment) {
            $addresses[] = (array) ($shipment['address'] ?? []);
        }
        $seen = [];
        foreach ($addresses as $address) {
            if (! filled($address['postal_code'] ?? null)) continue;
            $identity = strtolower(implode('|', [
                $address['postal_code'] ?? '', $address['country'] ?? '',
                $address['state'] ?? '', $address['city'] ?? '',
            ]));
            if (isset($seen[$identity])) continue;
            $seen[$identity] = true;
            $match = $this->ruralSurcharges->resolve(
                $address['postal_code'] ?? null,
                $address['country'] ?? 'United States',
                $address['state'] ?? null,
                $address['city'] ?? null,
            );
            if ($match !== null) return $match;
        }
        return null;
    }

    private function paymentOptions(array $summary, ?User $user = null): array
    {
        return $this->payments->availableMethods($summary, $user);
    }

    private function validateSelectedPaymentMethod(array $summary, ?User $user = null): void
    {
        $payment = (array) ($summary['payment_method'] ?? []);
        $method = (string) ($payment['method'] ?? '');
        $availableMethods = $this->paymentOptions($summary, $user);

        if ($method === '') {
            throw ValidationException::withMessages([
                'payment_method' => 'Please choose a payment method before placing the order.',
            ]);
        }

        if ($method === 'saved_card') {
            $savedGateway = $this->payments->savedCardGateway($availableMethods);
            $savedPaymentMethodId = (int) ($payment['saved_payment_method_id'] ?? 0);

            if (! $savedGateway || ! $user instanceof User || $savedPaymentMethodId < 1) {
                throw ValidationException::withMessages([
                    'payment_method' => 'The selected saved payment method is no longer available.',
                ]);
            }

            $exists = $user->customerPaymentMethods()->whereKey($savedPaymentMethodId)->exists();

            if (! $exists) {
                throw ValidationException::withMessages([
                    'payment_method' => 'The selected saved payment method does not belong to your account.',
                ]);
            }

            return;
        }

        $available = collect($availableMethods)->contains(fn (array $option): bool => (string) ($option['code'] ?? '') === $method);

        if (! $available) {
            throw ValidationException::withMessages([
                'payment_method' => 'The selected payment method is no longer available for this order total.',
            ]);
        }
    }

    private function steps(): array
    {
        return [
            ['key' => 'information', 'label' => 'Contact & plan', 'route' => 'checkout.information'],
            ['key' => 'shipping', 'label' => 'Delivery details', 'route' => 'checkout.shipping-address'],
            ['key' => 'review', 'label' => 'Review & pay', 'route' => 'checkout.review'],
        ];
    }
}
