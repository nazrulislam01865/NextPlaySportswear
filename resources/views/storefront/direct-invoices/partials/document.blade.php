<article class="np-direct-invoice__document" aria-label="Proforma invoice" data-direct-invoice-document>
    <header class="np-direct-invoice__document-heading">
        <div class="np-direct-invoice__brand">
            <x-storefront.brand-logo variant="navigation" />
        </div>
        <div>
            <h2 class="nps-type-h4">PROFORMA INVOICE</h2>
            <strong class="np-direct-invoice__reference">{{ $invoice->number }}</strong>
            <span @class(['np-direct-invoice__badge', 'is-warning' => in_array($invoice->status, ['awaiting_payment','partial','processing'],true), 'is-success' => $confirmed])>{{ $displayStatus }}</span>
        </div>
    </header>
    <div class="np-direct-invoice__addresses">
        <section class="np-direct-invoice__bill-to" aria-labelledby="direct-invoice-billing">
            <h3 id="direct-invoice-billing" class="nps-type-small">Bill to</h3>
            <strong>{{ $invoice->customer_name }}</strong>
            @if($invoice->company)<p>{{ $invoice->company }}</p>@endif
            <p>{{ $invoice->customer_email }}</p>
            @if($invoice->billing_address)<p class="np-direct-invoice__preline">{{ $invoice->billing_address }}</p>@endif
            @if($invoice->country)<p>{{ data_get(\App\Support\CountryCatalog::find((string) $invoice->country), 'name', $invoice->country) }}</p>@endif
        </section>
        <dl class="np-direct-invoice__dates">
            <div><dt>Issue date</dt><dd>{{ $invoice->issue_date?->format('d M Y') ?? '—' }}</dd></div>
            <div><dt>Due date</dt><dd>{{ $invoice->due_date?->format('d M Y') ?? '—' }}</dd></div>
            <div><dt>Currency</dt><dd>{{ $invoice->currency }}</dd></div>
            @if($invoice->reference)
                <div><dt>Reference</dt><dd>{{ $invoice->reference }}</dd></div>
            @endif
        </dl>
    </div>
    @if(filled($invoice->deliveryAddressText()))
        <div class="np-direct-invoice__delivery">
            <p class="np-direct-invoice__preline">Delivery address: {{ $invoice->deliveryAddressText() }}</p>
        </div>
    @endif
    <p class="np-direct-invoice__table-scroll-tip" id="direct-invoice-table-scroll-tip">Scroll across to view all invoice amounts.</p>
    <div class="np-direct-invoice__table-wrap" role="region" aria-label="Invoice items" tabindex="0" aria-describedby="direct-invoice-table-scroll-tip">
        <table class="np-direct-invoice__table" role="table">
            <thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader">Item / NPS product code</th><th scope="col" role="columnheader">Qty</th><th scope="col" role="columnheader">Unit price</th><th scope="col" role="columnheader">Total</th></tr></thead>
            <tbody role="rowgroup">
                @foreach($invoice->items as $item)
                    <tr role="row">
                        @php
                            // Only a local, application-owned public raster image is shown.
                            // Avoid external trackers on private invoices and never serve artwork attachments.
                            $imagePath = \App\Support\PublicMedia::storedPathFromUrl(data_get($item->product_snapshot, 'image_url'));
                            $imagePath = is_string($imagePath) ? rawurldecode($imagePath) : null;
                            $imageUrl = $imagePath && !preg_match('#(?:^|/)\.{1,2}(?:/|$)#', $imagePath)
                                && preg_match('#^[a-zA-Z0-9._/ -]+\.(?:jpg|jpeg|png|webp|avif|gif)$#iD', $imagePath)
                                ? route('media.public', ['path' => $imagePath], false)
                                : null;
                        @endphp
                        <th scope="row" role="rowheader">
                            <div class="np-direct-invoice__line-item">
                                @if($imageUrl)<img src="{{ $imageUrl }}" alt="" width="48" height="48" loading="lazy" decoding="async" referrerpolicy="no-referrer">@endif
                                <div class="np-direct-invoice__line-copy">
                            <strong>{{ $item->name }}</strong>
                            <p class="np-direct-invoice__sku">{{ $item->sku ?: 'Custom item' }}</p>
                            <span class="np-direct-invoice__item-type">{{ $item->item_type === 'sample' ? 'Sample' : 'Regular' }}</span>

                            @if(!empty($item->specifications))
                                <dl class="np-direct-invoice__specifications">
                                    @foreach($item->specifications as $specification)
                                        @if(is_array($specification) && is_scalar($specification['label'] ?? null) && is_scalar($specification['value'] ?? null))
                                            <div><dt>{{ $specification['label'] }}:</dt><dd>{{ $specification['value'] }}</dd></div>
                                        @endif
                                    @endforeach
                                </dl>
                            @endif
                            @if(is_array($item->attachment) && filled($item->attachment['original_name'] ?? null))
                                <p class="np-direct-invoice__sku">
                                    <a href="{{ route('direct-invoices.artwork', ['number' => $invoice->number, 'itemId' => $item->id]) }}" class="np-direct-invoice__artwork-link" download>
                                        Download artwork: {{ $item->attachment['original_name'] }}
                                    </a>
                                </p>
                            @endif
                                </div>
                            </div>
                        </th>
                        <td role="cell" data-mobile-label="Qty">{{ number_format($item->quantity) }}</td>
                        <td role="cell" data-mobile-label="Unit price">{{ $invoice->money($item->unit_price_minor) }}</td>
                        <td role="cell" data-mobile-label="Total"><strong>{{ $invoice->money($item->line_total_minor) }}</strong></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="np-direct-invoice__document-totals">
        @include('storefront.direct-invoices.partials.totals')
    </div>
    <section class="np-direct-invoice__terms" aria-labelledby="direct-invoice-terms">
        <h3 id="direct-invoice-terms" class="nps-type-h6">Payment terms</h3>
        <p class="np-direct-invoice__preline">{{ $invoice->deposit_percent }}% required before order creation. {{ $invoice->terms }}</p>
    </section>
    <footer class="np-direct-invoice__document-footer">{{ config('storefront.name') }} · {{ parse_url(config('storefront.url'), PHP_URL_HOST) }}</footer>
</article>
