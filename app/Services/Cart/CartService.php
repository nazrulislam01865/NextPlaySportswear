<?php

namespace App\Services\Cart;

use App\Support\ArtworkFieldSettings;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\ShoppingCart;
use App\Models\ShoppingCartItem;
use App\Models\User;
use App\Services\Discounts\CouponService;
use App\Services\Promotions\SaleCampaignService;
use App\Services\Referrals\ReferralOfferService;
use App\Services\Rewards\RewardService;
use App\Services\Storefront\ProductCatalogService;
use App\Support\DerivedFabricPriceTable;
use App\Support\PriceTableShipping;
use App\Support\OrderShippingCharges;
use App\Support\PriceTableUnitPrice;
use App\Support\MarketContext;
use App\Support\ProductRoster;
use App\Support\ProductOrderQuantity;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class CartService
{
    private const SESSION_ITEMS_KEY = 'nextplay_cart.items';
    private const SESSION_COUPON_KEY = 'nextplay_cart.coupon_code';

    private ?bool $databaseCartIsAvailable = null;

    /** @var array<int, array<string, mixed>> */
    private array $headerSummaryCache = [];

    private readonly SaleCampaignService $saleCampaigns;

    private readonly ReferralOfferService $referrals;

    private readonly RewardService $rewards;

    public function __construct(
        private readonly ProductCatalogService $products,
        private readonly CouponService $coupons,
        ?SaleCampaignService $saleCampaigns = null,
        ?ReferralOfferService $referrals = null,
        ?RewardService $rewards = null,
    ) {
        // Keep direct construction used by existing backend tests compatible while
        // production requests continue to receive these services through Laravel DI.
        $this->saleCampaigns = $saleCampaigns ?? app(SaleCampaignService::class);
        $this->referrals = $referrals ?? app(ReferralOfferService::class);
        $this->rewards = $rewards ?? app(RewardService::class);
    }

    public function summary(bool $preview = false): array
    {
        $preview = $preview && MarketContext::current() === 'USD';
        $items = $preview ? $this->previewItems() : $this->items();
        // Resolve configured currency symbols at the application boundary, once
        // per denomination. The pricing calculator stays a pure calculation.
        $currencySymbols = [];
        foreach ($items as $item) {
            $currency = (string) ($item['product']['currency'] ?? 'USD');
            $currencySymbols[$currency] ??= MarketContext::symbol($currency);
        }
        $shippingQuote = OrderShippingCharges::forCart($items, $currencySymbols);
        $items = $shippingQuote['items'];
        $legacyBenefits = MarketContext::current() === 'USD';
        $couponCode = $preview ? 'TEAM10' : $this->couponCode();

        $subtotal = (float) collect($items)->sum('line_subtotal');
        // Customization contains only genuine product customization and production
        // surcharges. Product-level shipping is kept in its own total.
        $customizationTotal = (float) collect($items)->sum('customization_total');
        $merchandiseTotal = $subtotal + $customizationTotal;
        $quantity = (int) collect($items)->sum('quantity');
        $couponValidation = $couponCode
            ? $this->coupons->validateForCart($couponCode, (float) $merchandiseTotal, $quantity, $this->currentUser())
            : null;
        $couponDiscount = $couponValidation['valid'] ?? false ? (float) $couponValidation['discount'] : 0.00;
        $referralOffer = $this->referrals->cartAdjustment(
            $merchandiseTotal,
            (bool) ($couponValidation['valid'] ?? false),
            $this->currentUser()
        );
        $referralDiscount = (float) ($referralOffer['amount'] ?? 0.00);
        $reward = $this->rewards->cartAdjustment(
            max(0, $merchandiseTotal - $couponDiscount - $referralDiscount),
            $this->currentUser()
        );
        $rewardDiscount = (float) ($reward['amount'] ?? 0.00);
        $discount = $couponDiscount + $referralDiscount + $rewardDiscount;
        // Prices in line_subtotal already reflect sale offers. Surface those
        // savings for the customer without subtracting them a second time.
        $saleSavings = round((float) collect($items)->sum(function (array $item): float {
            return max(0, (float) ($item['offer_savings'] ?? max(0,
                ((float) ($item['original_unit_price'] ?? $item['unit_price'] ?? 0)
                    - (float) ($item['unit_price'] ?? 0)) * (int) ($item['quantity'] ?? 0)
            )));
        }), 2);
        $totalSavings = round($saleSavings + $discount, 2);
        // One shipment: only use the generic fallback when no product has a
        // configured shipping method. Never add two separate shipment bases.
        $additionalShipping = ! $legacyBenefits || $shippingQuote['has_configured_shipping']
            || collect($items)->contains(fn (array $item): bool => (bool) data_get($item, 'product.independent_market_book', false)) ? 0.0
            : $this->calculateShipping($merchandiseTotal, $quantity);
        $productShippingTotal = (float) collect($items)->sum('product_shipping_total');
        // Product-level shipping is chosen inside the product configurator and is
        // therefore part of the configured product price the customer has already
        // seen before adding the item to cart. Keep generic/remote checkout shipping
        // separate, but include this configured charge in the cart's visible subtotal.
        $configuredItemsTotal = $merchandiseTotal + $productShippingTotal;
        $shipping = $additionalShipping + $productShippingTotal;
        $tax = $this->calculateTax($merchandiseTotal - $discount);
        $total = max(0, $merchandiseTotal - $discount + $shipping + $tax);

        return [
            'currency' => MarketContext::current(),
            'items' => array_values($items),
            'coupon_code' => ($couponValidation['valid'] ?? false) ? $couponCode : null,
            'coupon_error' => ($couponCode && ! ($couponValidation['valid'] ?? false)) ? ($couponValidation['message'] ?? 'This promo code is not valid for the current cart.') : null,
            'coupon_message' => ($couponValidation['valid'] ?? false) ? ($couponValidation['message'] ?? 'Promo code applied successfully.') : null,
            'coupon_id' => $couponValidation['coupon_id'] ?? null,
            'coupon_snapshot' => $couponValidation['snapshot'] ?? null,
            'subtotal' => round($subtotal, 2),
            'customization_total' => round($customizationTotal, 2),
            'merchandise_total' => round($merchandiseTotal, 2),
            'merchandise_before_offers' => round($merchandiseTotal + $saleSavings, 2),
            'sale_savings' => $saleSavings,
            'total_discount' => $totalSavings,
            'configured_items_total' => round($configuredItemsTotal, 2),
            'estimated_subtotal' => round(max(0, $configuredItemsTotal - $discount), 2),
            'discount' => round($discount, 2),
            'coupon_discount' => round($couponDiscount, 2),
            'referral_discount' => round($referralDiscount, 2),
            'referral_offer' => $referralOffer,
            'reward_discount' => round($rewardDiscount, 2),
            'reward' => $reward,
            'shipping' => round($shipping, 2),
            'additional_shipping' => round($additionalShipping, 2),
            'product_shipping_total' => round($productShippingTotal, 2),
            'remote_table_surcharge' => $shippingQuote['remote_rate'],
            'tax' => round($tax, 2),
            'total' => round($total, 2),
            'quantity' => $quantity,
            'product_count' => count($items),
            'is_empty' => count($items) === 0,
            'is_preview' => $preview,
            'checkout_ready' => count($items) > 0
                && collect($items)->every(fn (array $item): bool => blank($item['configuration_error'] ?? null)),
            'trust_points' => $this->trustPoints(),
            'payment_badges' => ['Visa', 'Mastercard', 'PayPal', 'Stripe', 'Bank Transfer'],
        ];
    }


    /**
     * Return the small, read-only cart payload used by the global header.
     *
     * This intentionally uses the persisted cart item snapshot and calculated
     * totals. It never reloads the full product builder configuration, reprices
     * items, validates coupons, or writes to the database while rendering a page.
     *
     * @return array<string, mixed>
     */
    public function headerSummary(int $limit = 4): array
    {
        $limit = max(1, min($limit, 8));

        if (array_key_exists($cacheKey = MarketContext::current().':'.$limit, $this->headerSummaryCache)) {
            return $this->headerSummaryCache[$cacheKey];
        }

        $legacyItems = collect((array) session($this->itemsKey(), []))
            ->map(fn (mixed $item): array => $this->headerItemFromArray((array) $item))
            ->filter()
            ->values();

        $databaseItems = collect();
        $databaseItemCount = 0;
        $databaseQuantity = 0;
        $databaseTotal = 0.0;

        if ($this->databaseCartAvailable()) {
            $cart = $this->currentCartReadOnly();

            if ($cart instanceof ShoppingCart) {
                $totals = $cart->items()
                    ->selectRaw('COUNT(*) as item_count')
                    ->selectRaw('COALESCE(SUM(quantity), 0) as total_quantity')
                    ->selectRaw('COALESCE(SUM(line_total), 0) as current_total')
                    ->first();

                $databaseItemCount = (int) ($totals?->item_count ?? 0);
                $databaseQuantity = (int) ($totals?->total_quantity ?? 0);
                $databaseTotal = (float) ($totals?->current_total ?? 0);

                $databaseItems = $cart->items()
                    ->select([
                        'item_key',
                        'product_slug',
                        'quantity',
                        'unit_price',
                        'line_subtotal',
                        'customization_total',
                        'line_total',
                        'product_snapshot',
                        'created_at',
                    ])
                    ->orderBy('created_at')
                    ->limit($limit)
                    ->get()
                    ->map(fn (ShoppingCartItem $item): array => $this->headerItemFromRecord($item))
                    ->filter()
                    ->values();
            }
        }

        $legacyItemCount = $legacyItems->count();
        $legacyQuantity = (int) $legacyItems->sum('quantity');
        $legacyTotal = (float) $legacyItems->sum('line_total');
        $items = $databaseItems
            ->concat($legacyItems)
            ->take($limit)
            ->values();

        $totalItems = $databaseItemCount + $legacyItemCount;
        $quantity = $databaseQuantity + $legacyQuantity;
        $total = round($databaseTotal + $legacyTotal, 2);

        return $this->headerSummaryCache[$cacheKey] = [
            'currency' => MarketContext::current(),
            'items' => $items->all(),
            'total_items' => $totalItems,
            'remaining_items' => max(0, $totalItems - $items->count()),
            'quantity' => $quantity,
            'subtotal' => $total,
            'total' => $total,
            'is_empty' => $totalItems === 0,
            'checkout_ready' => $totalItems > 0,
        ];
    }

    public function items(): array
    {
        if (! $this->databaseCartAvailable()) {
            return $this->sessionItems();
        }

        $cart = $this->currentCart($this->hasLegacySessionCart());

        if (! $cart instanceof ShoppingCart) {
            return [];
        }

        $this->importLegacySessionCart($cart);

        return $cart->items()
            ->orderBy('created_at')
            ->get()
            ->map(fn (ShoppingCartItem $item): array => $this->cartItemArray($item))
            ->filter()
            ->values()
            ->all();
    }

    public function findItem(string $key): ?array
    {
        if (! $this->databaseCartAvailable()) {
            return collect($this->sessionItems())
                ->first(fn (array $item): bool => hash_equals((string) ($item['key'] ?? ''), $key));
        }

        $cart = $this->currentCart($this->hasLegacySessionCart());

        if (! $cart instanceof ShoppingCart) {
            return null;
        }

        $this->importLegacySessionCart($cart);

        $record = $cart->items()->where('item_key', $key)->first();

        return $record instanceof ShoppingCartItem ? $this->cartItemArray($record) : null;
    }

    public function count(): int
    {
        $legacyQuantity = (int) collect((array) session($this->itemsKey(), []))
            ->sum(fn (mixed $item): int => max(0, (int) data_get($item, 'quantity', 0)));

        if (! $this->databaseCartAvailable()) {
            return $legacyQuantity;
        }

        $cart = $this->currentCart(false);

        if (! $cart instanceof ShoppingCart) {
            return $legacyQuantity;
        }

        return (int) $cart->items()->sum('quantity') + $legacyQuantity;
    }

    public function store(array $payload): array
    {
        $item = $this->prepareCartItem($payload);

        if (! $this->databaseCartAvailable()) {
            return $this->storeSessionItem($item, true);
        }

        $cart = $this->currentCart(true);
        abort_unless($cart instanceof ShoppingCart, 500, 'Unable to create a shopping cart.');

        $this->importLegacySessionCart($cart);
        $this->persistCartItem($cart, $item, true);
        $this->touchCart($cart);

        return $this->summary();
    }

    /**
     * Add several prepared product selections while resolving and touching the
     * active cart only once. This is used by Order Again to avoid recalculating
     * the complete cart after every individual order item.
     *
     * Invalid or unpublished products are skipped, matching the existing
     * repeat-order behaviour.
     *
     * @param  array<int, array<string, mixed>>  $payloads
     */
    public function storeMany(array $payloads): int
    {
        if ($payloads === []) {
            return 0;
        }

        if (! $this->databaseCartAvailable()) {
            $added = 0;

            foreach ($payloads as $payload) {
                try {
                    $this->store((array) $payload);
                    $added++;
                } catch (HttpExceptionInterface) {
                    // Removed or invalid catalog products are skipped.
                }
            }

            return $added;
        }

        $cart = $this->currentCart(true);
        abort_unless($cart instanceof ShoppingCart, 500, 'Unable to create a shopping cart.');

        $this->importLegacySessionCart($cart);
        $added = 0;

        foreach ($payloads as $payload) {
            try {
                $item = $this->prepareCartItem((array) $payload);
                $this->persistCartItem($cart, $item, true);
                $added++;
            } catch (HttpExceptionInterface) {
                // Removed or invalid catalog products are skipped.
            }
        }

        if ($added > 0) {
            $this->touchCart($cart);
        }

        return $added;
    }

    public function replace(string $key, array $payload): array
    {
        $existing = $this->findItem($key);

        abort_if($existing === null, 404, 'The cart item you are trying to edit no longer exists.');
        abort_unless(
            hash_equals((string) ($existing['product_slug'] ?? ''), (string) ($payload['product_slug'] ?? '')),
            422,
            'The selected product does not match this cart item.'
        );

        $product = $this->products->findBySlug((string) $payload['product_slug']);

        abort_if($product === null
            || strtoupper((string) ($product['currency'] ?? 'USD')) !== MarketContext::current()
            || ! empty($product['market_unpriced']), 404);
        abort_if(! empty($product['market_charge_incomplete']), 422, 'This product has an incomplete additional charge in your shopping region. Please contact us before ordering.');

        $customization = $this->sanitizeCustomization($payload, $product, (int) ($payload['quantity'] ?? 1));
        $configuredQuantity = (int) collect($customization['configuration']['quantities'] ?? [])->sum();
        $quantity = $this->sanitizeQuantity($configuredQuantity > 0 ? $configuredQuantity : (int) ($payload['quantity'] ?? 1), $product);
        $this->validateRequiredConfiguration($product, $customization);
        $newKey = $this->makeItemKey($product['slug'], $customization);

        $item = $this->repriceItem([
            'key' => $newKey,
            'product_slug' => $product['slug'],
            'quantity' => $quantity,
            'customization' => $customization,
            'created_at' => $existing['created_at'] ?? now()->toIso8601String(),
            'updated_at' => now()->toIso8601String(),
        ]);

        if (! $this->databaseCartAvailable()) {
            $items = $this->sessionItems();
            $existingIndex = collect($items)->search(
                fn (array $cartItem): bool => hash_equals((string) ($cartItem['key'] ?? ''), $key)
            );

            abort_if($existingIndex === false, 404, 'The cart item you are trying to edit no longer exists.');

            $duplicateExists = collect($items)->contains(function (array $cartItem, int $index) use ($existingIndex, $newKey): bool {
                return $index !== $existingIndex
                    && hash_equals((string) ($cartItem['key'] ?? ''), $newKey);
            });

            abort_if($duplicateExists, 422, 'Another cart item already uses these exact options. Choose a different configuration or remove the duplicate item first.');

            $items[$existingIndex] = $item;
            session()->put($this->itemsKey(), array_values($items));

            return $this->summary();
        }

        $cart = $this->currentCart($this->hasLegacySessionCart());
        abort_unless($cart instanceof ShoppingCart, 404, 'The cart item you are trying to edit no longer exists.');

        $this->importLegacySessionCart($cart);
        $record = $cart->items()->where('item_key', $key)->first();
        abort_unless($record instanceof ShoppingCartItem, 404, 'The cart item you are trying to edit no longer exists.');

        $duplicateExists = $cart->items()
            ->where('item_key', $newKey)
            ->where($record->getKeyName(), '!=', $record->getKey())
            ->exists();

        abort_if($duplicateExists, 422, 'Another cart item already uses these exact options. Choose a different configuration or remove the duplicate item first.');

        $this->persistCalculatedCartItem($record, $item);
        $this->touchCart($cart);

        return $this->summary();
    }

    public function update(string $key, int $quantity): array
    {
        if (! $this->databaseCartAvailable()) {
            return $this->updateSessionItem($key, $quantity);
        }

        $cart = $this->currentCart(false);

        if (! $cart instanceof ShoppingCart) {
            return $this->summary();
        }

        $record = $cart->items()->where('item_key', $key)->first();

        if ($record instanceof ShoppingCartItem) {
            $product = $this->products->findBySlug((string) $record->product_slug);
            $quantity = $product ? $this->sanitizeQuantity($quantity, $product) : max(1, $quantity);
            $record->quantity = $quantity;
            if ($product) {
                $record->customization = $this->applyCartQuantityToCustomization((array) ($record->customization ?? []), $quantity);
            }
            $record->save();
            // cartItemArray persists valid prices; do not overwrite the snapshot
            // with an incomplete price when this quantity has no production rule.
            $this->cartItemArray($record);
            $this->touchCart($cart);
        }

        return $this->summary();
    }

    public function remove(string $key): array
    {
        if (! $this->databaseCartAvailable()) {
            return $this->removeSessionItem($key);
        }

        $cart = $this->currentCart(false);

        if ($cart instanceof ShoppingCart) {
            $cart->items()->where('item_key', $key)->delete();
            $this->touchCart($cart);
        }

        return $this->summary();
    }

    public function applyCoupon(?string $code): array
    {
        $code = $this->coupons->normalizeCode($code);
        $items = $this->items();
        $subtotal = (float) collect($items)->sum('line_subtotal');
        $customizationTotal = (float) collect($items)->sum('customization_total');
        $quantity = (int) collect($items)->sum('quantity');
        $validation = $this->coupons->validateForCart($code, $subtotal + $customizationTotal, $quantity, $this->currentUser());

        if (! ($validation['valid'] ?? false)) {
            $summary = $this->summary();
            $summary['coupon_error'] = $validation['message'] ?? 'This promo code is not valid for the current cart.';
            $summary['coupon_message'] = null;
            return $summary;
        }

        if (! $this->databaseCartAvailable()) {
            session()->put($this->couponKey(), $code);
            $summary = $this->summary();
            $summary['coupon_message'] = $validation['message'] ?? 'Promo code applied successfully.';
            $summary['coupon_error'] = null;
            return $summary;
        }

        $cart = $this->currentCart(true);
        abort_unless($cart instanceof ShoppingCart, 500, 'Unable to create a shopping cart.');

        $this->importLegacySessionCart($cart);
        $cart->forceFill([
            'coupon_code' => $code,
            'coupon_id' => $validation['coupon_id'] ?? null,
            'last_activity_at' => now(),
        ])->save();

        $summary = $this->summary();
        $summary['coupon_message'] = $validation['message'] ?? 'Promo code applied successfully.';
        $summary['coupon_error'] = null;

        return $summary;
    }

    public function removeCoupon(): array
    {
        if (! $this->databaseCartAvailable()) {
            session()->forget($this->couponKey());

            return $this->summary();
        }

        $cart = $this->currentCart(false);

        if ($cart instanceof ShoppingCart) {
            $cart->forceFill([
                'coupon_code' => null,
                'coupon_id' => null,
                'last_activity_at' => now(),
            ])->save();
        }

        return $this->summary();
    }

    public function appliedCouponValidation(?string $customerEmail = null, ?User $user = null): ?array
    {
        $code = $this->couponCode();

        if (! $code) {
            return null;
        }

        $summary = $this->summary();

        return $this->coupons->validateForCart(
            $code,
            (float) ($summary['merchandise_total'] ?? (($summary['subtotal'] ?? 0) + ($summary['customization_total'] ?? 0))),
            (int) ($summary['quantity'] ?? 0),
            $user ?: $this->currentUser(),
            $customerEmail
        );
    }

    /** Recheck the priced coupon while holding its row lock until the order commits. */
    public function validateCouponForOrder(array $quoted, array $cart, User $customer, string $email): array
    {
        $current = $this->coupons->validateForCart(
            $quoted['code'], (float) $cart['merchandise_total'], (int) $cart['quantity'], $customer, $email, true
        );
        if (! ($current['valid'] ?? false)
            || ($current['coupon_id'] ?? null) !== ($quoted['coupon_id'] ?? null)
            || ($current['snapshot']['currency'] ?? null) !== ($cart['currency'] ?? MarketContext::current())
            || (isset($quoted['snapshot']['currency']) && $quoted['snapshot']['currency'] !== $current['snapshot']['currency'])
            || round((float) ($current['discount'] ?? 0), 2) !== round((float) ($cart['coupon_discount'] ?? 0), 2)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'coupon_code' => 'The promo code has changed or is no longer available. Review the updated total before placing the order.',
            ]);
        }

        return $current;
    }

    public function recordCouponRedemption(Order $order, array $validated, float $discountAmount, User $customer): void
    {
        // Legacy configuration-only offers have no database coupon/redemption.
        if (! (($validated['coupon'] ?? null) instanceof Coupon) || $discountAmount <= 0) {
            return;
        }

        $this->coupons->recordRedemption(
            $validated['coupon'], $order, (float) $order->subtotal + (float) $order->customization_total,
            $discountAmount, $this->currentCart(false), $customer
        );
    }

    public function clear(bool $converted = false): void
    {
        if (! $this->databaseCartAvailable()) {
            session()->forget([$this->itemsKey(), $this->couponKey()]);

            return;
        }

        $cart = $this->currentCart(false);

        if (! $cart instanceof ShoppingCart) {
            return;
        }

        $cart->update([
            'status' => $converted ? 'converted' : 'cleared',
            'converted_at' => $converted ? now() : null,
            'last_activity_at' => now(),
        ]);
    }

    /** Claim only the guest cart from the same browser request, after successful customer login. */
    public function claimSessionCart(User $user, ?string $guestSessionId = null): void
    {
        if (! $user->isCustomer() || ! $this->databaseCartAvailable()) {
            return;
        }

        $sessionId = $this->sessionId(); // The newly rotated authenticated session.
        $guestSessionId ??= $sessionId;
        if ($sessionId === '' || $guestSessionId === '') {
            return;
        }

        DB::transaction(function () use ($user, $guestSessionId, $sessionId): void {
            // Serialize simultaneous sign-ins to this account, even if it does not have a cart yet.
            User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail(['id']);
            // Claim every basket belonging to the pre-login session, and associate
            // existing account-owned baskets with the new authenticated session as before.
            // Price or merge lines only within the market in which they were added.
            $currencies = ShoppingCart::query()->where('status', 'active')
                ->where(function ($query) use ($guestSessionId, $user): void {
                    $query->where('user_id', $user->getKey())
                        ->orWhere(function ($guest) use ($guestSessionId): void {
                            $guest->whereNull('user_id')->where('session_id', $guestSessionId);
                        });
                })
                ->distinct()->pluck('currency')->push(MarketContext::current())
                ->unique()->sort()->values();
            foreach ($currencies as $currency) {
                if (MarketContext::isKnown($currency)) {
                    MarketContext::runWith($currency, fn () => $this->claimMarketCart($user, $guestSessionId, $sessionId));
                }
            }
        }, 3);
    }

    private function claimMarketCart(User $user, string $guestSessionId, string $sessionId): void
    {
        $guestCart = ShoppingCart::query()->whereNull('user_id')
            ->where('session_id', $guestSessionId)->where('currency', MarketContext::current())->where('status', 'active')
            ->latest('updated_at')->lockForUpdate()->first();
        $userCart = ShoppingCart::query()->where('user_id', $user->getKey())
            ->where('currency', MarketContext::current())->where('status', 'active')->latest('updated_at')->lockForUpdate()->first();

        if (! $guestCart) {
            $userCart?->update(['session_id' => $sessionId, 'last_activity_at' => now()]);
            return;
        }

        if (! $userCart) {
            $guestCart->update([
                'user_id' => $user->getKey(), 'session_id' => $sessionId, 'last_activity_at' => now(),
            ]);
            return;
        }

        foreach ($guestCart->items as $item) {
            $this->mergeGuestLine($userCart, $item);
        }

        if (blank($userCart->coupon_code) && filled($guestCart->coupon_code)) {
            $userCart->coupon_code = $guestCart->coupon_code;
            $userCart->coupon_id = $guestCart->coupon_id;
        }

        $userCart->session_id = $sessionId;
        $userCart->last_activity_at = now();
        $userCart->save();
        $guestCart->update(['status' => 'merged', 'last_activity_at' => now()]);
    }

    private function mergeGuestLine(ShoppingCart $target, ShoppingCartItem $guest): void
    {
        $saved = $target->items()->where('item_key', $guest->item_key)->first();
        if (! $saved) {
            // Preserve the original customization, private files and line identity.
            $guest->update(['shopping_cart_id' => $target->getKey()]);
            return;
        }

        $line = $this->cartItemArray($guest);
        if ($line === []) {
            return; // This SKU is no longer published; the normal cart reader skips it.
        }

        if (! empty($line['unavailable_in_market'])) {
            // Preserve the two separate private customizations until they can be repriced.
            $guest->update(['shopping_cart_id' => $target->getKey(), 'item_key' => Str::uuid()->toString()]);
            return;
        }
        $customization = $line['customization'];
        if ($this->hasIndividualPieces($customization)) {
            // Row-specific names and files belong to a particular ordered piece.
            // Keep these two genuinely separate submissions intact; never collapse
            // row indexes, or bypass the product's combined quantity limit.
            $product = $this->products->findBySlug($guest->product_slug);
            $this->sanitizeQuantity($guest->quantity + $saved->quantity, $product);
            $guest->update(['shopping_cart_id' => $target->getKey(), 'item_key' => Str::uuid()->toString()]);
            return;
        }

        $this->persistCartItem($target, $line, true);
    }

    private function currentCartReadOnly(): ?ShoppingCart
    {
        $user = $this->currentUser();
        $sessionId = $this->sessionId();

        if ($user instanceof User) {
            return ShoppingCart::query()
                ->where('user_id', $user->id)
                ->where('currency', MarketContext::current())->where('status', 'active')
                ->latest('updated_at')
                ->first();
        }

        if ($sessionId === '') {
            return null;
        }

        return ShoppingCart::query()
            ->whereNull('user_id')
            ->where('session_id', $sessionId)
            ->where('currency', MarketContext::current())->where('status', 'active')
            ->latest('updated_at')
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function headerItemFromRecord(ShoppingCartItem $record): array
    {
        return $this->headerItemFromArray([
            'key' => $record->item_key,
            'product_slug' => $record->product_slug,
            'quantity' => (int) $record->quantity,
            'unit_price' => (float) $record->unit_price,
            'line_subtotal' => (float) $record->line_subtotal,
            'customization_total' => (float) $record->customization_total,
            'line_total' => (float) $record->line_total,
            'product' => (array) ($record->product_snapshot ?? []),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function headerItemFromArray(array $item): array
    {
        $slug = trim((string) ($item['product_slug'] ?? data_get($item, 'product.slug', '')));
        $quantity = max(0, (int) ($item['quantity'] ?? 0));

        if ($slug === '' || $quantity < 1) {
            return [];
        }

        $product = (array) ($item['product'] ?? $item['product_snapshot'] ?? []);
        $title = trim((string) ($product['short_title'] ?? $product['title'] ?? ''));

        if ($title === '') {
            $title = str($slug)->replace('-', ' ')->headline()->toString();
        }

        $unitPrice = (float) ($item['unit_price'] ?? $product['base_price'] ?? 0);
        // line_total is the authoritative configured product total. It already
        // contains base/tier pricing, selected options, production, size/fixed
        // charges, and the product-level shipping selected on the product page.
        $lineTotal = (float) ($item['line_total'] ?? 0);

        if ($lineTotal <= 0) {
            $lineTotal = (float) ($item['line_subtotal'] ?? ($unitPrice * $quantity))
                + (float) ($item['customization_total'] ?? 0)
                + (float) ($item['product_shipping_total'] ?? 0);
        }

        if ($lineTotal <= 0) {
            $lineTotal = ($unitPrice + (float) ($item['customization_unit_price'] ?? 0)) * $quantity;
        }
        $displayUnitPrice = $quantity > 0 ? $lineTotal / $quantity : $unitPrice;

        $product = array_merge([
            'slug' => $slug,
            'title' => $title,
            'short_title' => $title,
            'image' => asset('images/product-placeholder.svg'),
            'alt' => $title,
            'url' => route('products.show', $slug),
        ], $product);

        if (blank($product['url'] ?? null)) {
            $product['url'] = route('products.show', $slug);
        }

        if (blank($product['image'] ?? null)) {
            $product['image'] = asset('images/product-placeholder.svg');
        }

        return [
            'key' => (string) ($item['key'] ?? ''),
            'product_slug' => $slug,
            'product' => $product,
            'quantity' => $quantity,
            'unit_price' => round($unitPrice, 2),
            'display_unit_price' => round($displayUnitPrice, 2),
            'line_total' => round($lineTotal, 2),
        ];
    }

    private function databaseCartAvailable(): bool
    {
        return $this->databaseCartIsAvailable ??= Schema::hasTable('shopping_carts')
            && Schema::hasTable('shopping_cart_items');
    }

    private function currentCart(bool $create = false): ?ShoppingCart
    {
        $user = auth()->user();
        $user = $user instanceof User ? $user : null;
        $sessionId = $this->sessionId();

        if ($user instanceof User) {
            $cart = ShoppingCart::query()
                ->where('user_id', $user->id)
                ->where('currency', MarketContext::current())->where('status', 'active')
                ->latest('updated_at')
                ->first();

            if (! $cart instanceof ShoppingCart && $sessionId !== '') {
                $guestCart = ShoppingCart::query()
                    ->whereNull('user_id')
                    ->where('session_id', $sessionId)
                    ->where('currency', MarketContext::current())->where('status', 'active')
                    ->latest('updated_at')
                    ->first();

                if ($guestCart instanceof ShoppingCart) {
                    $guestCart->forceFill([
                        'user_id' => $user->id,
                        'last_activity_at' => now(),
                    ])->save();
                    $cart = $guestCart;
                }
            }

            if (! $cart instanceof ShoppingCart && $create) {
                $cart = ShoppingCart::create([
                    'user_id' => $user->id,
                    'session_id' => $sessionId ?: null,
                    'status' => 'active',
                    'currency' => MarketContext::current(),
                    'last_activity_at' => now(),
                ]);
            }

            if ($cart instanceof ShoppingCart && $sessionId !== '' && $cart->session_id !== $sessionId) {
                $cart->forceFill([
                    'session_id' => $sessionId,
                    'last_activity_at' => now(),
                ])->save();
            }

            return $cart;
        }

        if ($sessionId === '') {
            return null;
        }

        $cart = ShoppingCart::query()
            ->whereNull('user_id')
            ->where('session_id', $sessionId)
            ->where('currency', MarketContext::current())->where('status', 'active')
            ->latest('updated_at')
            ->first();

        if (! $cart instanceof ShoppingCart && $create) {
            $cart = ShoppingCart::create([
                'session_id' => $sessionId,
                'status' => 'active',
                'currency' => MarketContext::current(),
                'last_activity_at' => now(),
            ]);
        }

        return $cart;
    }

    private function cartItemArray(ShoppingCartItem $record): array
    {
        $item = [
            'key' => $record->item_key,
            'product_slug' => $record->product_slug,
            'quantity' => (int) $record->quantity,
            'customization' => $record->customization ?? [],
            'created_at' => $record->created_at?->toIso8601String(),
            'updated_at' => $record->updated_at?->toIso8601String(),
        ];

        $priced = $this->repriceItem($item, allowMissingProductionRule: true);

        if ($priced === []) {
            // Keep the original USD snapshot if a published SKU now belongs to the GBP catalogue
            // or loses its regional price book; never reinterpret that stored USD amount as GBP.
            // Preserve legacy behavior for actually unpublished/deleted USD products.
            $pausedPublishedProduct = MarketContext::current() === 'USD' && Product::query()->published()
                ->where('slug', $record->product_slug)->exists();
            if (MarketContext::current() !== 'USD' || $pausedPublishedProduct) {
                // Keep the shopper's original regional selection if the merchant pauses a
                // book. Do not quietly remove a line and let the rest be purchased as if unchanged.
                return $item + [
                    'product' => ($record->product_snapshot ?? []) + ['currency' => MarketContext::current()],
                    'unit_price' => (float) $record->unit_price, 'line_subtotal' => (float) $record->line_subtotal,
                    'customization_unit_price' => (float) $record->customization_unit_price,
                    'customization_total' => (float) $record->customization_total, 'line_total' => (float) $record->line_total,
                    'configuration_error' => 'This item is no longer available in this shopping region. Remove it before checkout.',
                    'unavailable_in_market' => true,
                ];
            }
            $record->delete();

            return [];
        }

        // Preserve the previous database price snapshot when a rule has been removed.
        // The cart can still be opened/edited, but cannot be checked out until fixed.
        if (blank($priced['configuration_error'] ?? null)) {
            $this->persistCalculatedCartItem($record, $priced);
        }

        return $priced;
    }

    /** @return array<string, mixed> */
    private function prepareCartItem(array $payload): array
    {
        $product = $this->products->findBySlug((string) ($payload['product_slug'] ?? ''));

        abort_if($product === null
            || strtoupper((string) ($product['currency'] ?? 'USD')) !== MarketContext::current()
            || ! empty($product['market_unpriced']), 404);
        abort_if(! empty($product['market_charge_incomplete']), 422, 'This product has an incomplete additional charge in your shopping region. Please contact us before ordering.');

        $customization = $this->sanitizeCustomization($payload, $product, (int) ($payload['quantity'] ?? 1));
        $configuredQuantity = (int) collect($customization['configuration']['quantities'] ?? [])->sum();
        $quantity = $this->sanitizeQuantity(
            $configuredQuantity > 0 ? $configuredQuantity : (int) ($payload['quantity'] ?? 1),
            $product
        );
        $this->validateRequiredConfiguration($product, $customization);
        $key = $this->makeItemKey($product['slug'], $customization);

        return $this->repriceItem([
            'key' => $key,
            'product_slug' => $product['slug'],
            'quantity' => $quantity,
            'customization' => $customization,
            'created_at' => now()->toIso8601String(),
            'updated_at' => now()->toIso8601String(),
        ]);
    }

    private function hasIndividualPieces(array $customization): bool
    {
        return ! empty($customization['configuration']['roster_enabled']) || ! empty($customization['personalization_files']);
    }

    private function combineSizeGrids(array $saved, array $incoming): array
    {
        // The cart reprices from size quantities whenever a grid is present.
        foreach ($saved['configuration']['quantities'] ?? [] as $size => $count) {
            $incoming['configuration']['quantities'][$size] = (int) $count + (int) ($incoming['configuration']['quantities'][$size] ?? 0);
        }
        return $incoming;
    }

    private function persistCartItem(ShoppingCart $cart, array $item, bool $merge): ShoppingCartItem
    {
        $record = $cart->items()->where('item_key', $item['key'])->first();

        if ($record instanceof ShoppingCartItem && $merge) {
            $product = $this->products->findBySlug((string) $item['product_slug']);
            $combined = $product
                ? $this->sanitizeQuantity(((int) $record->quantity) + ((int) $item['quantity']), $product)
                : ((int) $record->quantity) + ((int) $item['quantity']);
            if ($this->hasIndividualPieces($item['customization'] ?? [])) {
                // Keep per-piece roster entries and files on the submitted line.
                $item['key'] = Str::uuid()->toString();
                return $this->persistCartItem($cart, $item, false);
            }
            $record->quantity = $combined;
            $record->customization = $this->combineSizeGrids($record->customization ?? [], $item['customization'] ?? []);
            $record->updated_at = now();
            $record->save();

            return $this->persistCalculatedCartItem($record, $this->cartItemArray($record));
        }

        if (! $record instanceof ShoppingCartItem) {
            $record = new ShoppingCartItem([
                'shopping_cart_id' => $cart->id,
                'product_slug' => $item['product_slug'],
                'item_key' => $item['key'],
                'quantity' => (int) $item['quantity'],
                'customization' => $item['customization'] ?? [],
            ]);
            $record->shopping_cart_id = $cart->id;
        }

        return $this->persistCalculatedCartItem($record, $item);
    }

    private function persistCalculatedCartItem(ShoppingCartItem $record, array $item): ShoppingCartItem
    {
        if ($item === []) {
            return $record;
        }

        $product = (array) ($item['product'] ?? []);

        $record->forceFill([
            'product_id' => $product['id'] ?? null,
            'product_slug' => $item['product_slug'] ?? $product['slug'] ?? $record->product_slug,
            'item_key' => $item['key'] ?? $record->item_key,
            'quantity' => (int) ($item['quantity'] ?? $record->quantity),
            'unit_price' => (float) ($item['unit_price'] ?? 0),
            'customization_unit_price' => (float) ($item['customization_unit_price'] ?? 0),
            'line_subtotal' => (float) ($item['line_subtotal'] ?? 0),
            'customization_total' => (float) ($item['customization_total'] ?? 0),
            'line_total' => (float) ($item['line_total'] ?? 0),
            'customization' => $item['customization'] ?? [],
            'product_snapshot' => array_merge(
                Arr::only($product, ['id', 'slug', 'currency', 'independent_market_book', 'title', 'short_title', 'summary', 'sku', 'category', 'sport', 'image', 'alt', 'url', 'base_price', 'price', 'sale_campaign', 'sale_campaigns', 'sale_campaign_original_price', 'sale_badge_label']),
                ['original_unit_price' => (float) ($item['original_unit_price'] ?? $item['unit_price'] ?? 0),
                 'offer_label' => $item['offer_label'] ?? null]
            ),
        ]);

        $record->saveQuietly();

        return $record;
    }

    private function touchCart(ShoppingCart $cart): void
    {
        $cart->forceFill(['last_activity_at' => now()])->save();
    }

    private function couponCode(): ?string
    {
        if (! $this->databaseCartAvailable()) {
            return session($this->couponKey()) ?: null;
        }

        $cart = $this->currentCart($this->hasLegacySessionCart());

        if (! $cart instanceof ShoppingCart) {
            return null;
        }

        $this->importLegacySessionCart($cart);

        return $cart->coupon_code ?: null;
    }

    private function importLegacySessionCart(ShoppingCart $cart): void
    {
        if (! $this->hasLegacySessionCart()) {
            return;
        }

        foreach (session($this->itemsKey(), []) as $item) {
            $priced = $this->repriceItem((array) $item, allowMissingProductionRule: true);
            if ($priced === [] && Product::query()->published()->where('slug', $item['product_slug'] ?? '')->exists()) {
                $priced = $this->unavailableSessionItem((array) $item);
            }

            if ($priced !== []) {
                $this->persistCartItem($cart, $priced, true);
            }
        }

        $coupon = Str::upper(trim((string) session($this->couponKey(), '')));
        if ($coupon !== '') {
            $items = $cart->items()->get()->map(fn (ShoppingCartItem $item): array => $this->cartItemArray($item))->filter()->values();
            $merchandiseTotal = (float) $items->sum(fn (array $item) => ($item['line_subtotal'] ?? 0) + ($item['customization_total'] ?? 0));
            $quantity = (int) $items->sum('quantity');
            $validation = $this->coupons->validateForCart($coupon, $merchandiseTotal, $quantity, $this->currentUser());
            if ($validation['valid'] ?? false) {
                $cart->coupon_code = $coupon;
                $cart->coupon_id = $validation['coupon_id'] ?? null;
                $cart->last_activity_at = now();
                $cart->save();
            }
        }

        session()->forget([$this->itemsKey(), $this->couponKey()]);
    }

    private function hasLegacySessionCart(): bool
    {
        return count((array) session($this->itemsKey(), [])) > 0 || filled(session($this->couponKey()));
    }

    private function itemsKey(): string
    {
        return MarketContext::current() === 'USD' ? self::SESSION_ITEMS_KEY
            : 'nextplay_market_carts.'.MarketContext::current().'.items';
    }

    private function couponKey(): string
    {
        return MarketContext::current() === 'USD' ? self::SESSION_COUPON_KEY
            : 'nextplay_market_carts.'.MarketContext::current().'.coupon_code';
    }

    private function sessionId(): string
    {
        return (string) (session()->getId() ?: '');
    }

    private function sessionItems(): array
    {
        return collect(session($this->itemsKey(), []))
            ->map(function (array $item): array {
                $priced = $this->repriceItem($item, allowMissingProductionRule: true);
                return $priced !== [] ? $priced : $this->unavailableSessionItem($item);
            })
            ->filter()
            ->values()
            ->all();
    }

    private function unavailableSessionItem(array $item): array
    {
        $product = (array) ($item['product'] ?? []);
        // A pre-market session may contain only a SKU and configuration. Preserve its
        // identity, quantity, and any cached prices, but expressly block checkout.
        $product['currency'] = MarketContext::current();
        $product['title'] ??= (string) ($item['product_slug'] ?? 'Unavailable item');
        return array_replace($item, [
            'product' => $product,
            'configuration_error' => 'This item is no longer available in this shopping region. Remove it before checkout.',
            'unavailable_in_market' => true,
        ]);
    }

    private function storeSessionItem(array $item, bool $merge): array
    {
        $items = $this->sessionItems();
        $existingIndex = collect($items)->search(fn (array $cartItem): bool => $cartItem['key'] === $item['key']);

        if ($existingIndex !== false && $merge) {
            $product = $this->products->findBySlug((string) $item['product_slug']);
            $combined = $product
                ? $this->sanitizeQuantity((int) $items[$existingIndex]['quantity'] + (int) $item['quantity'], $product)
                : (int) $items[$existingIndex]['quantity'] + (int) $item['quantity'];
            if ($this->hasIndividualPieces($item['customization'] ?? [])) {
                $item['key'] = Str::uuid()->toString();
                $items[] = $item;
            } else {
                $items[$existingIndex]['quantity'] = $combined;
                $items[$existingIndex]['customization'] = $this->combineSizeGrids($items[$existingIndex]['customization'] ?? [], $item['customization'] ?? []);
                $items[$existingIndex]['updated_at'] = now()->toIso8601String();
            }
        } else {
            $items[] = $item;
        }

        session()->put($this->itemsKey(), array_values($items));

        return $this->summary();
    }

    private function updateSessionItem(string $key, int $quantity): array
    {
        $items = collect($this->sessionItems())
            ->map(function (array $item) use ($key, $quantity): array {
                if (hash_equals($item['key'], $key)) {
                    $product = $this->products->findBySlug((string) $item['product_slug']);
                    $quantity = $product ? $this->sanitizeQuantity($quantity, $product) : max(1, $quantity);
                    $item['quantity'] = $quantity;
                    if ($product) {
                        $item['customization'] = $this->applyCartQuantityToCustomization((array) ($item['customization'] ?? []), $quantity);
                    }
                    $item['updated_at'] = now()->toIso8601String();
                }

                return $item;
            })
            ->values()
            ->all();

        session()->put($this->itemsKey(), $items);

        return $this->summary();
    }

    private function removeSessionItem(string $key): array
    {
        $items = collect($this->sessionItems())
            ->reject(fn (array $item): bool => hash_equals($item['key'], $key))
            ->values()
            ->all();

        session()->put($this->itemsKey(), $items);

        return $this->summary();
    }

    private function repriceItem(array $item, bool $allowMissingProductionRule = false): array
    {
        $product = $this->products->findBySlug((string) ($item['product_slug'] ?? ''));

        // A product with no usable price book in this market is shown view-only in the
        // catalogue, but it cannot be priced as a cart line: treat it as unavailable-in-market
        // so the stored snapshot is preserved and checkout is blocked (never repriced to zero).
        if ($product === null
            || strtoupper((string) ($product['currency'] ?? 'USD')) !== MarketContext::current()
            || ! empty($product['market_unpriced'])
            || ! empty($product['market_charge_incomplete'])) {
            return [];
        }

        $customization = $this->sanitizeCustomization(
            (array) ($item['customization'] ?? []),
            $product,
            (int) ($item['quantity'] ?? 1),
            $allowMissingProductionRule
        );
        $configuredQuantity = (int) collect($customization['configuration']['quantities'] ?? [])->sum();
        // Never silently raise a saved order if a merchant changes the minimum or stock.
        // Keep it editable on reads; cart summary/checkout already block configuration errors.
        $quantity = $configuredQuantity > 0 ? $configuredQuantity : (int) ($item['quantity'] ?? 1);
        $quantityIssue = $allowMissingProductionRule ? ProductOrderQuantity::issue($quantity, $product) : null;
        if (! $allowMissingProductionRule) {
            $this->sanitizeQuantity($quantity, $product);
        }
        $scopeBlocked = ! empty($product['main_price_scoped']) && (
            ! empty($customization['configuration']['size_price_unavailable'])
            || ! empty($customization['configuration']['size_price_missing_size'])
            || ! empty($customization['configuration']['size_price_mixed'])
        );
        $originalUnitPrice = $scopeBlocked ? 0.0 : $this->unitPriceForQuantity($product, $quantity, $customization);
        $regionalIssue = null;
        if (MarketContext::current() !== 'USD' || ! empty($product['independent_market_book'])) {
            $table = $this->selectedPriceTable($product, $customization) ?? ($product['price_table'] ?? []);
            // A blank/gap in an authored table is not a free line or a
            // license to charge the lowest displayed unit from a different band.
            if (! empty($table['rows']) && PriceTableUnitPrice::forQuantity($table, $quantity, exactBand: true) === null) {
                $originalUnitPrice = 0.0;
                $regionalIssue = 'No price is available in this region for that quantity. Update the quantity or remove the item.';
            }
            // View-only region book: the product is visible but not yet fully priced. Never let an
            // unconfigured (or out-of-band) regional line be added or checked out at a zero/partial price.
            if (! empty($product['market_price_incomplete']) && PriceTableUnitPrice::forQuantity($table, $quantity, exactBand: true) === null) {
                $originalUnitPrice = 0.0;
                $regionalIssue ??= 'This item is not fully priced in this shopping region yet. Choose another quantity or region, or remove it.';
            }
            // Never substitute a general rate for a specifically selected, independently priced fabric.
            foreach ($product['market_unpriced_fabric_choices'] ?? [] as $group => $unpriced) {
                $cfg = $customization['configuration'];
                if (array_intersect($unpriced, array_merge((array) ($cfg['selections'][$group] ?? []), (array) ($cfg['multi_selections'][$group] ?? [])))) {
                    $originalUnitPrice = 0.0;
                    $regionalIssue = 'No price is available for the selected fabric in this shopping region.';
                    break;
                }
            }
            if (! filled($customization['configuration']['shipping_method'] ?? null)) {
                $regionalIssue ??= 'No shipping method is configured for this shopping region. Contact the shop before checkout.';
            }
        }
        $unitPrice = $originalUnitPrice;
        $tiers = $this->selectedPriceTiers($product, $customization) ?: ($product['price_tiers'] ?? []);
        $selectedTier = collect($tiers)->first(fn (array $tier): bool =>
            $quantity >= (int) ($tier['min'] ?? 1)
            && (($tier['max'] ?? null) === null || $quantity <= (int) $tier['max'])
        );
        // The admin's per-tier/product compare_at field is the offer PRICE,
        // not a percentage or a conventional compare-at (original) price.
        $tierOffer = $selectedTier['compare_at'] ?? null;
        $nativeOffer = is_numeric($tierOffer) && (float) $tierOffer > 0 && (float) $tierOffer < $unitPrice
            ? $tierOffer
            : ($product['compare_at_price'] ?? null);
        if (is_numeric($nativeOffer) && (float) $nativeOffer > 0 && (float) $nativeOffer < $unitPrice) {
            $unitPrice = round((float) $nativeOffer, 2);
        }
        $campaignPricing = $this->saleCampaigns->pricingForProduct($product, $originalUnitPrice);
        if (is_array($campaignPricing) && (float) ($campaignPricing['sale_price'] ?? $originalUnitPrice) < $unitPrice) {
            $unitPrice = max(0, (float) $campaignPricing['sale_price']);
        }
        $offerApplied = $unitPrice < $originalUnitPrice;
        $shippingCharge = $scopeBlocked ? ['total' => 0.0, 'price_status' => 'contact_us'] : $this->productShippingCharge($product, $customization, $quantity);
        $shippingPricingTable = $scopeBlocked ? [] : $this->shippingPriceTable($product, $customization);
        $shippingPricingMethod = collect($product['shipping_methods'] ?? [])
            ->firstWhere('id', $customization['configuration']['shipping_method'] ?? null);
        $customization = $this->withFulfillmentPricing($customization, $shippingCharge, $quantity);
        $customizationPricing = $this->customizationPricing($product, $customization, $quantity);
        $customizationUnitPrice = (float) $customizationPricing['unit'];
        $customizationTotal = (float) $customizationPricing['total'];
        $productShippingTotal = round((float) ($shippingCharge['total'] ?? 0), 2);
        $shippingUnitPrice = $quantity > 0 ? round($productShippingTotal / $quantity, 4) : 0.0;
        $missingProductionRule = (bool) ($product['production_methods_enabled'] ?? false)
            && blank($customization['configuration']['production_speed'] ?? null);

        return array_merge($item, [
            'key' => $item['key'] ?? $this->makeItemKey($product['slug'], $customization),
            'product' => Arr::only($product, ['id', 'slug', 'currency', 'independent_market_book', 'title', 'short_title', 'summary', 'sku', 'category', 'sport', 'image', 'alt', 'url', 'base_price', 'price', 'sale_campaign', 'sale_campaigns', 'sale_badge_label']),
            'quantity' => $quantity,
            'quantity_min' => ProductOrderQuantity::minimum($product),
            'quantity_max' => ProductOrderQuantity::maximum($product),
            'configuration_error' => $quantityIssue ?? $regionalIssue ?? (! empty($customization['configuration']['size_price_unavailable'])
                ? 'No price table is available for this size or category. Edit this item to continue.'
                : (! empty($customization['configuration']['size_price_mixed'])
                ? 'Sizes with different price tables must be added as separate cart items. Edit this item to continue.'
                : (! empty($customization['configuration']['size_price_missing_size'])
                    ? 'Select your sizes and quantities to use the applicable price. Edit this item to continue.'
                    : ($missingProductionRule
                        ? 'No production rule is available for this quantity. Please update your product options or contact us.'
                        : (($shippingCharge['price_status'] ?? 'priced') === 'contact_us'
                            ? 'The selected shipping option has no price for this order quantity. Please update the product or contact us.'
                            : null))))),
            'customization' => $customization,
            'unit_price' => $unitPrice,
            'original_unit_price' => $originalUnitPrice,
            'offer_savings' => $offerApplied ? round(($originalUnitPrice - $unitPrice) * $quantity, 2) : 0.0,
            'offer_label' => $offerApplied ? 'Sale' : null,
            'customization_unit_price' => $customizationUnitPrice,
            'shipping_unit_price' => $shippingUnitPrice,
            'line_subtotal' => round($unitPrice * $quantity, 2),
            'customization_total' => $customizationTotal,
            'line_total' => round(($unitPrice * $quantity) + $customizationTotal + $productShippingTotal, 2),
            'product_shipping_total' => $productShippingTotal,
            'uses_product_shipping' => ! empty($product['shipping_methods']),
            'shipping_pricing' => [
                'method' => $shippingPricingMethod,
                'table' => $shippingPricingTable,
            ],
        ]);
    }

    private function sanitizeCustomization(array $payload, array $product, int $fallbackQuantity = 1, bool $allowMissingProductionRule = false): array
    {
        $designOption = Str::limit(trim((string) ($payload['design_option'] ?? 'Configured product')), 80, '');
        $deliveryPreference = Str::limit(trim((string) ($payload['delivery_preference'] ?? 'Standard production')), 80, '');
        $sizeSummary = Str::limit(trim((string) ($payload['size_summary'] ?? 'Sizes selected in configuration')), 600, '');
        $artworkStatus = Str::limit(trim((string) ($payload['artwork_status'] ?? 'Artwork can be sent now or later')), 120, '');
        $notes = Str::limit(trim((string) ($payload['notes'] ?? '')), 1000, '');
        $rawConfiguration = $payload['configuration_json'] ?? ($payload['configuration'] ?? []);
        $rawConfiguration = $this->recoverLegacyConfiguration(
            $rawConfiguration,
            $payload,
            $product,
            $fallbackQuantity
        );
        $configuration = $this->normalizeConfiguration(
            $rawConfiguration,
            $product,
            $fallbackQuantity,
            $allowMissingProductionRule
        );
        $selectedSpeed = collect($product['production_speeds'] ?? [])->firstWhere('id', $configuration['production_speed'] ?? null);
        $selectedShipping = collect($product['shipping_methods'] ?? [])->firstWhere('id', $configuration['shipping_method'] ?? null);
        $secureDeliveryLabels = collect([$selectedSpeed['label'] ?? null, $selectedShipping['label'] ?? null])->filter()->implode(' / ');
        $fulfillment = [
            'production' => $selectedSpeed ? [
                'code' => (string) ($selectedSpeed['id'] ?? ''),
                'label' => (string) ($selectedSpeed['label'] ?? 'Standard production'),
                'description' => (string) ($selectedSpeed['description'] ?? ''),
                'price_delta' => round((float) ($selectedSpeed['price_delta'] ?? 0), 2),
                'minimum_days' => max(0, (int) ($selectedSpeed['minimum_days'] ?? 0)),
                'maximum_days' => max(
                    max(0, (int) ($selectedSpeed['minimum_days'] ?? 0)),
                    (int) ($selectedSpeed['maximum_days'] ?? $selectedSpeed['minimum_days'] ?? 0)
                ),
            ] : null,
            'shipping' => $selectedShipping ? [
                'code' => (string) ($selectedShipping['id'] ?? ''),
                'label' => (string) ($selectedShipping['label'] ?? 'Standard shipping'),
                'description' => (string) ($selectedShipping['description'] ?? ''),
                'charge_type' => (string) ($selectedShipping['charge_type'] ?? 'per_unit'),
                'minimum_days' => max(0, (int) ($selectedShipping['minimum_days'] ?? 0)),
                'maximum_days' => max(
                    max(0, (int) ($selectedShipping['minimum_days'] ?? 0)),
                    (int) ($selectedShipping['maximum_days'] ?? $selectedShipping['minimum_days'] ?? 0)
                ),
                'quote_based' => (bool) ($selectedShipping['is_quote_based'] ?? false),
                'starts_after_artwork_approval' => (bool) ($selectedShipping['starts_after_artwork_approval'] ?? true),
            ] : null,
        ];

        $artworkFiles = collect((array) ($payload['artwork_files'] ?? []))
            ->filter(fn ($file) => is_array($file) && filled($file['path'] ?? null))
            ->map(fn ($file) => [
                'path' => Str::limit((string) $file['path'], 500, ''),
                'original_name' => Str::limit((string) ($file['original_name'] ?? 'Artwork file'), 255, ''),
                'size' => max(0, (int) ($file['size'] ?? 0)),
                'mime_type' => Str::limit((string) ($file['mime_type'] ?? 'application/octet-stream'), 120, ''),
                'purpose' => ($file['purpose'] ?? 'artwork') === 'reference' ? 'reference' : 'artwork',
                ...(!empty($file['gallery_design_id']) ? ['gallery_design_id'=>(int) $file['gallery_design_id']] : []),
                ...(!empty($file['artwork_field_key']) ? ['artwork_field_key' => (string) $file['artwork_field_key'], 'artwork_template_id' => (int) $file['artwork_template_id'], 'artwork_field_label' => (string) ($file['artwork_field_label'] ?? $file['artwork_field_key'])] : []),
            ])
            // Keep all fifteen help references. An overflow sentinel lets the
            // independent service validation reject, not silently trim, a 16th.
            ->take(data_get($configuration, 'artwork_help.mode') === 'help'
                ? ArtworkFieldSettings::MAX_REFERENCE_FILES + 1 : ArtworkFieldSettings::MAX_FILES)
            ->values();

        if ($artworkFiles->isEmpty() && filled($payload['artwork_path'] ?? null)) {
            $artworkFiles->push([
                'path' => Str::limit((string) $payload['artwork_path'], 500, ''),
                'original_name' => Str::limit((string) ($payload['artwork_original_name'] ?? 'Artwork file'), 255, ''),
                'size' => 0,
                'mime_type' => 'application/octet-stream',
            ]);
        }

        // On cart refresh, retain the saved field snapshot rather than reinterpret old values against a changed template.
        if (!isset($payload['configuration_json']) && isset($rawConfiguration['shared_artwork'])) {
            $configuration['shared_artwork'] = $rawConfiguration['shared_artwork'];
        } elseif (isset($payload['configuration_json'], $product['artwork_template']) && data_get($configuration, 'artwork_help.mode') !== 'help') {
            $configuration['shared_artwork'] = \App\Support\ArtworkFieldSettings::snapshot($product['artwork_template'], (array) ($rawConfiguration['shared_artwork_values'] ?? []), $artworkFiles->all());
        }
        $personalizationFiles = collect((array) ($payload['personalization_files'] ?? []))
            ->filter(fn ($file) => is_array($file) && str_starts_with((string) ($file['path'] ?? ''), 'customer-personalization/'))
            ->take(20)->values()->all();
        $firstArtwork = $artworkFiles->first();
        $sizeBreakdown = $this->sizeBreakdown($configuration, $product);
        $rosterFields = $this->rosterFieldSnapshot($product);
        $normalizedSizeSummary = $this->resolvedSizeSummary($sizeSummary, $sizeBreakdown);
        if (filled($configuration['size_price_label'] ?? null)) {
            if ($sizeBreakdown === []) {
                $normalizedSizeSummary = $configuration['size_price_label'].' × '.max(1, $fallbackQuantity);
            } else {
                $normalizedSizeSummary = $this->resolvedSizeSummary('', $sizeBreakdown);
                $normalizedSizeSummary .= '; Pricing: '.$configuration['size_price_label'];
            }
        }

        return [
            'design_option' => $designOption === '' ? 'Configured product' : $designOption,
            'delivery_preference' => $secureDeliveryLabels ?: ($deliveryPreference === '' ? 'Standard production' : $deliveryPreference),
            'size_summary' => $normalizedSizeSummary,
            'size_breakdown' => $sizeBreakdown,
            'roster_fields' => $rosterFields,
            'artwork_status' => data_get($configuration, 'artwork_help.mode') === 'help'
                ? 'Design assistance requested'
                : ($artworkFiles->isNotEmpty()
                    ? $artworkFiles->count().' artwork file'.($artworkFiles->count() === 1 ? '' : 's').' uploaded'
                    : ($artworkStatus === '' ? 'No artwork uploaded' : $artworkStatus)),
            'notes' => $notes,
            'configuration' => $configuration,
            'sample' => [
                'requested' => (bool) ($configuration['sample_requested'] ?? false),
                'charge' => (bool) ($configuration['sample_requested'] ?? false)
                    ? max(0, round((float) data_get($product, 'sample.charge', 0), 2))
                    : 0.0,
            ],
            'fulfillment' => $fulfillment,
            'artwork_files' => $artworkFiles->all(),
            'personalization_files' => $personalizationFiles,
            // Legacy first-file fields remain for existing order/cart views.
            'artwork_path' => $firstArtwork['path'] ?? null,
            'artwork_original_name' => $firstArtwork['original_name'] ?? null,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function sizeBreakdown(array $configuration, array $product): array
    {
        $quantities = (array) ($configuration['quantities'] ?? []);

        return collect((array) ($product['size_groups'] ?? []))
            ->flatMap(function (array $group) use ($quantities): array {
                $groupId = (string) ($group['id'] ?? '');
                $groupLabel = (string) ($group['label'] ?? 'Sizes');

                return collect((array) ($group['sizes'] ?? []))
                    ->map(function (array $size) use ($quantities, $groupId, $groupLabel): ?array {
                        $sizeCode = (string) ($size['code'] ?? '');
                        $quantity = max(0, (int) ($quantities[$groupId.':'.$sizeCode] ?? 0));

                        if ($quantity < 1) {
                            return null;
                        }

                        return [
                            'group_id' => $groupId,
                            'group_label' => $groupLabel,
                            'size_code' => $sizeCode,
                            'size_label' => (string) ($size['label'] ?? $sizeCode),
                            'quantity' => $quantity,
                        ];
                    })
                    ->filter()
                    ->values()
                    ->all();
            })
            ->values()
            ->all();
    }

    /** @return array<int, array{key:string,label:string,type:string}> */
    private function rosterFieldSnapshot(array $product): array
    {
        $rosterSettings = ProductRoster::settings($product);

        return collect((array) ($rosterSettings['fields'] ?? []))
            ->filter(fn ($field): bool => is_array($field) && (bool) ($field['enabled'] ?? true) && filled($field['key'] ?? null))
            ->map(fn (array $field): array => [
                'key' => (string) $field['key'],
                'label' => (string) ($field['label'] ?? Str::headline((string) $field['key'])),
                'type' => (string) ($field['type'] ?? 'text'),
            ])
            ->unique('key')
            ->values()
            ->all();
    }

    /** @param array<int, array<string, mixed>> $sizeBreakdown */
    private function resolvedSizeSummary(string $submittedSummary, array $sizeBreakdown): string
    {
        $submittedSummary = trim($submittedSummary);
        $genericSummary = $submittedSummary === ''
            || strcasecmp($submittedSummary, 'Sizes selected in configuration') === 0;

        if (! $genericSummary) {
            return $submittedSummary;
        }

        $generated = collect($sizeBreakdown)
            ->groupBy(fn (array $line): string => (string) ($line['group_label'] ?? 'Sizes'))
            ->map(function ($lines, string $groupLabel): string {
                $sizes = $lines->map(fn (array $line): string => sprintf(
                    '%s × %d',
                    (string) ($line['size_label'] ?? $line['size_code'] ?? 'Size'),
                    (int) ($line['quantity'] ?? 0),
                ))->filter()->implode(', ');

                return $sizes === '' ? '' : $groupLabel.': '.$sizes;
            })
            ->filter()
            ->implode('; ');

        return $generated !== '' ? $generated : 'Sizes selected in configuration';
    }

    /**
     * Older cached storefront bundles submitted the human-readable summaries but
     * left configuration_json empty. Reconstruct the editable values from those
     * summaries so existing cart lines can still be edited after deployment.
     */
    private function recoverLegacyConfiguration(
        array|string $raw,
        array $payload,
        array $product,
        int $fallbackQuantity = 1
    ): array {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }

        $raw = is_array($raw) ? $raw : [];

        if (empty($raw['quantities']) && ! empty($product['size_groups'])) {
            $quantities = $this->legacyQuantitiesFromSummary(
                (string) ($payload['size_summary'] ?? ''),
                (array) ($product['size_groups'] ?? [])
            );

            if ($quantities !== []) {
                $raw['quantities'] = $quantities;
            }
        }

        $selectionSummary = trim((string) ($payload['design_option'] ?? ''));
        if ($selectionSummary === '' || strcasecmp($selectionSummary, 'Configured product') === 0) {
            $selectionSummary = trim((string) ($payload['notes'] ?? ''));
        }

        if ($selectionSummary !== '') {
            $raw = $this->mergeLegacyOptionSummary(
                $raw,
                $selectionSummary,
                (array) ($product['option_groups'] ?? [])
            );
        }

        $deliverySummary = trim((string) ($payload['delivery_preference'] ?? ''));
        if ($deliverySummary !== '') {
            if (blank($raw['production_speed'] ?? null)) {
                $speed = collect($product['production_speeds'] ?? [])->first(function (array $candidate) use ($deliverySummary): bool {
                    return $this->summaryContainsLabel($deliverySummary, (string) ($candidate['label'] ?? ''));
                });

                if (filled($speed['id'] ?? null)) {
                    $raw['production_speed'] = (string) $speed['id'];
                }
            }

            if (blank($raw['shipping_method'] ?? null)) {
                $shipping = collect($product['shipping_methods'] ?? [])->first(function (array $candidate) use ($deliverySummary): bool {
                    return $this->summaryContainsLabel($deliverySummary, (string) ($candidate['label'] ?? ''));
                });

                if (filled($shipping['id'] ?? null)) {
                    $raw['shipping_method'] = (string) $shipping['id'];
                }
            }
        }

        if (empty($product['size_groups']) && ! isset($raw['order_quantity'])) {
            $raw['order_quantity'] = max(1, $fallbackQuantity);
        }

        return $raw;
    }

    private function legacyQuantitiesFromSummary(string $summary, array $sizeGroups): array
    {
        $summary = trim($summary);
        if ($summary === '' || strcasecmp($summary, 'Sizes selected in configuration') === 0) {
            return [];
        }

        $groups = collect($sizeGroups)->map(function (array $group): array {
            $sizes = collect($group['sizes'] ?? [])->map(function (array $size): array {
                return [
                    'code' => (string) ($size['code'] ?? ''),
                    'label' => (string) ($size['label'] ?? ($size['code'] ?? '')),
                ];
            })->filter(fn (array $size): bool => $size['code'] !== '')->values()->all();

            return [
                'id' => (string) ($group['id'] ?? ''),
                'label' => (string) ($group['label'] ?? ($group['id'] ?? '')),
                'sizes' => $sizes,
            ];
        })->filter(fn (array $group): bool => $group['id'] !== '')->values();

        if ($groups->isEmpty()) {
            return [];
        }

        $quantities = [];
        $segments = preg_split('/\s*;\s*/u', $summary, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($segments as $segment) {
            $groupLabel = '';
            $sizeText = trim($segment);

            if (str_contains($segment, ':')) {
                [$groupLabel, $sizeText] = array_pad(explode(':', $segment, 2), 2, '');
                $groupLabel = trim($groupLabel);
                $sizeText = trim($sizeText);
            }

            $group = $groups->first(function (array $candidate) use ($groupLabel): bool {
                if ($groupLabel === '') {
                    return false;
                }

                $needle = $this->normalizeSummaryToken($groupLabel);

                return $needle !== '' && in_array($needle, [
                    $this->normalizeSummaryToken($candidate['id']),
                    $this->normalizeSummaryToken($candidate['label']),
                ], true);
            });

            if (! $group && $groups->count() === 1) {
                $group = $groups->first();
            }

            if (! is_array($group)) {
                continue;
            }

            foreach ((array) ($group['sizes'] ?? []) as $size) {
                $aliases = array_values(array_unique(array_filter([
                    (string) ($size['label'] ?? ''),
                    (string) ($size['code'] ?? ''),
                ])));

                foreach ($aliases as $alias) {
                    $pattern = '/(?:^|[,\s])'.preg_quote($alias, '/').'\s*(?:×|x|\*)\s*(\d+)(?=$|[,\s])/iu';
                    if (! preg_match($pattern, $sizeText, $matches)) {
                        continue;
                    }

                    $quantity = max(0, min(9999, (int) ($matches[1] ?? 0)));
                    if ($quantity > 0) {
                        $quantities[$group['id'].':'.$size['code']] = $quantity;
                    }
                    break;
                }
            }
        }

        return $quantities;
    }

    private function mergeLegacyOptionSummary(array $raw, string $summary, array $optionGroups): array
    {
        $segments = preg_split('/\s*;\s*/u', $summary, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $groups = collect($optionGroups)->filter(
            fn (array $group): bool => (string) ($group['display_mode'] ?? 'customer') === 'customer'
        );

        foreach ($segments as $segment) {
            if (! str_contains($segment, ':')) {
                continue;
            }

            [$label, $valueText] = array_pad(explode(':', $segment, 2), 2, '');
            $label = $this->normalizeSummaryToken($label);
            $valueText = trim($valueText);

            if ($label === '' || $valueText === '') {
                continue;
            }

            $group = $groups->first(function (array $candidate) use ($label): bool {
                return in_array($label, [
                    $this->normalizeSummaryToken((string) ($candidate['id'] ?? '')),
                    $this->normalizeSummaryToken((string) ($candidate['label'] ?? '')),
                ], true);
            });

            if (! is_array($group) || blank($group['id'] ?? null)) {
                continue;
            }

            $groupId = (string) $group['id'];
            $type = (string) ($group['type'] ?? 'select');
            $values = collect($group['values'] ?? []);

            if ($type === 'checkbox' && empty(($raw['multi_selections'] ?? [])[$groupId])) {
                $requestedLabels = collect(preg_split('/\s*,\s*/u', $valueText, -1, PREG_SPLIT_NO_EMPTY) ?: [])
                    ->map(fn (string $value): string => $this->normalizeSummaryToken($value))
                    ->filter();

                $selected = $values->filter(function (array $value) use ($requestedLabels): bool {
                    $aliases = collect([(string) ($value['id'] ?? ''), (string) ($value['label'] ?? '')])
                        ->map(fn (string $alias): string => $this->normalizeSummaryToken($alias));

                    return $aliases->intersect($requestedLabels)->isNotEmpty();
                })->pluck('id')->map(fn ($id): string => (string) $id)->values()->all();

                if ($selected !== []) {
                    $raw['multi_selections'][$groupId] = $selected;
                }
                continue;
            }

            if (in_array($type, ['image', 'swatch', 'buttons', 'select'], true)
                && blank(($raw['selections'] ?? [])[$groupId])) {
                $requested = $this->normalizeSummaryToken($valueText);
                $selected = $values->first(function (array $value) use ($requested): bool {
                    return in_array($requested, [
                        $this->normalizeSummaryToken((string) ($value['id'] ?? '')),
                        $this->normalizeSummaryToken((string) ($value['label'] ?? '')),
                    ], true);
                });

                if (filled($selected['id'] ?? null)) {
                    $raw['selections'][$groupId] = (string) $selected['id'];
                }
                continue;
            }

            if (! in_array($type, ['image', 'swatch', 'buttons', 'select', 'checkbox', 'file'], true)
                && ! array_key_exists($groupId, (array) ($raw['inputs'] ?? []))) {
                $raw['inputs'][$groupId] = $valueText;
            }
        }

        return $raw;
    }

    private function summaryContainsLabel(string $summary, string $label): bool
    {
        $summary = $this->normalizeSummaryToken($summary);
        $label = $this->normalizeSummaryToken($label);

        return $label !== '' && str_contains(' '.$summary.' ', ' '.$label.' ');
    }

    private function normalizeSummaryToken(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower(
            preg_replace('/[^\pL\pN]+/u', ' ', $value) ?? $value
        )));
    }

    private function normalizeConfiguration(array|string $raw, array $product, int $fallbackQuantity = 1, bool $allowMissingProductionRule = false): array
    {
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }

        $groups = collect($product['option_groups'] ?? [])->keyBy('id');
        $selections = [];
        $multiSelections = [];
        $inputs = [];

        foreach ($groups as $groupId => $group) {
            $mode = (string) ($group['display_mode'] ?? 'customer');
            $type = (string) ($group['type'] ?? 'select');
            $values = collect($group['values'] ?? []);

            if ($mode === 'fixed') {
                if ($type === 'checkbox') {
                    $fixed = $values->where('default', true)->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
                    if ($fixed !== []) {
                        $multiSelections[(string) $groupId] = $fixed;
                    }
                } elseif (in_array($type, ['image', 'swatch', 'buttons', 'select'], true)) {
                    $fixedCode = (string) ($group['fixed_value_code'] ?? '');
                    $fixedValue = $values->firstWhere('id', $fixedCode) ?? $values->firstWhere('default', true) ?? $values->first();
                    if ($fixedValue) {
                        $selections[(string) $groupId] = (string) $fixedValue['id'];
                    }
                } elseif ($type !== 'file' && filled($group['fixed_text_value'] ?? null)) {
                    $inputs[(string) $groupId] = Str::limit(trim((string) $group['fixed_text_value']), $type === 'textarea' ? 2000 : 255, '');
                }
                continue;
            }

            if ($mode !== 'customer') {
                continue;
            }

            if (in_array($type, ['image', 'swatch', 'buttons', 'select'], true)) {
                $valueId = (string) (($raw['selections'] ?? [])[$groupId] ?? '');
                $allowed = $values->pluck('id')->map(fn ($id) => (string) $id)->all();
                if (in_array($valueId, $allowed, true)) {
                    $selections[(string) $groupId] = $valueId;
                }
                continue;
            }

            if ($type === 'checkbox') {
                $allowed = $values->pluck('id')->map(fn ($id) => (string) $id)->all();
                $maximum = (int) ($group['maximum_selections'] ?? count($allowed));
                $multiSelections[(string) $groupId] = collect((array) (($raw['multi_selections'] ?? [])[$groupId] ?? []))
                    ->map(fn ($id) => (string) $id)
                    ->filter(fn ($id) => in_array($id, $allowed, true))
                    ->unique()->take(max(1, $maximum))->values()->all();
                continue;
            }

            if ($type !== 'file') {
                $value = (($raw['inputs'] ?? [])[$groupId] ?? null);
                if ($value !== null) {
                    $inputs[(string) $groupId] = Str::limit(trim((string) $value), $type === 'textarea' ? 2000 : 255, '');
                }
            }
        }

        $sizeLookup = collect($product['size_groups'] ?? [])->mapWithKeys(function (array $group): array {
            return collect($group['sizes'] ?? [])->mapWithKeys(fn (array $size) => [
                $group['id'].':'.$size['code'] => [
                    'group' => $group['id'], 'group_label' => $group['label'],
                    'size' => $size['code'], 'size_label' => $size['label'],
                    'price_delta' => max(0, (float) ($size['price_delta'] ?? 0)),
                ],
            ])->all();
        });
        $quantities = [];
        foreach ((array) ($raw['quantities'] ?? []) as $key => $quantity) {
            if (! $sizeLookup->has((string) $key)) {
                continue;
            }
            $quantity = max(0, min(9999, (int) $quantity));
            if ($quantity > 0) {
                $quantities[(string) $key] = $quantity;
            }
        }

        $productionSpeeds = collect($product['production_speeds'] ?? []);
        $productionQuantity = max(
            (int) collect($quantities)->sum() ?: max(1, $fallbackQuantity),
            (int) ($product['minimum_quantity'] ?? 1)
        );
        $availableProductionSpeeds = $productionSpeeds->filter(function (array $speed) use ($productionQuantity): bool {
            $minimum = max(1, (int) ($speed['minimum_quantity'] ?? 1));
            $maximum = filled($speed['maximum_quantity'] ?? null)
                ? (int) $speed['maximum_quantity']
                : null;

            return $productionQuantity >= $minimum
                && ($maximum === null || $productionQuantity <= $maximum);
        })->values();
        // Production is backend-configured and customer-independent. Always select
        // the quantity-matched rule on the server instead of trusting a submitted
        // production_speed value from the storefront request.
        $productionSpeed = $availableProductionSpeeds->first();

        abort_if(
            ! $allowMissingProductionRule && (bool) ($product['production_methods_enabled'] ?? false) && $productionSpeed === null,
            422,
            'No production rule is configured for the selected quantity. Please contact us or choose another quantity.'
        );
        $shippingMethods = collect($product['shipping_methods'] ?? []);
        $shippingIds = $shippingMethods->pluck('id')->map(fn ($id) => (string) $id)->all();
        $defaultShipping = $shippingMethods->firstWhere('default', true)['id'] ?? ($shippingIds[0] ?? null);

        $sampleSettings = (array) ($product['sample'] ?? []);
        $sampleRequested = (bool) ($sampleSettings['available'] ?? false)
            && filter_var($raw['sample_requested'] ?? false, FILTER_VALIDATE_BOOL);

        $rosterSettings = ProductRoster::settings($product);
        $rosterAvailable = (bool) ($rosterSettings['enabled'] ?? false);
        $rosterEnabled = $rosterAvailable && (! (bool) ($rosterSettings['optional'] ?? true) || filter_var($raw['roster_enabled'] ?? false, FILTER_VALIDATE_BOOL));
        $roster = [];

        if ($rosterEnabled) {
            $desiredRows = [];
            foreach ($quantities as $sizeKey => $count) {
                $size = $sizeLookup->get($sizeKey);
                for ($index = 0; $index < $count; $index++) {
                    $desiredRows[] = [
                        'size_key' => $sizeKey,
                        'size_group' => $size['group'],
                        'size_group_label' => $size['group_label'],
                        'size_code' => $size['size'],
                        'size_label' => $size['size_label'],
                    ];
                }
            }

            // Products without size groups still get one roster row per ordered
            // item. This is what makes roster fields reusable for every product
            // profile instead of being coupled to jersey/size selection.
            if ($sizeLookup->isEmpty()) {
                for ($index = 0; $index < max(0, $fallbackQuantity); $index++) {
                    $desiredRows[] = [
                        'size_key' => 'item',
                        'size_group' => '',
                        'size_group_label' => '',
                        'size_code' => '',
                        'size_label' => '',
                    ];
                }
            }

            abort_if(count($desiredRows) > 250, 422, 'Per-item personalization is limited to 250 pieces per configured cart line.');

            $fields = collect($rosterSettings['fields'] ?? [])->filter(fn ($field) => (bool) ($field['enabled'] ?? true))->keyBy('key');
            $submittedRows = array_values((array) ($raw['roster'] ?? []));
            foreach ($desiredRows as $index => $row) {
                $submittedValues = (array) ($submittedRows[$index]['values'] ?? []);
                $values = [];
                foreach ($fields as $key => $field) {
                    $fieldType = (string) ($field['type'] ?? 'text');
                    $maximum = in_array($fieldType, ['image', 'file'], true) ? 200
                        : ($fieldType === 'color' ? 7 : max(1, (int) ($field['max_length'] ?? 60)));
                    $value = Str::limit(trim((string) ($submittedValues[$key] ?? '')), $maximum, '');
                    if (($field['type'] ?? 'text') === 'number') {
                        $value = preg_replace('/[^0-9A-Za-z\-]/', '', $value) ?? '';
                    } elseif (($field['type'] ?? '') === 'color') {
                        $value = preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtoupper($value) : '';
                        $allowedColors = collect($field['color_options'] ?? [])->map(fn ($color) => strtoupper((string) (is_array($color) ? ($color['hex'] ?? '') : $color)))->all();
                        if (! in_array($value, $allowedColors, true)) $value = '';
                    } elseif (in_array($field['type'] ?? '', ['file', 'image'], true)) {
                        $value = mb_substr(basename($value), 0, 200);
                    }
                    $values[(string) $key] = $value;
                }
                $roster[] = $row + ['values' => $values];
            }
        }

        $helpMode = ($raw['artwork_mode'] ?? ($raw['artwork_help']['mode'] ?? null)) === 'help';
        $chosen = [];
        foreach (['pantone' => 'artwork_help_color_id', 'style' => 'artwork_help_style_id'] as $type => $key) {
            $requestedId = (string) ($raw[$key] ?? data_get($raw, 'artwork_help.'.$type.'.id', ''));
            $match = collect(data_get($product, 'artwork_preferences.'.$type, []))
                ->first(fn (array $item): bool => (string) $item['id'] === $requestedId);
            $chosen[$type] = $helpMode && $match ? $match : null;
        }

        $requestedSizePrice = is_string($raw['size_price_key'] ?? null) ? $raw['size_price_key'] : '';
        $sizePricing = \App\Support\SizePriceTable::selection($product, $quantities, $requestedSizePrice);
        if ($sizePricing['mixed'] && ! $allowMissingProductionRule) {
            throw \Illuminate\Validation\ValidationException::withMessages(['quantity' => 'Sizes with different price tables must be added as separate cart items.']);
        }
        if ($sizePricing['missing_size'] && ! $allowMissingProductionRule) {
            throw \Illuminate\Validation\ValidationException::withMessages(['quantity' => 'Select your sizes and quantities to use the applicable price.']);
        }
        if (! empty($sizePricing['unavailable']) && ! $allowMissingProductionRule) {
            throw \Illuminate\Validation\ValidationException::withMessages(['quantity' => 'No price table is available for this size or category. Select an applicable option.']);
        }
        $sizePriceTable = collect($product['size_price_tables'] ?? [])->firstWhere('key', $sizePricing['key']);

        return [
            'selections' => $selections,
            'multi_selections' => $multiSelections,
            'inputs' => $inputs,
            'quantities' => $quantities,
            ...($sizePriceTable ? ['size_price_key' => $sizePricing['key'], 'size_price_label' => $sizePriceTable['label']] : []),
            ...(! empty($sizePricing['unavailable']) ? ['size_price_unavailable' => true] : []),
            ...($sizePricing['mixed'] ? ['size_price_mixed' => true] : []),
            ...($sizePricing['missing_size'] ? ['size_price_missing_size' => true] : []),
            'artwork_help' => [
                'mode' => $helpMode ? 'help' : (($raw['artwork_mode'] ?? data_get($raw, 'artwork_help.mode')) === 'existing' ? 'existing' : 'upload'),
                'notes' => $helpMode ? Str::limit(trim((string) ($raw['artwork_help_notes'] ?? data_get($raw, 'artwork_help.notes', ''))), 500, '') : '',
                'pantone' => $chosen['pantone'],
                'style' => $chosen['style'],
            ],
            'production_speed' => filled($productionSpeed['id'] ?? null) ? (string) $productionSpeed['id'] : null,
            'shipping_method' => in_array((string) ($raw['shipping_method'] ?? ''), $shippingIds, true) ? (string) $raw['shipping_method'] : $defaultShipping,
            'roster_enabled' => $rosterEnabled,
            'roster' => $roster,
            'sample_requested' => $sampleRequested,
        ];
    }

    private function validateRequiredConfiguration(array $product, array $customization): void
    {
        $configuration = $customization['configuration'] ?? [];

        // Standard option groups remain tied to the product's customizable
        // flag, while reusable modules such as roster/artwork validate their
        // own enablement independently below.
        if ($product['is_customizable'] ?? false) {
            foreach (($product['option_groups'] ?? []) as $group) {
                if (($group['display_mode'] ?? 'customer') !== 'customer' || ! ($group['required'] ?? false)) {
                    continue;
                }

                $groupId = (string) $group['id'];
                $valid = match ($group['type']) {
                    'checkbox' => count($configuration['multi_selections'][$groupId] ?? []) >= max(1, (int) ($group['minimum_selections'] ?? 1)),
                    'image', 'swatch', 'buttons', 'select' => filled($configuration['selections'][$groupId] ?? null),
                    'file' => count($customization['artwork_files'] ?? []) > 0,
                    default => filled($configuration['inputs'][$groupId] ?? null),
                };

                abort_unless($valid, 422, 'A required product customization is missing: '.$group['label']);
            }
        }

        $artworkSettings = $product['artwork_upload'] ?? ['enabled' => false];
        $artworkFiles = collect($customization['artwork_files'] ?? []);
        $helpRequested = data_get($configuration, 'artwork_help.mode') === 'help';
        if ($helpRequested) {
            abort_unless(filled(data_get($configuration, 'artwork_help.notes')), 422, 'Describe your design ideas to request artwork help.');
        }
        if (($artworkSettings['enabled'] ?? false) && ($artworkSettings['required'] ?? false) && ! $helpRequested) {
            abort_unless($artworkFiles->where('purpose', '!=', 'reference')->isNotEmpty(), 422, 'Upload at least one custom artwork file.');
        }
        $totalFileLimit = $helpRequested ? ArtworkFieldSettings::MAX_REFERENCE_FILES : ArtworkFieldSettings::MAX_FILES;
        $referenceLimit = $helpRequested ? ArtworkFieldSettings::MAX_REFERENCE_FILES : 0;
        if ($artworkFiles->count() > $totalFileLimit || $artworkFiles->where('purpose', 'reference')->count() > $referenceLimit || $artworkFiles->where('purpose', '!=', 'reference')->count() > max(1, min(ArtworkFieldSettings::MAX_FILES, (int) ($artworkSettings['max_files'] ?? 5)))) {
            abort(422, 'Too many custom artwork files were uploaded.');
        }

        if (!$helpRequested && !empty($product['artwork_template'])) {
            foreach ($product['artwork_template']['fields'] as $field) {
                if ($field['required'] ?? false) abort_unless(filled(\App\Support\ArtworkFieldSettings::savedValue($product['artwork_template'], $field, (array) ($configuration['shared_artwork'] ?? []))), 422, 'Complete '.$field['label'].'.');
            }
        }
        $rosterSettings = ProductRoster::settings($product);
        if ($rosterSettings['enabled'] ?? false) {
            if (! ($rosterSettings['optional'] ?? true)) {
                abort_unless((bool) ($configuration['roster_enabled'] ?? false), 422, 'Roster details are required for this product.');
            }

            if ($configuration['roster_enabled'] ?? false) {
                $requiredFields = collect($rosterSettings['fields'] ?? [])->filter(fn ($field) => ($field['enabled'] ?? true) && ($field['required'] ?? false));
                foreach (($configuration['roster'] ?? []) as $index => $row) {
                    foreach ($requiredFields as $field) {
                        abort_unless(filled($row['values'][$field['key']] ?? null), 422, 'Complete '.$field['label'].' for item '.($index + 1).'.');
                    }
                }
            }
        }
    }

    private function sanitizeQuantity(int $quantity, array $product): int
    {
        $issue = ProductOrderQuantity::issue($quantity, $product);
        if ($issue !== null) {
            abort(422, $issue);
        }

        return $quantity;
    }

    private function applyCartQuantityToCustomization(array $customization, int $quantity): array
    {
        $configuration = (array) ($customization['configuration'] ?? []);
        $quantities = collect((array) ($configuration['quantities'] ?? []))
            ->map(fn ($value): int => max(0, (int) $value))
            ->filter(fn (int $value): bool => $value > 0);

        if ($quantities->isEmpty()) {
            return $customization;
        }

        $total = max(1, (int) $quantities->sum());

        if ($quantities->count() === 1) {
            $configuration['quantities'] = [$quantities->keys()->first() => $quantity];
            $customization['configuration'] = $configuration;

            return $customization;
        }

        $distributed = [];
        $fractions = [];
        $assigned = 0;

        foreach ($quantities as $key => $value) {
            $raw = ($value / $total) * $quantity;
            $base = (int) floor($raw);
            $distributed[(string) $key] = $base;
            $fractions[(string) $key] = $raw - $base;
            $assigned += $base;
        }

        $remaining = max(0, $quantity - $assigned);
        arsort($fractions);

        foreach (array_keys($fractions) as $key) {
            if ($remaining <= 0) {
                break;
            }
            $distributed[$key] = ($distributed[$key] ?? 0) + 1;
            $remaining--;
        }

        $configuration['quantities'] = collect($distributed)
            ->filter(fn (int $value): bool => $value > 0)
            ->all();
        $customization['configuration'] = $configuration;

        return $customization;
    }

    private function makeItemKey(string $slug, array $customization): string
    {
        return sha1($slug.'|'.json_encode($customization, JSON_THROW_ON_ERROR));
    }

    private function unitPriceForQuantity(array $product, int $quantity, ?array $customization = null): float
    {
        $tiers = $this->selectedPriceTiers($product, $customization ?? []) ?: ($product['price_tiers'] ?? []);
        $tier = collect($tiers)->first(function (array $tier) use ($quantity): bool {
            return $quantity >= (int) ($tier['min'] ?? 1)
                && (($tier['max'] ?? null) === null || $quantity <= (int) $tier['max']);
        });

        // The highlighted unit-price cell is what the buyer sees for this
        // quantity/fabric. Saved tier amounts can be stale by a cent or more.
        // Campaign/native offers are applied once, after this original price.
        $table = $this->selectedPriceTable($product, $customization ?? [])
            ?? (array) ($product['price_table'] ?? []);
        $tablePrice = PriceTableUnitPrice::forQuantity($table, $quantity);

        return $tablePrice ?? round((float) ($tier['unit'] ?? $product['base_price'] ?? 0), 2);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function selectedPriceTiers(array $product, array $customization): array
    {
        $table = $this->selectedPriceTable($product, $customization);
        $tiers = data_get($table, 'price_tiers', []);

        return is_array($tiers) ? $tiers : [];
    }

    private function selectedPriceTable(array $product, array $customization): ?array
    {
        return \App\Support\SizePriceTable::table($product, (array) ($customization['configuration'] ?? []))
            ?? $this->selectedFabricPriceTable($product, $customization);
    }

    private function selectedFabricPriceTable(array $product, array $customization): ?array
    {
        $configuration = $customization['configuration'] ?? [];
        $groups = collect($product['option_groups'] ?? [])->keyBy('id');

        foreach ((array) ($configuration['selections'] ?? []) as $groupId => $valueId) {
            $value = collect($groups->get($groupId)['values'] ?? [])->firstWhere('id', $valueId);
            $table = data_get($value, 'fabric_price_table');
            if (is_array($table) && (! empty($table['rows']) || ! empty($table['price_tiers']))) {
                return $table;
            }
            $derived = DerivedFabricPriceTable::forValue((array) ($product['price_table'] ?? []), (array) $value);
            if ($derived !== null) {
                return $derived;
            }
        }

        foreach ((array) ($configuration['multi_selections'] ?? []) as $groupId => $valueIds) {
            $values = collect($groups->get($groupId)['values'] ?? [])->keyBy('id');
            foreach ((array) $valueIds as $valueId) {
                $table = data_get($values->get($valueId), 'fabric_price_table');
                if (is_array($table) && (! empty($table['rows']) || ! empty($table['price_tiers']))) {
                    return $table;
                }
                $derived = DerivedFabricPriceTable::forValue((array) ($product['price_table'] ?? []), (array) $values->get($valueId));
                if ($derived !== null) {
                    return $derived;
                }
            }
        }

        return null;
    }

    private function shippingPriceTable(array $product, array $customization): array
    {
        $fabricTable = $this->selectedPriceTable($product, $customization);
        if (is_array($fabricTable)) {
            return [
                'headers' => (array) ($fabricTable['headers'] ?? []),
                'rows' => (array) ($fabricTable['rows'] ?? []),
                'price_tiers' => (array) ($fabricTable['price_tiers'] ?? []),
            ];
        }

        $table = (array) ($product['price_table'] ?? []);

        return [
            'headers' => (array) ($table['headers'] ?? []),
            'rows' => (array) ($table['rows'] ?? []),
            'price_tiers' => (array) ($table['price_tiers'] ?? ($product['price_tiers'] ?? [])),
        ];
    }

    private function shippingPerUnitFromPriceTable(array $product, array $customization, array $shipping, int $quantity): ?float
    {
        $table = $this->shippingPriceTable($product, $customization);

        return PriceTableShipping::perUnitRate(
            (array) ($table['headers'] ?? []),
            (array) ($table['rows'] ?? []),
            (array) ($table['price_tiers'] ?? []),
            $quantity,
            (string) ($shipping['label'] ?? ''),
            (string) ($shipping['id'] ?? '')
        );
    }

    /** @return array{unit: float, total: float} */
    private function customizationPricing(array $product, array $customization, int $quantity): array
    {
        $configuration = $customization['configuration'] ?? [];
        $groups = collect($product['option_groups'] ?? [])->keyBy('id');
        $perUnit = 0.0;
        $fixedOrder = 0.0;

        $applyValue = function (?array $value) use (&$perUnit, &$fixedOrder): void {
            $amount = (float) ($value['price_delta'] ?? 0);
            $chargeType = (string) ($value['charge_type'] ?? 'per_unit');
            if ($chargeType === 'fixed_order') {
                $fixedOrder += $amount;
            } elseif ($chargeType !== 'included') {
                $perUnit += $amount;
            }
        };

        foreach ((array) ($configuration['selections'] ?? []) as $groupId => $valueId) {
            $applyValue(collect($groups->get($groupId)['values'] ?? [])->firstWhere('id', $valueId));
        }

        foreach ((array) ($configuration['multi_selections'] ?? []) as $groupId => $valueIds) {
            $values = collect($groups->get($groupId)['values'] ?? [])->keyBy('id');
            foreach ((array) $valueIds as $valueId) {
                $applyValue($values->get($valueId));
            }
        }

        if (($configuration['sample_requested'] ?? false) && data_get($product, 'sample.available', false)) {
            $fixedOrder += max(0, (float) data_get($product, 'sample.charge', 0));
        }

        $speed = collect($product['production_speeds'] ?? [])
            ->filter(function (array $speed) use ($quantity): bool {
                $minimum = max(1, (int) ($speed['minimum_quantity'] ?? 1));
                $maximum = filled($speed['maximum_quantity'] ?? null) ? (int) $speed['maximum_quantity'] : null;

                return $quantity >= $minimum && ($maximum === null || $quantity <= $maximum);
            })
            ->firstWhere('id', $configuration['production_speed'] ?? null);
        $perUnit += (float) ($speed['price_delta'] ?? 0);

        $sizePrices = collect($product['size_groups'] ?? [])->flatMap(function (array $group): array {
            return collect($group['sizes'] ?? [])->mapWithKeys(fn (array $size) => [
                $group['id'].':'.$size['code'] => max(0, (float) ($size['price_delta'] ?? 0)),
            ])->all();
        });
        $sizeChargeTotal = collect((array) ($configuration['quantities'] ?? []))->sum(
            fn ($count, $key): float => max(0, (int) $count) * (float) ($sizePrices->get((string) $key, 0))
        );
        $total = ($perUnit * max(0, $quantity)) + $fixedOrder + $sizeChargeTotal;

        return [
            'unit' => $quantity > 0 ? round($total / $quantity, 4) : round($perUnit, 4),
            'total' => round($total, 2),
        ];
    }

    /**
     * Calculate the product-level shipping selected in the configurator.
     *
     * The amount is returned separately from customization so the storefront,
     * checkout, order records, and invoices can label it as shipping.
     */
    private function productShippingCharge(array $product, array $customization, int $quantity): array
    {
        $configuration = (array) ($customization['configuration'] ?? []);
        $shipping = collect($product['shipping_methods'] ?? [])->firstWhere('id', $configuration['shipping_method'] ?? null);

        if (! is_array($shipping)) {
            return [
                'per_unit' => 0.0,
                'fixed_order' => 0.0,
                'total' => 0.0,
                'price_status' => 'not_applicable',
            ];
        }

        $perUnit = 0.0;
        $fixedOrder = 0.0;
        $priceStatus = 'priced';
        $tableRate = $this->shippingPerUnitFromPriceTable($product, $customization, $shipping, $quantity);

        if ($tableRate !== null) {
            $extraChargePerPiece = max(0, (float) ($shipping['extra_charge_per_piece'] ?? $shipping['price_delta'] ?? 0));
            // The selected table cell is a per-piece rate; the configured
            // extra is also per-piece and must be added exactly once.
            $perUnit = max(0, $tableRate) + $extraChargePerPiece;
        } elseif (($shipping['price_source'] ?? null) === 'price_table' || ($shipping['requires_price_table'] ?? false) || ($shipping['charge_type'] ?? null) === 'price_table') {
            $priceStatus = 'contact_us';
        } elseif (($shipping['charge_type'] ?? 'per_unit') === 'master_method') {
            $base = max(0, (float) ($shipping['base_price'] ?? $shipping['price_delta'] ?? 0));
            $perItem = max(0, (float) ($shipping['per_item_price'] ?? 0));
            $fixedOrder = max(0, $base - $perItem);
            $perUnit = $perItem;
        } else {
            $amount = max(0, (float) ($shipping['price_delta'] ?? 0));
            if (($shipping['charge_type'] ?? 'per_unit') === 'fixed_order') {
                $fixedOrder = $amount;
            } elseif (! in_array(($shipping['charge_type'] ?? 'per_unit'), ['included', 'price_table'], true)) {
                $perUnit = $amount;
            }
        }

        return [
            'per_unit' => round($perUnit, 4),
            'fixed_order' => round($fixedOrder, 2),
            'total' => round(($perUnit * max(1, $quantity)) + $fixedOrder, 2),
            'price_status' => $priceStatus,
        ];
    }

    private function withFulfillmentPricing(array $customization, array $shippingCharge, int $quantity): array
    {
        $fulfillment = (array) ($customization['fulfillment'] ?? []);
        $production = is_array($fulfillment['production'] ?? null) ? $fulfillment['production'] : null;
        $shipping = is_array($fulfillment['shipping'] ?? null) ? $fulfillment['shipping'] : null;

        if ($production !== null) {
            $production['amount'] = round(max(0, (float) ($production['price_delta'] ?? 0)) * max(1, $quantity), 2);
            $production['display_amount'] = $production['amount'] > 0
                ? \App\Support\MarketContext::format((float) $production['amount'])
                : 'Included';
        }

        if ($shipping !== null) {
            $shipping['amount'] = round((float) ($shippingCharge['total'] ?? 0), 2);
            $shipping['display_amount'] = ($shippingCharge['price_status'] ?? 'priced') === 'contact_us'
                ? 'Contact us for price'
                : \App\Support\MarketContext::format((float) $shipping['amount']);
            $shipping['price_status'] = (string) ($shippingCharge['price_status'] ?? 'priced');
        }

        $productionMinimum = max(0, (int) ($production['minimum_days'] ?? 0));
        $productionMaximum = max($productionMinimum, (int) ($production['maximum_days'] ?? $productionMinimum));
        $shippingMinimum = max(0, (int) ($shipping['minimum_days'] ?? 0));
        $shippingMaximum = max($shippingMinimum, (int) ($shipping['maximum_days'] ?? $shippingMinimum));

        $customization['fulfillment'] = [
            'production' => $production,
            'shipping' => $shipping,
            'estimated_minimum_days' => $productionMinimum + $shippingMinimum,
            'estimated_maximum_days' => $productionMaximum + $shippingMaximum,
        ];

        return $customization;
    }

    private function calculateDiscount(float $merchandiseTotal, ?string $couponCode): float
    {
        $validation = $this->coupons->validateForCart($couponCode, $merchandiseTotal, 1, $this->currentUser());

        return ($validation['valid'] ?? false) ? (float) $validation['discount'] : 0.00;
    }

    private function calculateShipping(float $merchandiseTotal, int $quantity): float
    {
        if ($quantity === 0) {
            return 0.00;
        }

        if ($merchandiseTotal >= 450) {
            return 0.00;
        }

        return round(12 + max(0, $quantity - 1) * 2.25, 2);
    }

    private function calculateTax(float $taxableAmount): float
    {
        return round(max(0, $taxableAmount) * 0.00, 2);
    }

    private function currentUser(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    private function previewItems(): array
    {
        $preview = [
            [
                'product_slug' => 'custom-cool-shapes-adult-youth-unisex-football-jersey',
                'quantity' => 18,
                'customization' => [
                    'design_option' => 'Modern Graphic',
                    'delivery_preference' => 'Standard production',
                    'size_summary' => 'Men: M × 5, L × 7, XL × 4; Youth: YL × 2',
                    'artwork_status' => 'Logo file ready; roster will be uploaded during proof review',
                    'notes' => 'Navy/red/white color direction. Add player names and numbers on back.',
                ],
            ],
            [
                'product_slug' => 'custom-embroidered-cap',
                'quantity' => 24,
                'customization' => [
                    'design_option' => 'Default Team Style',
                    'delivery_preference' => 'Standard production',
                    'size_summary' => 'One size adjustable × 24',
                    'artwork_status' => 'Front logo embroidery file needed',
                    'notes' => 'Use same logo as jersey order. Match navy cap with red stitching accent.',
                ],
            ],
        ];

        return collect($preview)
            ->map(function (array $item): array {
                $product = $this->products->findBySlug($item['product_slug']);
                if ($product === null) {
                    return [];
                }

                $customization = $this->sanitizeCustomization(
                    $item['customization'],
                    $product,
                    (int) $item['quantity']
                );

                return $this->repriceItem([
                    'key' => $this->makeItemKey($item['product_slug'], $customization),
                    'product_slug' => $item['product_slug'],
                    'quantity' => $item['quantity'],
                    'customization' => $customization,
                    'created_at' => now()->toIso8601String(),
                    'updated_at' => now()->toIso8601String(),
                ]);
            })
            ->filter()
            ->values()
            ->all();
    }

    private function trustPoints(): array
    {
        return [
            ['title' => 'Free design preview', 'description' => 'Review the layout before production begins.'],
            ['title' => 'Unlimited proof revisions', 'description' => 'Adjust colors, spelling, placement, and roster details.'],
            ['title' => 'Secure checkout', 'description' => 'Final totals are recalculated on the Laravel backend.'],
            ['title' => 'Bulk order support', 'description' => 'Team quantities and quote requests stay organized.'],
        ];
    }
}
