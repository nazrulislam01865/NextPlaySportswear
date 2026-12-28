@include('admin.direct-invoices._assets')
<x-layouts.admin title="Sales Management" eyebrow="Commerce" :compact-header="true">
    <div class="np-commerce-form np-direct-invoice">
        <div class="np-di-breadcrumb">Operations / Transactions</div>
        <div class="np-di-page-head"><div><h1>Payment transactions</h1><p>Payment attempts and verified transactions matched to their invoices.</p></div></div>
        <section class="np-di-card np-di-card--flush">
            <div class="np-di-table-wrap" tabindex="0" aria-label="Direct invoice payment transactions">
                <table class="np-di-table">
                    <thead><tr><th>Payment reference</th><th>Invoice</th><th>Customer</th><th class="np-di-number">Amount</th><th>Status</th><th>Date</th><th>Action</th></tr></thead>
                    <tbody>
                        @forelse($payments as $payment)
                            <tr>
                                <td class="font-bold whitespace-nowrap">{{ 'NPS-PAY-'.str_pad((string)$payment->id,6,'0',STR_PAD_LEFT) }}</td>
                                <td>@if($payment->invoice)<a class="font-bold text-brand-blue hover:underline" href="{{ route('admin.direct-invoices.show',$payment->invoice) }}">{{ $payment->invoice->number }}</a>@else — @endif</td>
                                <td>{{ $payment->invoice?->customer_name ?: '—' }}</td>
                                <td class="np-di-number font-semibold">{{ strtoupper((string)$payment->currency) }} {{ number_format((int)$payment->amount_minor/100,2) }}</td>
                                <td>@include('admin.direct-invoices._status',['status'=>$payment->status])
                                    @if($payment->review_required)<p class="np-di-error">Finance review required</p>@endif
                                </td>
                                <td>{{ ($payment->paid_at ?? $payment->created_at)?->format('d M Y, H:i') ?: '—' }}</td><td>@if($payment->invoice)<a class="btn btn-white" href="{{ route('admin.direct-invoices.show',$payment->invoice) }}">View invoice</a>@else — @endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="np-di-muted text-center py-10">No direct invoice payment attempts have been recorded.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4">{{ $payments->withQueryString()->links('pagination.nextplay') }}</div>
        </section>
    </div>
</x-layouts.admin>
