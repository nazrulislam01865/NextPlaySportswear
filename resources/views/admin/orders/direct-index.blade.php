@include('admin.orders.partials.direct-order-assets')
<x-layouts.admin title="Direct sales orders" eyebrow="Operations" :compact-header="true">
    <div class="np-commerce-form np-direct-invoice np-direct-orders" data-direct-orders-list>
        <div class="np-di-breadcrumb">Operations / Orders</div>
        <div class="np-di-page-head">
            <div><h1>Direct sales orders</h1><p>Orders created automatically after the required payment is confirmed.</p></div>
        </div>
        <section class="np-di-card np-di-card--flush" aria-label="Direct sales orders">
            <div class="np-di-table-wrap" role="region" aria-label="Direct sales orders list" tabindex="0">
                <table class="np-di-table">
                    <thead><tr><th>Order number</th><th>Customer</th><th>Type</th><th>Invoice</th><th>Payment status</th><th>Operational stage</th><th><span class="sr-only">View order</span></th></tr></thead>
                    <tbody>
                        @forelse($orders as $order)
                            <tr>
                                <td class="np-do-code font-bold">{{ $order->order_number }}</td>
                                <td>{{ $order->customer_name }}</td>
                                <td>{{ data_get($order->information, 'order_type', 'Order') }}</td>
                                <td>
                                    @if(auth('admin')->user()?->canAdmin('direct_invoices.view'))
                                        <a class="np-do-link" href="{{ route('admin.direct-invoices.show', $order->direct_invoice_id) }}">{{ data_get($order->information, 'invoice_number', 'Source invoice') }}</a>
                                    @else
                                        {{ data_get($order->information, 'invoice_number', 'Direct invoice') }}
                                    @endif
                                </td>
                                <td>@include('admin.orders.partials.direct-order-status', ['status'=>$order->payment_status, 'label'=>$order->paymentStatusLabel()])</td>
                                <td><span class="np-do-pill">{{ !in_array($order->status, ['on_hold','cancelled','delivered','completed'], true) && filled($order->flowtrack_operational_stage) ? $order->flowtrack_operational_stage : $order->statusLabel() }}</span></td>
                                <td><a class="btn btn-white" href="{{ route('admin.orders.show', ['order'=>$order, 'view'=>'direct']) }}">View order</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="np-do-empty">No orders yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        @if($orders->hasPages())<div class="mt-6">{{ $orders->links('pagination.nextplay') }}</div>@endif
    </div>
</x-layouts.admin>
