<x-storefront.account.page :seo="$seo" :account="$account" :navigation="$navigation" title="Retry Failed Payment" :subtitle="'Order '.$order->order_number" :ancestors="['My Orders' => route('account.orders.index'), 'Order Details' => route('account.orders.show', $order)]">
    <x-slot:actions><a class="acct-button np-pay-back" href="{{ route('account.orders.show', $order) }}"><x-storefront.account.icon name="chevron-right" :size="18" />Order Details</a></x-slot:actions>
    @include('storefront.account.orders.partials.payment-form', ['retryMode'=>true])
</x-storefront.account.page>
