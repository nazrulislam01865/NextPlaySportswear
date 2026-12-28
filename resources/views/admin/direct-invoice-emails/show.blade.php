@include('admin.direct-invoices._assets')
<x-layouts.admin title="Sales Management" eyebrow="Commerce" :compact-header="true">
    <div class="np-commerce-form np-direct-invoice">
        <div class="np-di-breadcrumb">Sales Management / Email outbox / Invoice email</div>
        <div class="np-di-mailbox">
        <div class="np-di-page-head">
            <div><h1>Invoice email</h1><p>Preview the invoice communication and review its delivery status.</p></div>
            <a class="btn btn-white" href="{{ route('admin.direct-invoice-emails.index') }}">Back to outbox</a>
        </div>
        <div class="np-di-email-layout">
            <section class="np-di-card">
                <div class="np-di-card-header"><h2>{{ $email->subject }}</h2>@include('admin.direct-invoices._status',['status'=>$email->status])</div>
                <div class="np-di-address-box mb-5 text-sm">
                    <p class="np-di-muted">To</p>
                    <p class="font-semibold np-di-preline">{{ $email->recipient_name }} &lt;{{ $email->recipient_email }}&gt;</p>
                    <p class="np-di-muted mt-2">{{ $email->sent_at ? 'Sent '.$email->sent_at->format('d M Y, H:i') : 'Queued '.$email->created_at?->format('d M Y, H:i') }}</p>
                </div>
                <article class="np-di-email-content">
                    <p class="np-di-muted mb-4">Safe preview using the actual customer email template. The invoice and attachment information reflects the current record, not an archived delivery. Private links are redacted; artwork delivery may be limited by email size.</p>
                    @if($previewHtml)
                        <iframe title="Safe preview of customer invoice email" sandbox="" referrerpolicy="no-referrer" loading="lazy" width="100%" height="900" style="display:block;border:0;width:100%;height:900px;" srcdoc="{{ $previewHtml }}"></iframe>
                    @else
                        <p class="np-di-muted">The invoice record for this email is not available.</p>
                    @endif
                </article>
            </section>
            <aside class="np-di-card">
                <div class="np-di-card-header"><h2>Message details</h2></div>
                <dl class="np-di-totals"><div><dt>Status</dt><dd>@include('admin.direct-invoices._status',['status'=>$email->status])</dd></div>
                    <div><dt>Queued</dt><dd>{{ $email->created_at?->format('d M Y, H:i') }}</dd></div>
                    @if($email->sent_at)<div><dt>Sent</dt><dd>{{ $email->sent_at->format('d M Y, H:i') }}</dd></div>@endif
                    @if($email->invoice)<div><dt>Invoice</dt><dd>{{ $email->invoice->number }}</dd></div>@endif
                </dl>
                @if($email->invoice)
                    <div class="np-di-summary-actions">
                        <a class="btn btn-white" href="{{ route('admin.direct-invoices.pdf',$email->invoice) }}"><x-storefront.bulk-quote.guest.icon name="download" /> Download invoice PDF</a>
                        <a class="btn btn-white" href="{{ route('admin.direct-invoices.show',$email->invoice) }}">Review invoice</a>
                    </div>
                @endif
            </aside>
        </div>
        </div>
    </div>
</x-layouts.admin>
