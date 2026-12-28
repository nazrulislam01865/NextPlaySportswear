@include('admin.direct-invoices._assets')
<x-layouts.admin title="Sales Management" eyebrow="Commerce" :compact-header="true">
    <div class="np-commerce-form np-direct-invoice">
        <div class="np-di-breadcrumb">Sales Management / Email outbox</div>
        <div class="np-di-page-head"><div><h1>Email outbox</h1><p>Invoice emails. Open any message to review its delivery and customer invoice.</p></div></div>
        <section class="np-di-card np-di-card--flush">
            <div class="np-di-card-header"><h2>Invoice emails</h2><span class="np-di-badge">{{ number_format($emails->total()) }} {{ \Illuminate\Support\Str::plural('message', $emails->total()) }}</span></div>
            <div class="np-di-table-wrap" tabindex="0" aria-label="Invoice email outbox">
                <table class="np-di-table">
                    <thead><tr><th>Recipient</th><th>Subject</th><th>Invoice</th><th>Status</th><th>Queued / sent</th><th><span class="sr-only">Action</span></th></tr></thead>
                    <tbody>
                        @forelse($emails as $email)
                            <tr>
                                <td><p class="font-bold">{{ $email->recipient_name }}</p><p class="np-di-muted">{{ $email->recipient_email }}</p></td>
                                <td>{{ $email->subject }}</td>
                                <td>@if($email->invoice)<a class="font-semibold text-brand-blue hover:underline" href="{{ route('admin.direct-invoices.show',$email->invoice) }}">{{ $email->invoice->number }}</a>@else — @endif</td>
                                <td>@include('admin.direct-invoices._status',['status'=>$email->status])</td>
                                <td>{{ ($email->sent_at ?? $email->created_at)?->format('d M Y, H:i') ?: '—' }}</td>
                                <td class="text-right"><a class="btn btn-white whitespace-nowrap" href="{{ route('admin.direct-invoice-emails.show',$email) }}"><x-storefront.bulk-quote.guest.icon name="mail" /> Open email</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="np-di-muted text-center py-10">No invoice emails have been queued.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="p-4">{{ $emails->withQueryString()->links('pagination.nextplay') }}</div>
        </section>
    </div>
</x-layouts.admin>
