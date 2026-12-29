@include('admin.direct-invoices._assets')
<x-layouts.admin title="Sales Management" eyebrow="Commerce" :compact-header="true">
    @php
        $isDraft = $invoice->status === 'draft';
        $canManage = $canManage ?? false;
        $canIssue = $canIssue ?? false;
        $canResend = $canResend ?? ($canManage && config('direct-invoices.enabled',false));
        $active = !in_array($invoice->status, ['draft', 'cancelled'], true);
        $paid = $invoice->paidMinor();
        $balance = $invoice->balanceMinor();
    @endphp
    <div class="np-commerce-form np-direct-invoice">
        <div class="np-di-breadcrumb">Sales Management / Invoices / {{ $isDraft ? 'Preview' : $invoice->number }}</div>
        <div class="np-di-page-head">
            <div><h1>{{ $isDraft ? 'Review & issue invoice' : $invoice->number }}</h1><p>{{ $isDraft ? 'Confirm the product codes, totals and customer email before sending.' : $invoice->customer_name.' · '.$invoice->orderType() }}</p></div>
            <div class="np-di-actions">
                @if($isDraft && $canManage)<a class="btn btn-white" href="{{ route('admin.direct-invoices.edit',$invoice) }}">Back to editor</a>
                @else<a class="btn btn-white" href="{{ route('admin.direct-invoices.index') }}">All invoices</a>@endif
                @unless($isDraft)<button type="button" class="btn btn-white" onclick="window.print()">@include('storefront.direct-invoices.partials.icon',['icon'=>'print']) Print invoice</button>@endunless
                <a class="btn btn-white" href="{{ route('admin.direct-invoices.pdf',$invoice) }}"><x-storefront.bulk-quote.guest.icon name="download" /> Download PDF</a>
            </div>
        </div>
        @foreach($errors->getMessages() as $field => $messages)
            @unless($field === 'confirmed' && $isDraft && $canIssue)
                @foreach($messages as $message)<div class="mb-4 rounded border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert">{{ $message }}</div>@endforeach
            @endunless
        @endforeach
        <div class="np-di-split">
            <div class="np-di-stack">
                <article class="np-di-document" aria-labelledby="invoice-document-title">
                    <div class="np-di-document-top">
                        <x-storefront.brand-logo variant="navigation" />
                        <div class="text-right">
                            <h2 class="np-di-invoice-label" id="invoice-document-title">PROFORMA INVOICE</h2>
                            <p class="font-bold">{{ $isDraft ? 'Draft — not yet issued' : $invoice->number }}</p>
                            <div class="mt-2">@include('admin.direct-invoices._status', ['status'=>$invoice->status])</div>
                        </div>
                    </div>
                    <div class="np-di-doc-metadata">
                        <div><p class="np-di-muted font-bold uppercase">Bill to</p>
                            <p class="font-bold">{{ $invoice->customer_name }}</p>
                            @if($invoice->company)<p>{{ $invoice->company }}</p>@endif
                            <p class="np-di-preline">{{ $invoice->customer_email }}</p>
                            @if($invoice->customer_phone)<p>{{ $invoice->customer_phone }}</p>@endif
                            @if($invoice->billing_address)<p class="np-di-preline mt-1">{{ $invoice->billing_address }}</p>@endif
                            <p>{{ \App\Support\CountryCatalog::find((string)$invoice->country)['name'] ?? $invoice->country }}</p>
                        </div>
                        <dl class="np-di-doc-dates">
                            <div><dt>ISSUE DATE</dt><dd>{{ $invoice->issue_date?->format('d M Y') ?: '—' }}</dd></div>
                            <div><dt>DUE DATE</dt><dd>{{ $invoice->due_date?->format('d M Y') ?: '—' }}</dd></div>
                            <div><dt>CURRENCY</dt><dd>{{ $invoice->currency }}</dd></div>
                            @if($invoice->reference)<div><dt>REFERENCE</dt><dd>{{ $invoice->reference }}</dd></div>@endif
                        </dl>
                    </div>
                    @if(filled($invoice->deliveryAddressText()))
                        <div class="np-di-muted mb-4"><span>Delivery address:</span> <span class="np-di-preline">{{ $invoice->deliveryAddressText() }}</span></div>
                    @endif
                    <div class="np-di-table-wrap" tabindex="0" aria-label="Invoice line items">
                        <table class="np-di-table">
                            <thead><tr><th>Item / NPS product code</th><th class="np-di-number">Qty</th><th class="np-di-number">Unit price</th><th class="np-di-number">Total</th></tr></thead>
                            <tbody>
                                @foreach($invoice->items as $item)
                                    <tr>
                                        <td>
                                            @php
                                                $imageUrl = data_get($item->product_snapshot, 'image_url');
                                                $mediaPath = is_string($imageUrl) ? \App\Support\PublicMedia::storedPathFromUrl($imageUrl) : null;
                                                $itemImage = $mediaPath ? \App\Support\PublicMedia::storedPathUrl($mediaPath) : null;
                                                if (!$itemImage && is_string($imageUrl) && str_starts_with($imageUrl, '/images/') && \App\Support\PublicUrl::isAllowed($imageUrl)) {
                                                    $itemImage = $imageUrl;
                                                }
                                            @endphp
                                            <div class="np-di-document-item">
                                            @if($itemImage)
                                                <img class="np-di-item-image" src="{{ $itemImage }}" alt="" width="56" height="56" loading="lazy" decoding="async" referrerpolicy="no-referrer">
                                            @endif
                                            <div class="min-w-0">
                                            <p class="font-bold">{{ $item->name }}</p>
                                            @if($item->sku)<p class="np-di-code">{{ $item->sku }}</p>@endif
                                            <p class="np-di-muted">{{ \Illuminate\Support\Str::headline($item->item_type) }}</p>
                                            @foreach($item->specifications ?? [] as $spec)
                                                <p class="np-di-muted np-di-preline"><span class="font-bold">{{ data_get($spec,'label') }}:</span> {{ data_get($spec,'value') }}</p>
                                            @endforeach
                                            @if($item->attachment)
                                                <a class="mt-2 inline-block font-bold text-brand-blue hover:underline" href="{{ route('admin.direct-invoices.attachment',['invoice'=>$invoice,'item'=>$item]) }}">Download artwork or requirement file</a>
                                            @endif
                                            </div>
                                            </div>
                                        </td>
                                        <td class="np-di-number">{{ number_format((int)$item->quantity) }}</td>
                                        <td class="np-di-number">{{ $invoice->money((int)$item->unit_price_minor) }}</td>
                                        <td class="np-di-number">{{ $invoice->money((int)$item->line_total_minor) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <dl class="np-di-totals np-di-doc-totals">
                        @include('admin.direct-invoices._totals', ['invoice'=>$invoice, 'document'=>true])
                    </dl>
                    <div class="np-di-terms">
                        <p class="font-bold">Payment terms</p>
                        <p class="np-di-preline text-sm mt-2">{{ number_format((int)$invoice->deposit_percent) }}% required before order creation. {{ $invoice->terms ?: 'Production begins after the required verified payment and artwork approval, where applicable.' }}</p>
                    </div>
                    <p class="np-di-doc-footer">{{ config('storefront.name', 'NextPlay Sportswear') }} · www.nextplaysportswear.com</p>
                </article>
                @unless($isDraft)
                <section class="np-di-card np-di-card--flush" aria-labelledby="invoice-history-heading">
                    <div class="np-di-card-header"><h2 id="invoice-history-heading">Payment history</h2></div>
                    @if($invoice->payments->isNotEmpty())
                    <div class="np-di-table-wrap" tabindex="0" aria-label="Invoice payments">
                        <table class="np-di-table np-di-payments-table">
                            <thead><tr><th>Payment reference</th><th class="np-di-number">Amount</th><th>Status</th><th>Date</th></tr></thead>
                            <tbody>
                                @foreach($invoice->payments as $payment)
                                    <tr><td><p class="font-bold">{{ 'NPS-PAY-'.str_pad((string)$payment->id, 6, '0', STR_PAD_LEFT) }}</p></td><td class="np-di-number">{{ $invoice->money((int)$payment->amount_minor) }}</td><td>@include('admin.direct-invoices._status',['status'=>$payment->status])</td><td>{{ ($payment->paid_at ?? $payment->created_at)?->format('d M Y, H:i') ?: '—' }}</td></tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @else
                        <p class="np-di-muted text-center py-10">No payments received.</p>
                    @endif
                </section>
                <section class="np-di-card" aria-labelledby="invoice-activity-heading">
                    <div class="np-di-card-header"><h2 id="invoice-activity-heading">Activity</h2></div>
                    <ul class="np-di-status-list text-sm">
                        <li><p class="font-semibold">Draft created</p><time class="np-di-muted">{{ $invoice->created_at?->format('d M Y, H:i') }} @if($invoice->creator) · {{ $invoice->creator->name }} @endif</time></li>
                        @if($invoice->issued_at)<li><p class="font-semibold">Invoice issued</p><time class="np-di-muted">{{ $invoice->issued_at->format('d M Y, H:i') }} @if($invoice->issuer) · {{ $invoice->issuer->name }} @endif</time></li>@endif
                        @foreach($invoice->emails as $email)
                            <li class="flex flex-wrap justify-between gap-2">
                                <div><a class="font-semibold text-brand-blue hover:underline" href="{{ route('admin.direct-invoice-emails.show',$email) }}">Invoice email · {{ \Illuminate\Support\Str::headline($email->status) }}</a><p class="np-di-muted">{{ $email->recipient_email }}</p></div>
                                <time class="np-di-muted">{{ ($email->sent_at ?? $email->created_at)?->format('d M Y, H:i') }}</time>
                            </li>
                        @endforeach
                        @if($invoice->cancelled_at)<li><p class="font-semibold">Invoice cancelled</p><time class="np-di-muted">{{ $invoice->cancelled_at->format('d M Y, H:i') }} @if($invoice->canceller) · {{ $invoice->canceller->name }} @endif</time></li>@endif
                    </ul>
                </section>
                @endunless
            </div>
            <aside class="np-di-stack np-di-summary">
                <section class="np-di-card" aria-labelledby="invoice-status-heading">
                    <div class="np-di-card-header"><h2 id="invoice-status-heading">{{ $isDraft ? 'Issue invoice' : 'Invoice status' }}</h2>@unless($isDraft)@include('admin.direct-invoices._status',['status'=>$invoice->status])@endunless</div>
                    <dl class="np-di-totals">
                        <div><dt>Order type</dt><dd>{{ $invoice->orderType() }}</dd></div>
                        <div><dt>Total quantity</dt><dd>{{ number_format($invoice->totalQuantity()) }} pcs</dd></div><div class="np-di-divider"></div>
                        @include('admin.direct-invoices._totals',['invoice'=>$invoice])
                    </dl>
                    <div class="np-di-required">
                        @if($isDraft)
                            <p class="np-di-muted">Required payment ({{ $invoice->deposit_percent }}%)</p>
                            <strong>{{ $invoice->money((int)$invoice->required_minor) }}</strong>
                            <p class="np-di-muted mt-1">Balance after required payment: {{ $invoice->money((int)$invoice->total_minor - (int)$invoice->required_minor) }}</p>
                        @else
                            <p class="np-di-muted">{{ $paid < $invoice->required_minor ? 'Required payment now' : 'Outstanding balance' }}</p>
                            <strong>{{ $invoice->money($paid < $invoice->required_minor ? max(0, (int)$invoice->required_minor-$paid) : $balance) }}</strong>
                            <p class="np-di-muted mt-1">Invoice balance: {{ $invoice->money($balance) }}</p>
                        @endif
                    </div>
                    @if($canManage)
                        <div class="np-di-summary-actions">
                            @if($isDraft)
                                @if($canIssue)
                                    <div class="np-di-notice">
                                        <p>Issuing the invoice generates a secure payment link and queues an email to <strong>{{ $invoice->customer_email }}</strong>.</p>
                                        @if(!$invoice->user_id)<p class="mt-2">If this is a new customer, an account is created on issue and the customer receives an expiring setup link in the email. No password is emailed.</p>@endif
                                    </div>
                                    <form method="POST" action="{{ route('admin.direct-invoices.issue',$invoice) }}" novalidate>
                                        @csrf
                                        <input type="hidden" name="revision" value="{{ $invoice->revision }}">
                                        <label class="np-di-terms-check mb-3 text-sm"><input type="checkbox" name="confirmed" value="1" required @error('confirmed') aria-invalid="true" aria-describedby="invoice-confirmed-error" @enderror> <span>I have reviewed the agreed items, charges and payment terms. The issued invoice cannot be edited.</span></label>
                                        @error('confirmed')<p id="invoice-confirmed-error" class="mt-1 mb-2 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror
                                        <button type="submit" class="btn btn-red w-full"><x-storefront.bulk-quote.guest.icon name="mail" /> Issue &amp; send email</button>
                                    </form>
                                @else
                                    <div class="np-di-notice" id="invoice-issuance-blocker" role="status">{{ $issuanceMessage ?? 'Check Sales Management payment and email settings before issuing this invoice.' }}</div>
                                    <button type="button" disabled aria-describedby="invoice-issuance-blocker" class="btn btn-red w-full"><x-storefront.bulk-quote.guest.icon name="mail" /> Issue &amp; send email</button>
                                @endif
                                <button type="button" class="btn btn-white" onclick="window.print()">@include('storefront.direct-invoices.partials.icon',['icon'=>'print']) Print preview</button>
                            @elseif($active)
                                @if($invoice->emails->isNotEmpty())<a class="btn btn-navy" href="{{ route('admin.direct-invoice-emails.show',$invoice->emails->first()) }}"><x-storefront.bulk-quote.guest.icon name="mail" /> {{ $invoice->emails->first()->status === 'sent' ? 'View sent email' : 'View invoice email' }}</a>@endif
                                @if(!empty($paymentUrl))
                                    <div x-data="{}">
                                        <label for="invoice-payment-link" class="sr-only">Secure customer invoice link</label>
                                        <input id="invoice-payment-link" x-ref="link" type="text" class="admin-input np-di-copy" tabindex="-1" readonly value="{{ $paymentUrl }}">
                                        <button type="button" class="btn btn-white w-full" @click="copyDirectInvoiceLink($refs.link,$refs.copyStatus)"><x-storefront.bulk-quote.guest.icon name="copy" /> Copy payment link</button>
                                        <p class="np-di-muted mt-1" x-ref="copyStatus" role="status"></p>
                                    </div>
                                @endif
                                @if($canResend && $balance > 0)
                                    <form method="POST" action="{{ route('admin.direct-invoices.resend',$invoice) }}">
                                        @csrf
                                        <input type="hidden" name="revision" value="{{ $invoice->revision }}">
                                        <button type="submit" class="btn btn-white w-full"><x-storefront.bulk-quote.guest.icon name="mail" /> Resend email</button>
                                    </form>
                                @endif
                            @endif
                            @if($isDraft || ($invoice->status === 'awaiting_payment' && $paid === 0 && !$invoice->order && !$invoice->payments->contains(fn($payment) => in_array($payment->status,['pending','processing','review','paid'],true))))
                                <form method="POST" action="{{ route('admin.direct-invoices.cancel',$invoice) }}" class="text-center">
                                    @csrf
                                    <input type="hidden" name="revision" value="{{ $invoice->revision }}">
                                    <div x-data="{confirmCancel:false}">
                                        <button type="button" class="btn np-danger-link" @click="confirmCancel=true" :aria-expanded="confirmCancel" x-show="!confirmCancel">Cancel invoice</button>
                                        <div x-show="confirmCancel" x-cloak>
                                            <p class="np-di-muted mb-2">Cancel this unpaid invoice? Existing payment links will no longer be usable.</p>
                                            <div class="np-di-actions"><button class="btn btn-white" type="button" @click="confirmCancel=false">Keep invoice</button><button class="btn btn-red" type="submit">Confirm cancellation</button></div>
                                        </div>
                                    </div>
                                </form>
                            @endif
                        </div>
                    @endif
                    
                </section>
                @unless($isDraft)
                <section class="np-di-card" aria-labelledby="invoice-order-heading">
                    <div class="np-di-card-header"><h2 id="invoice-order-heading">Linked order</h2></div>
                    @if($invoice->order)
                        <p class="font-bold">{{ $invoice->order->order_number }}</p>
                        <p class="np-di-muted">{{ $invoice->orderType() }} · {{ ($invoice->order->placed_at ?? $invoice->order->created_at)?->format('d M Y') }}</p>
                        @if(auth('admin')->user()?->canAdmin('orders.view'))<a class="btn btn-white w-full mt-3" href="{{ route('admin.orders.show',['order'=>$invoice->order,'view'=>'direct']) }}">View order</a>@endif
                    @else
                        <div class="np-di-notice">Not created yet. A verified payment meeting the required threshold will create one order.</div>
                    @endif
                </section>
                @endunless
            </aside>
        </div>
    </div>
</x-layouts.admin>
