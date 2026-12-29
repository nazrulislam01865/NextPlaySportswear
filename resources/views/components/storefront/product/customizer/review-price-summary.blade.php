@props(['product', 'isEditing' => false])

{{-- Merchandise base uses the active offered tier; charge rows extend the
     actual chosen values and are NOT added again to the builder's order total. --}}
<aside id="np-product-review-price" class="np-review-price" tabindex="-1" :inert="sizeChartOpen" aria-labelledby="np-review-price-heading">
    <header class="np-review-price__head">
        <h3 id="np-review-price-heading">Price Summary</h3>
    </header>
    <div class="np-review-price__body">
        <div class="np-review-price__line">
            <span>Unit price</span>
            {{-- The server cart uses the offered merchandise tier for its unit price,
                 not the all-in unitPrice() that allocates shipping and fixed fees. --}}
            <strong data-review-amount="unit" x-text="reviewProductRateAvailable() ? money(tierPrice()) : '—'"></strong>
        </div>
        <div class="np-review-price__line">
            <span>Product subtotal
                <small data-review-product-factors x-show="totalQuantity() > 0 && reviewProductRateAvailable()" x-cloak
                    x-text="totalQuantity() + (totalQuantity() === 1 ? ' pc × ' : ' pcs × ') + money(tierPrice())"></small>
                <small x-cloak x-show="reviewProductChargeLines().length">Before selected extras</small>
                <small x-cloak x-show="totalQuantity() > 0 && reviewProductRateAvailable() && tierPrice(true) > tierPrice()"
                    x-text="'Includes ' + money(Math.max(0, tierPrice(true) - tierPrice()) * totalQuantity()) + ' discount'"></small>
            </span>
            <strong data-review-amount="product" x-text="totalQuantity() > 0 && !reviewProductRateAvailable() ? '—' : money(tierPrice() * totalQuantity())"></strong>
        </div>
        <template x-for="charge in reviewProductChargeLines()" :key="charge.key">
            <div class="np-review-price__line" data-review-charge>
                <span><span x-text="charge.label"></span>
                    <small x-text="charge.fixed ? 'One-time charge' : charge.quantity + (charge.quantity === 1 ? ' pc × ' : ' pcs × ') + money(charge.unitAmount)"></small>
                </span>
                <strong x-text="money(charge.amount)"></strong>
            </div>
        </template>
        <div class="np-review-price__line">
            <span>Shipping
                <small data-review-shipping-factors x-show="reviewShippingUsesUnitRate()" x-cloak
                    x-text="totalQuantity() + (totalQuantity() === 1 ? ' pc × ' : ' pcs × ') + money(reviewShippingUnitRate())"></small>
                <small>Estimated</small>
            </span>
            <strong data-review-amount="shipping" x-text="totalQuantity() > 0 && (reviewShippingRateKnown() || shippingEstimatedAmount() > 0) ? money(shippingEstimatedAmount()) : 'At checkout'"></strong>
        </div>
        <div class="np-review-price__line" x-cloak x-show="productionExtraChargeAmount() > 0">
            <span>Production extra charge</span><strong data-review-amount="production-extra" x-text="money(productionExtraChargeAmount())"></strong>
        </div>
        <div class="np-review-price__line" x-cloak x-show="totalQuantity() > 0 && Math.min(shippingCombinedAmount(), shippingExtraChargeAmount()) > 0">
            <span>Shipping extra charge</span><strong data-review-amount="shipping-extra" x-text="money(Math.min(shippingCombinedAmount(), shippingExtraChargeAmount()))"></strong>
        </div>
        <div class="np-review-price__line" x-cloak x-show="remoteAreaSurchargeAmount() > 0">
            <span>Remote area surcharge</span><strong x-text="money(remoteAreaSurchargeAmount())"></strong>
        </div>
        {{-- Normally impossible in the admin editor (charges are nonnegative).
             For a legacy imported credit larger than the order, expose the
             unused amount rather than showing rows that sum to a negative total. --}}
        <div class="np-review-price__line" x-data="{ unusedCredit() {
                if (!this.totalQuantity()) return 0;
                const merchandise = this.tierPrice() * this.totalQuantity() + this.reviewProductChargeLines().reduce((sum, line) => sum + line.amount, 0);
                return Math.max(0, -(merchandise + this.productionExtraChargeAmount() + this.shippingCombinedAmount()));
            } }" x-show="unusedCredit() >= 0.005" x-cloak>
            <span>Unused credit<small>Credit cannot exceed the order amount.</small></span>
            <strong x-text="money(unusedCredit())"></strong>
        </div>
        <hr class="np-review-price__divider">
        <div class="np-review-price__total">
            <span>Estimated Total<small>{{ $product['currency'] ?? 'USD' }}</small></span>
            <strong data-review-amount="total" x-text="money(estimatedOrderTotal())"></strong>
        </div>
        <x-storefront.product.customizer.order-actions :product="$product" :is-editing="$isEditing" :review-price="true" />
        <p class="np-review-price__note">Final shipping charges may vary.</p>
    </div>
</aside>
