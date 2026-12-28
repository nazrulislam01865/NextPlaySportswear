@php
    $uploadedArtworkCount = ($uploadedArtworkItems ?? collect())->sum(fn ($item) => count($item->artworkFiles()));
    $tabs = ['details' => 'Order Details', 'artwork' => 'Artwork ('.($reviewProofs->count() + $uploadedArtworkCount).')', 'documents' => 'Documents'];
    $tab = request()->query('tab');
    $tab = is_string($tab) && isset($tabs[$tab]) ? $tab : 'details';
    $pendingProof = $reviewProofs->firstWhere('status', \App\Models\ArtworkProof::PENDING);
    $pieces = (int) $order->items->sum('quantity');
    $placed = $order->placed_at ?? $order->created_at;
    $subtitle = new \Illuminate\Support\HtmlString(($placed ? 'Placed '.\App\Support\ViewerTime::render($placed, 'd M Y').' · ' : '').$pieces.' '.\Illuminate\Support\Str::plural('piece', $pieces));
    $address = (array) data_get($order->shipping_address, 'address', $order->shipping_address ?? []);
    $paymentGood = $order->payment_status === 'paid';
    $showOperationalStatus = $order->flowtrack_operational_status && !in_array($order->status, ['cancelled','refunded','delivered','completed'], true);
    $currentStage = match ($order->status) {
        'delivered', 'completed' => 4, 'partially_shipped', 'shipped' => 3, 'in_production' => 2,
        'design_review', 'proof_approval' => 1, 'on_hold', 'cancelled', 'refunded' => null,
        default => $pendingProof ? 1 : 0,
    };
    $stages = ['Order placed', 'Artwork approval', 'Production', 'Shipped', 'Delivered'];
    $symbol = match ($code = strtoupper($order->currency ?: 'USD')) {'USD' => '$', 'GBP' => '£', 'EUR' => '€', default => $code.' '};
    $money = static fn ($value) => $symbol.number_format((float) $value, 2);
@endphp
<x-storefront.account.page :seo="$seo" :account="$account" :navigation="$navigation" :title="$order->order_number" :subtitle="$subtitle" :ancestors="['My Orders' => route('account.orders.index')]">
    <x-slot:titleActions>
        <button type="button" class="np-order-number-copy" data-copy-order-number="{{ $order->order_number }}" aria-label="Copy order number" title="Copy order number"><x-storefront.account.icon name="copy" :size="18" /></button>
        <span class="sr-only" role="status" data-copy-order-status></span>
    </x-slot:titleActions>
    @if($pendingProof)
        <x-slot:actions><a class="acct-button acct-button--primary" href="{{ route('account.artwork.show', $pendingProof) }}">Review Artwork</a></x-slot:actions>
    @endif
    <x-slot:badges>
        <span class="np-od-pill" data-tone="order">{{ $showOperationalStatus ? (($order->flowtrack_operational_stage ?: 'Production').' · '.str($order->flowtrack_operational_status)->headline()) : $order->statusLabel() }}</span>
        <span class="np-od-pill" data-tone="{{ $paymentGood ? 'good' : 'neutral' }}">{{ $order->paymentStatusLabel() }}</span>
    </x-slot:badges>

    <div class="np-od">
        @if(session('checkout_payment_error'))
            <div class="acct-panel np-od-block" role="alert">{{ session('checkout_payment_error') }}
                @if($order->canPay())<a class="acct-button" href="{{ route('account.orders.pay', $order) }}">Pay for Order</a>@endif
                @error('payment_method')<p>{{ $message }}</p>@enderror
            </div>
        @endif
        <section aria-label="Order progress" class="acct-panel np-od-block">
            <h2>Order Progress</h2>
            @if($currentStage !== null)
                <ol class="np-od-progress">
                    @foreach($stages as $i => $label)
                        <li class="{{ $i < $currentStage ? 'is-complete' : ($i === $currentStage ? 'is-current' : '') }}" @if($i === $currentStage) aria-current="step" @endif>
                            <span aria-hidden="true">{{ $i < $currentStage ? '✓' : $i+1 }}</span>{{ $label }}
                        </li>
                    @endforeach
                </ol>
            @else
                <p>{{ $order->statusLabel() }}</p>
            @endif
            @if($order->flowtrack_operational_status)
                <details class="np-od-extra"><summary>Production progress</summary>
                    <p>{{ $order->flowtrack_operational_stage ?: 'Production' }} · {{ str($order->flowtrack_operational_status)->headline() }}</p>
                    @if($order->flowtrack_operational_progress !== null)
                        <progress max="100" value="{{ $order->flowtrack_operational_progress }}" aria-label="Production progress"></progress>
                    @endif
                    <p>Storefront order status: {{ $order->statusLabel() }}</p>
                </details>
            @endif
        </section>
        <div class="np-od-grid">
            <section class="acct-panel np-od-content">
                <nav class="np-od-tabs" aria-label="Order sections">
                    @foreach($tabs as $key => $label)
                        <a href="{{ route('account.orders.show', $key === 'details' ? [$order] : [$order, 'tab' => $key]) }}" @if($key === $tab) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </nav>
                <div class="np-od-block">
                    @if($tab === 'details')
                        <h2>Items</h2>
                        @forelse($order->items as $item)
                            @include('storefront.account.orders.partials.detail-item', ['item' => $item])
                        @empty
                            <p>No order items are available.</p>
                        @endforelse
                    @endif
                    @if($tab === 'details' || $tab === 'artwork')
                        <h2 class="np-od-proof-heading">Artwork Status</h2>
                        @if($pendingProof)
                            <p class="np-od-artwork-status-note">Artwork is ready for your review. Review the published version or request a revision before production.</p>
                        @endif
                        @forelse($reviewProofs as $proof)
                            <div class="np-od-proof">
                                <x-storefront.account.artwork.preview :proof="$proof" compact />
                                <div><strong>{{ $proof->design_name ?: $proof->orderItem?->product_name }}</strong>
                                    <small>Version {{ $proof->version }} · {{ \App\Support\ViewerTime::render($proof->created_at, 'j M') }}</small>
                                    <span class="np-od-pill" data-tone="{{ $proof->status === 'approved' ? 'good' : ($proof->status === 'pending_review' ? 'order' : 'neutral') }}">{{ $proof->status === 'pending_review' ? 'Artwork review' : $proof->statusLabel() }}</span>
                                </div>
                                <div class="np-od-proof-actions">
                                    <a class="acct-button {{ $proof->status === 'pending_review' ? 'acct-button--primary' : '' }}" href="{{ route('account.artwork.show', $proof) }}" aria-label="{{ $proof->status === 'pending_review' ? 'Review artwork' : 'View reviewed proof' }}: {{ $proof->design_name ?: $proof->orderItem?->product_name }}, version {{ $proof->version }}">{{ $proof->status === 'pending_review' ? 'Review Artwork' : 'View' }}</a>
                                    @if($proof->customerMayRequestRevision($order))
                                        <a class="acct-button" href="{{ route('account.artwork.changes', $proof) }}">Request Revision</a>
                                    @endif
                                </div>
                            </div>
                        @empty
                            @if($uploadedArtworkCount)
                                <div class="np-od-artwork-status-note np-od-artwork-waiting" role="status">
                                    <span class="np-od-pill" data-tone="neutral">Awaiting artwork review</span>
                                    <p><strong>No artwork proof has been sent for this order yet.</strong> Your original artwork is saved below. Once the design team sends it for review, Review Artwork and Request Revision will be available here.</p>
                                </div>
                            @else
                                <p>No artwork proof has been sent for this order yet. Once the design team sends your artwork for review, you can request a revision here.</p>
                            @endif
                        @endforelse
                        @if($uploadedArtworkCount)
                            <h2 class="np-od-proof-heading">Uploaded Artwork</h2>
                            <p>These are the original files provided with your invoice. Artwork approval is a separate step when the design team sends a proof for review.</p>
                            @foreach($uploadedArtworkItems as $artworkItem)
                                <div class="mt-3">
                                    <h3>{{ $artworkItem->product_name }}</h3>
                                    <x-shared.order-artwork-details :customization="(array) $artworkItem->customization" :files="$artworkItem->artworkFiles()" :order="$order" :item="$artworkItem" />
                                </div>
                            @endforeach
                        @endif
                    @endif
                    @if($tab === 'documents')
                        <h2>Documents &amp; Downloads</h2>
                        <div class="np-od-actions">
                            @unless($order->awaitingQuotePrice())<a class="acct-button" href="{{ route('account.orders.invoice', $order) }}">Secure Invoice</a>@endunless
                            @if($directInvoiceUrl ?? null)<a class="acct-button" href="{{ $directInvoiceUrl }}">Original Proforma Invoice</a>@endif
                            @foreach($order->creditNotes as $note)<a class="acct-button" href="{{ route('account.credit-notes.show', $note) }}">Credit Note {{ $note->credit_note_number }}</a>@endforeach
                            @if($order->downloads->isNotEmpty())<a class="acct-button" href="{{ route('account.downloads.index') }}">Order Downloads</a>@endif
                            @if($order->awaitingQuotePrice() && $order->downloads->isEmpty() && $order->creditNotes->isEmpty())<p>No documents are available yet.</p>@endif
                        </div>
                    @endif
                </div>
            </section>
            <aside class="np-od-rail">
                <section class="acct-panel np-od-block">
                    <h2>Payment Summary</h2>
                    @if($order->awaitingQuotePrice())
                        <p>Pending invoice. Sales will confirm the final amount before payment is requested.</p>
                    @else
                        <dl class="np-od-amounts">
                            <div><dt>Merchandise</dt><dd>{{ $money($order->subtotal) }}</dd></div>
                            @if($order->displayCustomizationTotal())<div><dt>Customization</dt><dd>{{ $money($order->displayCustomizationTotal()) }}</dd></div>@endif
                            <div><dt>Shipping</dt><dd>{{ $money($order->displayShippingTotal()) }}</dd></div>
                            @if((float)$order->discount_total || $order->coupon_code)<div><dt>Discount @if($order->coupon_code)({{ $order->coupon_code }})@endif</dt><dd>−{{ $money($order->discount_total) }}</dd></div>@endif
                            @if((float)$order->tax_total)<div><dt>Tax</dt><dd>{{ $money($order->tax_total) }}</dd></div>@endif
                            <div><dt>Total</dt><dd>{{ $money($order->grand_total) }}</dd></div>
                        </dl>
                    @endif
                    <span class="np-od-pill" data-tone="{{ $paymentGood ? 'good' : 'neutral' }}">{{ $order->paymentStatusLabel() }}</span>
                    @if($directInvoiceUrl ?? null)
                        <div class="np-od-actions mt-3">
                            <a class="acct-button {{ $paymentGood ? '' : 'acct-button--primary' }}" href="{{ $directInvoiceUrl }}">{{ $paymentGood ? 'View Proforma Invoice' : 'Review Invoice &amp; Pay Balance' }}</a>
                        </div>
                    @endif

                </section>
                <section class="acct-panel np-od-block"><h2>Delivery Address</h2>
                    @if($address)
                        <address>
                            @foreach([trim(($address['first_name'] ?? '').' '.($address['last_name'] ?? '')), $address['company_name'] ?? null, $address['address_line_1'] ?? null, $address['address_line_2'] ?? null, trim(implode(', ', array_filter([$address['city'] ?? null, $address['state'] ?? null])).' '.($address['postal_code'] ?? '')), $address['country'] ?? null] as $line)
                                @if(filled($line))<span>{{ $line }}</span>@endif
                            @endforeach
                        </address>
                    @else<p>No delivery address on file.</p>@endif
                </section>
                <section class="acct-panel np-od-block"><h2>Order Support</h2>
                    <div class="np-od-actions"><a class="acct-button" href="{{ route('contact') }}">Get Help</a>
                        @unless($order->awaitingQuotePrice())<a class="acct-button" href="{{ route('account.orders.invoice', $order) }}">Invoice</a>@endunless
                    </div>
                    <details class="np-od-extra"><summary>More order actions</summary>
                        <div class="np-od-actions">
                            @if($order->canPay())<a class="acct-button acct-button--primary" href="{{ route('account.orders.pay', $order) }}">Pay for Order</a>@endif
                            @if(!$order->direct_invoice_id && $order->payment_status === 'failed')<a class="acct-button" href="{{ route('account.orders.payment.retry', $order) }}">Retry Payment</a>@endif
                            <a class="acct-button" href="{{ route('account.orders.reorder', $order) }}">Order Again</a>
                            @if($order->canRequestChange())<a class="acct-button" href="{{ route('account.orders.change', $order) }}">Request Change</a>@endif
                            @if($order->canRequestCancellation())<a class="acct-button" href="{{ route('account.orders.cancel', $order) }}">Request Cancellation</a>@endif
                            @if($order->canRequestReturn())<a class="acct-button" href="{{ route('account.orders.returns.create', $order) }}">Start Return</a>@endif
                            @if($order->canRequestExchange())<a class="acct-button" href="{{ route('account.orders.exchanges.create', $order) }}">Start Exchange</a>@endif
                        </div>
                        <details class="np-od-extra"><summary>Delivery &amp; order activity</summary>
                            <div class="np-od-info"><p>Payment: {{ data_get($order->payment_method, 'label', 'Not selected') }}</p>
                                <p>Product shipping: {{ data_get($order->shipping_method, 'title', 'To be confirmed') }}</p>
                                <p>Estimated delivery: {{ $order->formattedEstimatedDelivery() ?: data_get($order->shipping_method,'eta','Updated after production') }}</p>
                                <p>Fulfillment: {{ $order->fulfillmentStatusLabel() }}</p>
                                @if($order->holiday_adjustment_applied)<p><strong>Holiday Adjusted</strong> · {{ $order->holiday_adjustment_reason }}</p>@endif
                                @if($order->shipments->isNotEmpty())
                                    <h2>Shipments</h2>
                                    <a href="{{ route('account.orders.shipments', $order) }}">View split shipment plan</a>
                                    @foreach($order->shipments as $shipment)<p><a href="{{ route('account.orders.shipments.show', [$order, $shipment]) }}">{{ $shipment->shipment_number }}</a> · {{ $shipment->carrier ?: 'Carrier pending' }} · {{ $shipment->tracking_number ?: 'Tracking pending' }} · {{ str($shipment->status)->headline() }}</p>@endforeach
                                @endif
                                <h2>Status Timeline</h2><x-storefront.account.orders.timeline :histories="$order->histories" />
                            </div>
                        </details>
                    </details>
                </section>
            </aside>
        </div>
    </div>
</x-storefront.account.page>
