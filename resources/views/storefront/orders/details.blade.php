<x-storefront.order.shell
    :seo="$seo"
    :order="$order"
    :summary="$orderSummary"
    badge="Order {{ $order['order_number'] }}"
    badge-tone="info"
    title="Order Details"
    description="Review order items, customization details, payment status, addresses, shipping method, invoice access, and production progress in one place."
    status-title="{{ \Illuminate\Support\Str::headline($order['status']) }}"
    status-subtitle="Placed {{ $order['placed_display'] }}"
>
    <x-slot:actions>
        <a href="{{ route('orders.track') }}" class="btn btn-primary">Track Order</a>
        <a href="{{ route('orders.invoice', ['orderNumber' => $order['order_number']]) }}" class="btn btn-outline">Invoice</a>
    </x-slot:actions>

    <section class="rounded-[28px] border border-slate-200 bg-white p-6 lg:p-7">
        <div class="flex flex-col justify-between gap-4 border-b border-slate-200 pb-5 sm:flex-row sm:items-start">
            <div>
                <h2 class="text-2xl font-black text-brand-ink">Order Information</h2>
                <p class="mt-2 text-sm font-semibold leading-6 text-slate-600">Placed on {{ $order['placed_display'] }} · {{ $order['totals']['quantity'] }} total item(s)</p>
            </div>
            <x-storefront.order.status-badge :status="$order['status']" />
        </div>

        <div class="mt-6">
            <h3 class="text-lg font-black text-brand-ink">Items & Customization</h3>
            <div class="mt-4 grid gap-3">
                @foreach ($order['items'] as $item)
                    <article class="rounded-2xl border border-slate-200 bg-white p-4">
                        <div class="flex flex-col gap-4 sm:flex-row">
                            <img src="{{ $item['image'] }}" alt="{{ $item['alt'] }}" loading="lazy" class="h-24 w-24 rounded-xl bg-white object-contain">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-col justify-between gap-2 sm:flex-row">
                                    <h4 class="text-base font-black text-brand-ink">{{ $item['title'] }}</h4>
                                    <strong class="text-brand-ink">{{ \App\Support\MarketContext::format($item['line_total'], $order['currency'] ?? 'USD') }}</strong>
                                </div>
                                <div class="mt-3 grid gap-2 text-sm font-semibold leading-6 text-slate-600 md:grid-cols-2">
                                    <p><strong class="text-slate-900">Quantity:</strong> {{ $item['quantity'] }}</p>
                                    <p><strong class="text-slate-900">Sizes:</strong> {{ $item['customization']['size_summary'] }}</p>
                                    <p><strong class="text-slate-900">Design:</strong> {{ $item['customization']['design_option'] }}</p>
                                    @php($fulfillment = (array) ($item['customization']['fulfillment'] ?? []))
                                    @if(is_array($fulfillment['production'] ?? null))
                                        <p><strong class="text-slate-900">Production charge:</strong> {{ data_get($fulfillment, 'production.display_amount', 'Included') }}</p>
                                    @endif
                                    @if(is_array($fulfillment['shipping'] ?? null))
                                        <p><strong class="text-slate-900">Shipping:</strong> {{ data_get($fulfillment, 'shipping.label', 'Selected shipping') }} · {{ data_get($fulfillment, 'shipping.display_amount', 'Included') }}</p>
                                    @endif
                                </div>
                                @if ($item['customization']['notes'] !== '')
                                    <p class="mt-3 rounded-xl bg-slate-50 p-3 text-sm font-semibold leading-6 text-slate-600">{{ $item['customization']['notes'] }}</p>
                                @endif
                            </div>
                        </div>
                        <x-shared.order-product-options :options="$item['selected_options'] ?? []" :sample="$item['customization']['sample'] ?? []" />
                        @if(!empty($item['customization']['size_breakdown']))
                            <div class="mt-3 text-sm text-slate-600"><h5 class="font-bold text-brand-ink">Selected Sizes</h5>
                                @foreach($item['customization']['size_breakdown'] as $size)<p>{{ $size['group_label'] ?? '' }} · {{ $size['size_label'] ?? '' }} × {{ $size['quantity'] ?? 0 }}</p>@endforeach
                            </div>
                        @endif
                        <x-shared.order-personalisation :rows="data_get($item, 'customization.configuration.roster', [])" :fields="$item['customization']['roster_fields'] ?? []" :files="$item['customization']['personalization_files'] ?? []" :enabled="(bool) data_get($item, 'customization.configuration.roster_enabled', false)" />
                        <x-shared.order-artwork-details :customization="$item['customization']" :files="$item['customization']['artwork_files'] ?? []" :order="$order['order_number']" :item="$item['private_artwork_item_id'] ?? null" />
                    </article>
                @endforeach
            </div>
        </div>

        @php($shippingLines = app(\App\Services\Order\OrderExperienceService::class)->addressLines($order['shipping_address'] ?? []))
        @php($billingLines = (($order['billing_address']['same_as_shipping'] ?? false) === true) ? ['Same as shipping address'] : app(\App\Services\Order\OrderExperienceService::class)->addressLines($order['billing_address'] ?? []))

        <div class="mt-6 grid gap-4 md:grid-cols-2">
            <x-storefront.order.info-box title="Shipping Address">
                @foreach ($shippingLines as $line)
                    {{ $line }}<br>
                @endforeach
            </x-storefront.order.info-box>
            <x-storefront.order.info-box title="Billing Address">
                @foreach ($billingLines as $line)
                    {{ $line }}<br>
                @endforeach
            </x-storefront.order.info-box>
            <x-storefront.order.info-box title="Product Fulfillment">
                {{ $order['shipping_method']['title'] ?? 'Standard Shipping' }}<br>
                Estimated: {{ $order['estimated_delivery'] ?? ($order['shipping_method']['eta'] ?? 'Estimated after production') }}
                @if(!empty($order['holiday_adjustment_applied']))
                    <div class="mt-2 text-xs font-bold text-amber-700">
                        <span>ⓘ Holiday Adjusted: {{ $order['holiday_adjustment_reason'] }}</span>
                    </div>
                @endif
            </x-storefront.order.info-box>
            <x-storefront.order.info-box title="Payment Method">
                {{ $order['payment_method']['label'] ?? 'Secure payment provider' }}<br>
                Payment status: {{ \Illuminate\Support\Str::headline($order['payment_status']) }}
            </x-storefront.order.info-box>
        </div>

        <div class="mt-6 flex flex-col gap-3 sm:flex-row">
            <a href="{{ route('orders.track') }}" class="btn btn-primary">Track Order</a>
            <a href="{{ route('orders.invoice', ['orderNumber' => $order['order_number']]) }}" class="btn btn-outline">Download Invoice</a>
            <a href="{{ route('quote.request') }}" class="btn btn-outline">Ask About Order</a>
        </div>
    </section>
</x-storefront.order.shell>
