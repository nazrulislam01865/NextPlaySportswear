@push('admin-page-styles')
    <link rel="stylesheet" href="{{ asset('css/admin-media-upload.css') }}?v=82af8084ad">
    <link rel="stylesheet" href="{{ asset('css/admin-order-studio.css') }}?v=20261228studio8">
@endpush
@push('admin-page-scripts')
    <script src="{{ asset('js/admin-order-studio.js') }}?v=20261228studio7"></script>
@endpush
<x-layouts.admin title="Orders" eyebrow="Operations" :compact-header="true" :commerce-form="true">
    @php
        $shipping = (array) data_get($order->shipping_address,'address',$order->shipping_address ?? []);
        $billing = (array) data_get($order->billing_address,'address',$order->billing_address ?? []);
        $orderItemsById = $order->items->keyBy('id');
        $canManageOrders = (bool) auth('admin')->user()?->canAdmin('orders.manage');
        $flowTrackResponse = $canManageOrders && is_array($order->flowtrack_response) ? $order->flowtrack_response : [];
        $source = $order->direct_invoice_id ? 'Direct sales' : (filled(data_get($order->information,'bulk_quote_id')) || in_array(data_get($order->information,'source'),['bulk_quote','guest_bulk_quote'],true) ? 'Bulk quote' : 'Website order');
        $money = fn($amount) => strtoupper($order->currency ?: 'USD').' '.number_format((float)$amount,2);
        $canApprove = $canManageOrders && $order->canApproveAfterPayment();
        $currentProofs = $currentArtworkProofs;
        $artworkApproved = $currentProofs->isNotEmpty()
            && $currentProofs->every(fn($proof) => $proof->status === 'approved')
            && (!$order->direct_invoice_id || $order->invoiceArtworksReady());
        $financeHold = $order->direct_invoice_id && $order->invoiceFinanceHold();
        $pending = $currentProofs->firstWhere('status', 'pending_review');
        $revision = $currentProofs->firstWhere('status', 'needs_revision');
        $uploadedCount = $order->items->sum(fn($item)=>count($item->artworkFiles()));
        $stage = match($order->status) {
            'delivered','completed'=>5, 'partially_shipped','shipped'=>4, 'in_production'=>3,
            'proof_approval','design_review'=>$artworkApproved ? 2 : 1,
            'cancelled','on_hold','refunded'=>null, default=>0,
        };
        $stageNames = ['Order placed','Design review','Artwork approved','Production','Shipped','Delivered'];
        $anchors = ['items'=>'Order items','artwork'=>'Artwork','order-artwork-conversation'=>'Conversation','shipping'=>'Delivery & shipments','payments'=>'Payments','requests'=>'Requests & files','history'=>'History','integrations'=>'Integration'];
        $allocated = $order->shipments->sum(fn($shipment)=>$shipment->items->sum('quantity'));
        $available = $order->items->sum(fn($item)=>max(0,$item->quantity-$item->cancelled_quantity))-$allocated;
        $isClosed = in_array($order->status,['cancelled','completed','delivered','refunded'],true);
        $canUploadArtwork = $canManageOrders && blank($order->flowtrack_job_id) && !in_array($order->status,['cancelled','completed','shipped','delivered','refunded'],true);
        $artworkService = app(\App\Services\Artwork\ArtworkProofService::class);
        $sourceOptions = $canUploadArtwork
            ? $order->items->mapWithKeys(fn($line)=>[$line->id=>$artworkService->savedArtworkAvailability($order,$line)])
            : collect();
        $publishable = $order->items->filter(fn($line)=>$canUploadArtwork&&($sourceOptions->get($line->id)['can_publish']??false));
        $missing = $publishable->reject(fn($line)=>$currentProofs->contains('order_item_id',$line->id));
        $revisionItem = $revision ? $publishable->firstWhere('id',$revision->order_item_id) : null;
        $firstUploadItem = $revisionItem ?? $missing->first(fn($line)=>$sourceOptions->get($line->id)['available']??false)
            ?? $missing->first(fn($line)=>$line->artworkFiles()!==[]) ?? $missing->first()
            ?? $publishable->first() ?? $order->items->first(fn($line)=>$line->artworkFiles()!==[]) ?? $order->items->first();
        $firstCurrentProof = $currentProofs->where('order_item_id',$firstUploadItem?->id)->sortByDesc('version')->first();
        $firstMissing = $firstUploadItem && !$firstCurrentProof;
        $firstSource = $sourceOptions->get($firstUploadItem?->id, ['available'=>false,'message'=>null,'files'=>[]]);
        $firstCanPublish = $canUploadArtwork && ($firstSource['can_publish']??!($firstSource['publication_blocked']??false));
        $firstHasOriginal = $firstUploadItem && $firstUploadItem->artworkFiles()!==[];
        $stageIcons=['file','palette','check','package','truck','check'];
        $nextIcon = $isClosed ? 'clock' : (($financeHold || $financial===null || $order->payment_status!=='paid')?'dollar':($pending?'clock':(in_array($order->status,['in_production','partially_shipped','shipped'],true)?'truck':'palette')));
    @endphp
    <div class="np-commerce-form np-order-studio" data-order-studio>
        <div class="np-os-top">
            <div class="np-os-top-copy">
                <h1>{{ $order->order_number }}</h1>
                <div class="np-os-meta"><span>Placed {{ \App\Support\ViewerTime::render($order->placed_at,'d M Y, H:i') }}</span><i aria-hidden="true"></i><span>{{ $source }} @if($order->direct_invoice_id && filled(data_get($order->information,'order_type')))· {{ data_get($order->information,'order_type') }} @endif</span><i aria-hidden="true"></i><span>{{ $order->customer_name }}</span><i aria-hidden="true"></i><span>{{ $order->total_quantity }} items · {{ $order->currency }}</span></div>
                <div class="np-os-status-row"><x-storefront.account.orders.status-pill :status="$order->status" /><x-storefront.account.orders.status-pill :status="$order->payment_status" /><x-storefront.account.orders.status-pill :status="$order->fulfillment_status" /></div>
            </div>
            <div class="np-os-actions">
                <details class="np-os-download-menu"><summary class="btn btn-white"><x-admin.dashboard-icon name="download" :size="16" /> Download order</summary><div>
                    <a href="{{ route('admin.orders.export-pdf',$order) }}"><x-admin.dashboard-icon name="file" :size="16" /> Download order PDF</a>
                    <a href="{{ route('admin.orders.export-items',$order) }}"><x-admin.dashboard-icon name="download" :size="16" /> Export item data (CSV)</a>
                    <button type="button" data-studio-print>Print order details</button>
                </div></details>
                @if($canManageOrders)<button type="button" class="btn btn-navy" data-studio-open="update-order"><x-admin.dashboard-icon name="settings" :size="16" /> Update order</button>@endif
            </div>
        </div>
        <section class="np-os-workflow">
            <div class="np-os-workflow-head"><h2>Order progress</h2><span>{{ $stage === null ? $order->statusLabel() : ($stage===5?'Delivery completed':'Current stage: '.$stageNames[$stage]) }}</span></div>
            <ol class="np-os-stages" aria-label="Order stages">
                @foreach($stageNames as $i=>$name)
                    <li @class(['is-complete'=>$stage!==null && ($i<$stage || $stage===5),'is-active'=>$stage===$i && $stage!==5]) @if($stage===$i) aria-current="step" @endif>
                        <span class="np-os-stage-circle"><x-admin.dashboard-icon :name="$stage!==null&&($i<$stage||$stage===5)?'check':$stageIcons[$i]" :size="17" /></span><strong>{{ $name }}</strong>
                    </li>
                @endforeach
            </ol>
            @if($order->flowtrack_operational_status && !$isClosed && $order->status !== 'on_hold')
                <p class="np-os-muted">{{ $order->flowtrack_operational_stage ?: 'Operations' }} · {{ str($order->flowtrack_operational_status)->headline() }} @if($order->flowtrack_operational_progress!==null)· {{ $order->flowtrack_operational_progress }}%@endif</p>
            @endif
        </section>
        <section class="np-os-next">
            <div class="np-os-next-copy"><span class="np-os-next-icon"><x-admin.dashboard-icon :name="$nextIcon" :size="23" /></span><div>
                @if($isClosed)<strong>{{ $order->statusLabel() }}</strong><p>Review activity and any outstanding payment or shipment requirements.</p>
                @elseif($financeHold || $financial === null)<strong>Financial review required</strong><p>Resolve the outstanding finance hold before production or shipment.</p>
                @elseif($order->payment_status!=='paid')<strong>Payment pending</strong><p>Review confirmed receipts and the outstanding balance before proceeding.</p>
                @elseif($canApprove)<strong>Payment confirmed</strong><p>Approve this paid order to begin design review.</p>
                @elseif($revision)<strong>Artwork revision required</strong><p>Review the client feedback and upload revised artwork through its source workflow.</p>
                @elseif($pending && !$firstMissing)<strong>Waiting for customer approval</strong><p>The latest artwork has been sent for review. Production remains on hold.</p>
                @elseif(in_array($order->status,['in_production','partially_shipped','shipped'],true))<strong>Production in progress</strong><p>Prepare shipment after the production and quality checks are complete.</p>
                @elseif($artworkApproved)<strong>Artwork approved</strong><p>Start production when the specifications and other requirements are confirmed.</p>
                @elseif($firstHasOriginal)<strong>Artwork uploaded – review required</strong><p>{{ $firstSource['available']?'Review the existing uploaded artwork and send it to the customer for approval. No re-upload is needed.':($firstSource['message']?:'The original artwork is already uploaded. Prepare an eligible version for customer review.') }}</p>
                @else<strong>Artwork required</strong><p>Upload artwork and send it to the customer for approval.</p>@endif
            </div></div>
            @if($isClosed)<a class="btn btn-red" href="#history">View history</a>
            @elseif($financeHold || $financial===null || $order->payment_status!=='paid')<a class="btn btn-red" href="#payments">View payments</a>
            @elseif($canApprove)<button class="btn btn-red" type="button" data-studio-open="approve-order">Approve order</button>
            @elseif(in_array($order->status,['in_production','partially_shipped','shipped'],true))
                @if($canManageOrders && $available>0)<button class="btn btn-red" type="button" data-studio-open="create-shipment"><x-admin.dashboard-icon name="plus" :size="16" /> Create shipment</button>@else<a class="btn btn-red" href="#shipping">View shipments</a>@endif
            @elseif($artworkApproved && $canManageOrders)<button class="btn btn-red" type="button" data-studio-open="update-order">Update order</button>
            @elseif($firstCanPublish && $firstUploadItem && (!$pending || $firstMissing))<button class="btn btn-red" type="button" data-studio-open="upload-artwork-{{ $firstUploadItem->id }}"><x-admin.dashboard-icon name="download" :size="16" /> {{ $firstCurrentProof?'Upload revised artwork':($firstHasOriginal?'Review uploaded artwork':'Upload artwork') }}</button>
            @else<a class="btn btn-red" href="{{ $revision ? '#order-artwork-conversation' : '#order-artwork-proofs' }}">{{ $revision ? 'Review feedback' : ($pending ? 'View artwork' : 'Review artwork') }}</a>@endif
        </section>
        <div class="np-os-anchor-wrap"><nav class="np-os-anchors" aria-label="Order detail sections">@foreach($anchors as $key=>$label)@if($key!=='integrations'||$hasFlowTrackSync)<a href="#{{ $key==='artwork'?'order-artwork-proofs':$key }}" @if($loop->first) class="is-active" aria-current="location" @endif>{{ $label }}</a>@endif @endforeach</nav></div>
        <div class="np-os-layout">
            <div class="np-os-main">
                <section class="np-os-card" id="items">
                    <x-admin.orders.studio-heading title="Order items" icon="package" :subtitle="$order->items->count().' '.\Illuminate\Support\Str::plural('product',$order->items->count()).' · '.$order->total_quantity.' pieces'">
                        <x-slot:actions><strong>{{ $money($order->subtotal) }}</strong></x-slot:actions>
                    </x-admin.orders.studio-heading>
                    <div class="np-os-card-body np-os-item-stack">
                        @foreach($order->items as $item)<x-admin.orders.item-details :item="$item" :order="$order" />@endforeach
                    </div>
                </section>
                @include('admin.orders.partials.artwork-proofs',['studio'=>true])
                <section class="np-os-card" id="shipping">
                    <x-admin.orders.studio-heading title="Delivery & shipments" icon="truck" subtitle="Delivery details, package allocation and tracking">
                        <x-slot:actions>@if($canManageOrders)<button type="button" class="btn btn-white" data-studio-open="create-shipment" @disabled($available<=0||$isClosed)><x-admin.dashboard-icon name="plus" :size="16" /> Create shipment</button>@endif</x-slot:actions>
                    </x-admin.orders.studio-heading>
                    <div class="np-os-card-body">
                        <div class="np-os-cols2">
                            <div class="np-os-soft">
                                <h3>Shipping address</h3>
                                <address>
                                    <strong>{{ trim(($shipping['first_name']??'').' '.($shipping['last_name']??'')) ?: $order->customer_name }}</strong>
                                    @foreach([$shipping['company_name']??null,$shipping['address_line_1']??'Address not provided',$shipping['address_line_2']??null,collect([$shipping['city']??null,$shipping['state']??null,$shipping['postal_code']??null])->filter()->join(', '),$shipping['country']??null] as $line)@if(filled($line))<span>{{ $line }}</span>@endif @endforeach
                                </address>
                                <x-admin.remote-area-flag :remote="$order->is_remote_area" class="mt-2" />
                            </div>
                            <div class="np-os-soft">
                                <h3>Billing &amp; delivery</h3>
                                <dl class="np-os-delivery-list">
                                    <div><dt>Billing address</dt><dd>{{ data_get($order->billing_address,'same_as_shipping')?'Same as shipping address':(trim(($billing['address_line_1']??'').' '.($billing['city']??''))?:'Not provided') }}</dd></div>
                                    <div><dt>Product shipping</dt><dd>{{ data_get($order->shipping_method,'title',data_get($order->shipping_method,'label',data_get($order->shipping_method,'name','Not selected'))) }}</dd></div>
                                    <div><dt>Delivery estimate</dt><dd>{{ $order->formattedEstimatedDelivery() ?: data_get($order->shipping_method,'eta','Not available') }}</dd></div>
                                    <div><dt>Payment choice</dt><dd>{{ data_get($order->payment_method,'label',data_get($order->payment_method,'name',str(data_get($order->payment_method,'method','pending'))->headline())) }}</dd></div>
                                </dl>
                                @if($order->customer_note)<p class="whitespace-pre-wrap break-words"><b>Customer note:</b> {{ $order->customer_note }}</p>@endif
                            </div>
                        </div>
                        <div class="np-os-section-gap"><div class="np-os-subhead"><h3>Shipments</h3><span>{{ $allocated }} of {{ $order->total_quantity }} pcs allocated · {{ max(0,$available) }} remaining</span></div><div class="np-os-stack">
                    @forelse($order->shipments as $shipment)
                        <div class="np-os-proof-card">
                            <div class="np-os-row"><div><strong>{{ $shipment->shipment_number }}</strong><p class="np-os-muted">{{ collect([$shipment->carrier,$shipment->service])->filter()->join(' · ') ?: 'Carrier not set' }}</p></div><x-storefront.account.orders.status-pill :status="$shipment->status" /></div>
                            <dl class="np-os-spec-grid">
                                <div><dt>Tracking number</dt><dd>{{ $shipment->tracking_number ?: '—' }}</dd></div>
                                <div><dt>Estimated delivery</dt><dd>{{ \App\Support\ViewerTime::render($shipment->estimated_delivery_at,'d M Y, H:i') ?: '—' }}</dd></div>
                                <div><dt>Items in package</dt><dd>@foreach($shipment->items as $allocation)<p>{{ $allocation->quantity }} × {{ $allocation->orderItem?->sku ?: $allocation->orderItem?->product_name }}</p>@endforeach</dd></div>
                                <div><dt>Shipment note</dt><dd>{{ $shipment->notes ?: '—' }}</dd></div>
                            </dl>
                            @if($shipment->tracking_url && preg_match('/^https?:\/\//i',$shipment->tracking_url))<p>Tracking URL: <a href="{{ $shipment->tracking_url }}" target="_blank" rel="noopener noreferrer">{{ $shipment->tracking_url }}</a></p>@endif
                            @if($canManageOrders)
                                <div class="np-os-actions"><button class="btn btn-white" type="button" data-studio-open="edit-shipment-{{ $shipment->id }}">Edit shipment</button></div>
                                <x-admin.orders.studio-drawer :id="'edit-shipment-'.$shipment->id" title="Edit shipment" :subtitle="$order->order_number.' · Package allocation'" :form-id="'edit-shipment-form-'.$shipment->id" submit="Save shipment" :auto-open="$errors->any()&&old('studio_form')==='edit-shipment-'.$shipment->id">
                                    <form id="edit-shipment-form-{{ $shipment->id }}" method="POST" action="{{ route('admin.orders.shipments.update',[$order,$shipment]) }}" class="np-os-form">@csrf @method('PATCH')
                                        <input type="hidden" name="studio_form" value="edit-shipment-{{ $shipment->id }}">
                                        <label><span class="admin-label">Shipment status</span><select class="admin-input" name="status">@foreach(collect($shipmentStatuses)->only(config('commerce.shipment_status_transitions.'.$shipment->status,[$shipment->status])) as $key=>$label)<option value="{{ $key }}" @selected($shipment->status===$key)>{{ $label }}</option>@endforeach</select>@error('status')<p class="text-red-700">{{ $message }}</p>@enderror</label>
                                        <div class="np-os-cols2"><label><span class="admin-label">Carrier</span><input class="admin-input" name="carrier" value="{{ $shipment->carrier }}" maxlength="100"></label><label><span class="admin-label">Service</span><input class="admin-input" name="service" value="{{ $shipment->service }}" maxlength="120"></label></div>
                                        <label><span class="admin-label">Tracking number</span><input class="admin-input" name="tracking_number" value="{{ $shipment->tracking_number }}" maxlength="190"></label>
                                        <label><span class="admin-label">Tracking URL</span><input class="admin-input" type="url" name="tracking_url" value="{{ $shipment->tracking_url }}" maxlength="2048"></label>
                                        <label><span class="admin-label">Estimated delivery</span><input class="admin-input" type="datetime-local" data-np-utc-input name="estimated_delivery_at" value="{{ $shipment->estimated_delivery_at?->format('Y-m-d\TH:i') }}"></label>
                                        <div class="np-os-soft"><h3>Items in this package</h3>@foreach($shipment->items as $allocation)<p>{{ $allocation->quantity }} × {{ $allocation->orderItem?->product_name }}</p>@endforeach</div>
                                        <label><span class="admin-label">Shipment note</span><textarea class="admin-textarea" name="notes" maxlength="3000">{{ $shipment->notes }}</textarea></label>
                                        <x-admin.orders.studio-notice>Shipment status and tracking must reflect actual packages. Existing package allocations are preserved.</x-admin.orders.studio-notice>
                                    </form>
                                </x-admin.orders.studio-drawer>
                            @endif
                        </div>
                    @empty
                        <x-admin.orders.studio-empty icon="truck" title="No shipments yet" description="Create a package when it is ready to be prepared or shipped." />
                    @endforelse

                        </div></div>
                    </div>
                </section>
                <section class="np-os-card" id="payments">
                    <x-admin.orders.studio-heading title="Payment transactions" icon="dollar" subtitle="Only payment provider references and safe metadata are shown"><x-slot:actions><x-storefront.account.orders.status-pill :status="$order->payment_status" /></x-slot:actions></x-admin.orders.studio-heading>
                    <div class="np-os-card-body np-os-stack">
                        @forelse($order->payments as $payment)
                            <div class="np-os-payment">
                                <div class="np-os-row"><div class="np-os-flex"><span class="np-os-file-icon"><x-storefront.account.icon name="payment" :size="20" /></span><div><strong>{{ str($payment->provider)->headline() }}</strong><p class="np-os-muted">{{ \App\Support\ViewerTime::render($payment->attempted_at,'d M Y, H:i') }}</p></div></div><div class="np-os-payment-amount"><strong>{{ $payment->currency }} {{ number_format((float)$payment->amount,2) }}</strong><x-storefront.account.orders.status-pill :status="$payment->status" /></div></div>
                                <div class="np-os-line"></div>
                                <div class="np-os-row"><div class="min-w-0"><span class="np-os-muted">Provider reference</span><div class="np-os-code" id="payment-reference-{{ $payment->id }}">{{ $payment->provider_reference ?: 'No provider reference' }}</div></div>@if($payment->provider_reference)<button class="btn btn-white" type="button" data-studio-copy="payment-reference-{{ $payment->id }}">Copy reference</button>@endif</div>
                                @if($payment->failure_message)<p class="text-red-700">{{ $payment->failure_message }}</p>@endif
                            </div>
                        @empty<x-admin.orders.studio-empty title="No payment attempts recorded" icon="dollar" />@endforelse
                        <x-admin.orders.studio-notice>Payment status is read-only. Only a verified provider event can update payments or refunds. Raw card details are never stored.</x-admin.orders.studio-notice>
                    </div>
                </section>
                <section class="np-os-card" id="requests">
                    <x-admin.orders.studio-heading title="Change requests & private downloads" icon="file" subtitle="Review customer requests and manage secure order files"><x-slot:actions>@if($canManageOrders)<button type="button" class="btn btn-white" data-studio-open="add-private-file"><x-admin.dashboard-icon name="download" :size="16" /> Add private file</button>@endif</x-slot:actions></x-admin.orders.studio-heading>
                    <div class="np-os-card-body">
                        <div class="np-os-subhead"><h3>Cancellation &amp; change requests</h3><span class="np-os-tag">{{ $order->changeRequests->count() ?: 'None' }}</span></div>
                        <div class="np-os-stack">                    @forelse($order->changeRequests as $change)
                            <div class="np-os-proof-card">
                                <div class="np-os-row"><div><strong>{{ str($change->type)->headline() }} · {{ $change->request_number }}</strong><p class="np-os-muted">{{ str($change->reason_code)->headline() }} · {{ $change->scope==='entire_order'?'Entire order':'Selected items' }}</p></div><x-storefront.account.orders.status-pill :status="$change->status" /></div>
                                @if($change->reason)<p class="whitespace-pre-wrap break-words">{{ $change->reason }}</p>@endif
                                <p class="np-os-muted">{{ \App\Support\ViewerTime::render($change->created_at,'d M Y, H:i') }}</p>
                                @foreach((array)data_get($change->requested_changes,'items',[]) as $requestedItem)
                                    @if($sourceItem=$orderItemsById->get((int)data_get($requestedItem,'id')))<span>{{ $sourceItem->product_name }} × {{ data_get($requestedItem,'quantity',0) }}</span>@endif
                                @endforeach
                                @if($change->admin_note)<p><strong>Resolution:</strong> {{ $change->admin_note }}</p>@endif
                                @if($canManageOrders)
                                    <div class="np-os-actions"><button class="btn btn-white" type="button" data-studio-open="review-request-{{ $change->id }}">Review request</button></div>
                                    <x-admin.orders.studio-drawer :id="'review-request-'.$change->id" :title="'Review '.str($change->type)->headline()" :subtitle="$order->order_number" :form-id="'review-request-form-'.$change->id" submit="Save decision" :auto-open="$errors->any()&&old('studio_form')==='review-request-'.$change->id">
                                        <form id="review-request-form-{{ $change->id }}" method="POST" action="{{ route('admin.orders.requests.update',[$order,$change]) }}" class="np-os-form">@csrf @method('PATCH')
                                            <input type="hidden" name="studio_form" value="review-request-{{ $change->id }}">
                                            <div class="np-os-soft"><span class="np-os-muted">Customer message</span><p class="whitespace-pre-wrap break-words">{{ $change->reason ?: 'No message provided.' }}</p></div>
                                            <label><span class="admin-label">Decision</span><select class="admin-input" name="status">@foreach(config('commerce.change_request_statuses',[]) as $key=>$label)<option value="{{ $key }}" @selected(old('status',$change->status)===$key)>{{ $label }}</option>@endforeach</select>@error('status')<p class="text-red-700">{{ $message }}</p>@enderror</label>
                                            <label><span class="admin-label">Resolution note</span><textarea class="admin-textarea" name="admin_note" maxlength="3000">{{ old('admin_note',$change->admin_note) }}</textarea>@error('admin_note')<p class="text-red-700">{{ $message }}</p>@enderror</label>
                                            <x-admin.orders.studio-notice>{{ $change->type==='cancel'?'Set to Completed only after cancellation has been operationally handled. Paid orders may still require a separate refund.':'Approved changes are recorded for operational follow-up; original checkout snapshots remain immutable.' }}</x-admin.orders.studio-notice>
                                        </form>
                                    </x-admin.orders.studio-drawer>
                                @endif
                            </div>
                    @empty
                        <x-admin.orders.studio-empty title="No cancellation or change requests" description="Incoming customer requests will appear here." />
                    @endforelse

                    @foreach($order->returnRequests as $return)
                        <a href="{{ route('admin.returns.show', $return) }}" class="rounded-2xl border border-slate-200 p-4 hover:bg-slate-50">
                            <div class="flex justify-between gap-3"><div><p class="font-black">{{ str($return->type)->headline() }} · {{ $return->return_number }}</p><p class="mt-1 text-sm text-slate-500">{{ str($return->reason_code)->headline() }}</p></div><x-storefront.account.orders.status-pill :status="$return->status" /></div>
                        </a>
                    @endforeach</div>
                        <div class="np-os-line"></div>
                        <div class="np-os-subhead"><h3>Private order downloads</h3><span>{{ $order->downloads->count() }} {{ \Illuminate\Support\Str::plural('file',$order->downloads->count()) }}</span></div>
                        <div class="np-os-stack">                    @forelse($order->downloads as $download)
                        <div class="np-os-proof-card">
                            <div class="np-os-row"><div><p class="font-black">{{ $download->title }}</p><p class="text-sm text-slate-500">{{ $download->original_name }} · {{ number_format(($download->file_size ?? 0) / 1024, 1) }} KB · {{ $download->download_count }} downloads</p></div>
                            @if($canManageOrders)<form method="POST" action="{{ route('admin.orders.downloads.destroy', [$order, $download]) }}" onsubmit="return window.confirm('Remove this private download?')">@csrf @method('DELETE')<button class="btn btn-white" type="submit">Remove</button></form>@endif</div>
                            <dl class="np-os-spec-grid"><div><dt>Download limit</dt><dd>{{ $download->download_limit ?: 'Unlimited' }}</dd></div><div><dt>Expires</dt><dd>{{ \App\Support\ViewerTime::render($download->expires_at,'d M Y, H:i') ?: 'No expiry' }}</dd></div></dl>
                            @if($download->license_note)<p>{{ $download->license_note }}</p>@endif
                        </div>
                    @empty
                        <x-admin.orders.studio-empty title="No private files attached" description="Upload secure order files such as final artwork or documents." />
                    @endforelse
</div>
                    </div>
                </section>
                <section class="np-os-card" id="history">
                    <x-admin.orders.studio-heading title="Status history" icon="clock" subtitle="Order, artwork, shipment and administration activity"><x-slot:actions><span class="np-os-muted">{{ $order->histories->count() }} events</span></x-slot:actions></x-admin.orders.studio-heading>
                    <div class="np-os-card-body np-os-timeline">
                        @forelse($order->histories as $history)
                            <div class="np-os-event"><span class="np-os-event-dot"></span><div><time>{{ \App\Support\ViewerTime::render($history->occurred_at,'d M Y, H:i') }}</time><strong>{{ $history->title }}</strong>@if($history->description)<p>{{ $history->description }}</p>@endif</div></div>
                        @empty<p class="np-os-muted">No status activity has been recorded yet.</p>@endforelse
                    </div>
                </section>
                @if($hasFlowTrackSync)
                <section class="np-os-card" id="integrations">
                    <x-admin.orders.studio-heading title="FlowTrack order sync" icon="settings" subtitle="Persistent delivery state and diagnostics"><x-slot:actions><x-admin.status-pill :status="config('flowtrack.enabled')?($order->flowtrack_sync_status?:'pending'):'disabled'" /></x-slot:actions></x-admin.orders.studio-heading>
                    <div class="np-os-card-body">
                        <div class="np-os-row"><div><strong>{{ config('flowtrack.enabled')?'FlowTrack connection enabled':'FlowTrack sync disabled' }}</strong><p class="np-os-muted">{{ config('flowtrack.enabled')?'Retry uses the existing order reference.':'Recorded delivery state is preserved below.' }}</p></div>
                            @if($canManageOrders&&config('flowtrack.enabled')&&!$isClosed&&!$financeHold&&(!$order->direct_invoice_id||$order->payment_status==='paid'))<form action="{{ route('admin.orders.retry-sync',$order) }}" method="POST">@csrf<button type="submit" class="btn btn-white" @disabled($order->flowtrack_sync_status==='syncing')><x-storefront.account.icon name="refresh" :size="16" /> Retry order sync</button></form>@endif
                        </div>
                        <dl class="np-os-cols2 np-os-section-gap np-os-integration-data">
                            @foreach(['Sync status'=>($order->flowtrack_sync_status?:'Pending'),'Sync attempts'=>number_format((int)$order->flowtrack_sync_attempts),'FlowTrack order number'=>$order->flowtrack_order_number,'FlowTrack order ID'=>$order->flowtrack_order_id,'Last attempt'=>\App\Support\ViewerTime::render($order->flowtrack_last_attempt_at,'d M Y, H:i'),'Synced at'=>\App\Support\ViewerTime::render($order->flowtrack_synced_at,'d M Y, H:i')] as $label=>$value)<div class="np-os-soft"><dt>{{ $label }}</dt><dd>{{ filled($value) ? $value : '—' }}</dd></div>@endforeach
                            @if($order->flowtrack_job_id)<div class="np-os-soft"><dt>FlowTrack job ID</dt><dd>{{ $order->flowtrack_job_id }}</dd></div>@endif
                            <div class="np-os-soft np-os-wide"><dt>Last sync error</dt><dd class="break-words">{{ $order->flowtrack_sync_error ?: 'No sync error' }}</dd></div>
                        </dl>
                        <div class="np-os-section-gap"><x-admin.orders.studio-notice>Retry uses the same idempotency reference. Failures remain visible and do not affect the stored customer order.</x-admin.orders.studio-notice></div>
                        @if($flowTrackResponse!==[])<details class="np-os-section-gap"><summary>Technical response</summary><pre class="admin-code-block">{{ json_encode($flowTrackResponse,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) }}</pre></details>@endif
                    </div>
                </section>
                @endif
            </div>
            <aside class="np-os-rail">
                <section class="np-os-card">
                    <x-admin.orders.studio-heading title="Order summary"><x-slot:actions><x-storefront.account.orders.status-pill :status="$order->payment_status" /></x-slot:actions></x-admin.orders.studio-heading>
                    <div class="np-os-card-body np-os-compact">
                        <div class="np-os-grand"><div><span>Grand total</span><strong>{{ $money($order->grand_total) }}</strong></div><span>{{ $order->currency }}</span></div>
                        <dl class="np-os-totals">
                            @foreach(['Merchandise subtotal'=>$order->subtotal,'Customisation charges'=>$order->displayCustomizationTotal(),'Discount'=>-$order->discount_total,'Shipping charges'=>$order->displayShippingTotal(),...($order->direct_invoice_id&&$order->rural_surcharge_total>0?['Additional delivery fee'=>$order->rural_surcharge_total]:[]),'Tax'=>$order->tax_total] as $label=>$amount)<div><dt>{{ $label }}</dt><dd>{{ $money($amount) }}</dd></div>@endforeach
                        </dl>
                        <div class="np-os-line"></div>
                        <dl class="np-os-totals">
                            @if(($financial['collection_status']??null)==='legacy_unverified')<div class="np-os-price-strong"><dt>Payment received</dt><dd>Not verified</dd></div><div><dt>Outstanding balance</dt><dd>Not available</dd></div>
                            @elseif($financial!==null)
                                <div class="np-os-price-strong"><dt>Payment received</dt><dd>{{ $money(\App\Payments\Money::fromMinor($financial['gross_captured_minor'],$order->currency)) }}</dd></div>
                                @if($financial['confirmed_refunded_minor']>0)<div><dt>Refunded</dt><dd>{{ $money(\App\Payments\Money::fromMinor($financial['confirmed_refunded_minor'],$order->currency)) }}</dd></div>@endif
                                <div><dt>Outstanding balance</dt><dd>{{ $money(\App\Payments\Money::fromMinor($financial['outstanding_minor'],$order->currency)) }}</dd></div>
                            @else<div><dt>Financial information</dt><dd>Review required</dd></div>@endif
                        </dl>
                        @if($financial['legacy_unverified_receipts']??false)<p class="np-os-muted">Historical payment record; receipt details are not verified.</p>@endif
                        <div class="np-os-summary-status"><div class="np-os-row"><span>Order status</span><x-storefront.account.orders.status-pill :status="$order->status" /></div><div class="np-os-row"><span>Fulfillment</span><x-storefront.account.orders.status-pill :status="$order->fulfillment_status" /></div></div>
                        @if($order->direct_invoice_id&&auth('admin')->user()?->canAdmin('direct_invoices.view'))<a class="btn btn-white w-full" href="{{ route('admin.direct-invoices.show',$order->direct_invoice_id) }}">View source invoice · {{ data_get($order->information,'invoice_number','Invoice') }}</a>@endif
                        @if($canManageOrders)<div class="np-os-state-actions"><button class="btn btn-navy" type="button" data-studio-open="update-order"><x-admin.dashboard-icon name="settings" :size="16" /> Update order</button><button class="btn btn-white" type="button" data-studio-open="forward-order"><x-storefront.account.icon name="message" :size="16" /> Forward for confirmation</button></div>@endif
                    </div>
                </section>
                <section class="np-os-card">
                    <x-admin.orders.studio-heading title="Customer" />
                    <div class="np-os-card-body np-os-compact">
                        <div class="np-os-customer"><span class="np-os-customer-avatar">{{ str($order->customer_name)->explode(' ')->take(2)->map(fn($word)=>str($word)->substr(0,1)->upper())->implode('') }}</span><div><strong>{{ $order->customer_name }}</strong><p>{{ $shipping['company_name']??data_get($order->information,'company') }}</p></div></div>
                        <div class="np-os-customer-info"><div><x-storefront.account.icon name="message" :size="16" /><span>{{ $order->customer_email }}</span></div><div><x-storefront.account.icon name="support" :size="16" /><span>{{ $order->customer_phone ?: 'No phone supplied' }}</span></div><div><x-storefront.account.icon name="location" :size="16" /><span>{{ collect([$shipping['city']??null,$shipping['state']??null,$shipping['country']??null])->filter()->join(' · ') ?: 'No location supplied' }}</span></div></div>
                        <div class="np-os-line"></div>
                        <a class="np-os-ghost" href="#shipping"><x-storefront.account.icon name="location" :size="16" /> View delivery address</a>
                    </div>
                </section>
                <section class="np-os-card">
                    <x-admin.orders.studio-heading title="Internal notes"><x-slot:actions>@if($canManageOrders)<button class="np-os-ghost" type="button" data-studio-open="internal-note"><x-admin.dashboard-icon name="plus" :size="16" /> {{ $order->admin_note?'Edit note':'Add note' }}</button>@endif</x-slot:actions></x-admin.orders.studio-heading>
                    <div class="np-os-card-body np-os-compact"><p class="whitespace-pre-wrap break-words">{{ $order->admin_note ?: 'No internal notes yet.' }}</p></div>
                </section>
            </aside>
        </div>
        @if($canManageOrders)
<x-admin.orders.studio-drawer id="internal-note" :title="$order->admin_note?'Edit internal note':'Add internal note'" subtitle="Visible to the admin team only." form-id="studio-internal-note-form" submit="Save note" :auto-open="$errors->has('admin_note') && old('studio_form')!=='update-order'">
    <form id="studio-internal-note-form" class="np-os-form" method="POST" action="{{ route('admin.orders.note.update',$order) }}">@csrf @method('PATCH')
        <label><span class="admin-label">Internal note</span><textarea class="admin-textarea" name="admin_note" rows="5" maxlength="3000">{{ old('admin_note',$order->admin_note) }}</textarea>@error('admin_note')<p class="text-red-700" role="alert">{{ $message }}</p>@enderror</label>
    </form>
</x-admin.orders.studio-drawer>
<x-admin.orders.studio-drawer id="update-order" title="Update order" :subtitle="$order->order_number.' · Changes are logged in status history.'" form-id="studio-update-order-form" submit="Save changes" :auto-open="$errors->any() && old('studio_form')==='update-order'">
            <form method="POST" id="studio-update-order-form" action="{{ route('admin.orders.update', $order) }}" class="np-os-form">
                @csrf @method('PATCH')
                <input type="hidden" name="studio_form" value="update-order">
                <label class="np-os-field"><span class="admin-label">Order status</span><select class="admin-input" name="status">@foreach($orderStatuses as $key => $label)<option value="{{ $key }}" @selected(old('status',$order->status)===$key)>{{ $label }}</option>@endforeach</select>@error('status')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror</label>
                <div class="np-os-soft"><span class="admin-label">Payment status (read only)</span><div class="mt-2"><x-storefront.account.orders.status-pill :status="$order->payment_status" /></div><p class="mt-2 text-xs leading-5 text-slate-500">Updated only by verified payment processing. Administrators cannot change payments or refunds.</p></div>
                <label class="np-os-field"><span class="admin-label">Fulfillment status</span><select class="admin-input" name="fulfillment_status">@foreach($fulfillmentStatuses as $key => $label)<option value="{{ $key }}" @selected(old('fulfillment_status',$order->fulfillment_status)===$key)>{{ $label }}</option>@endforeach</select>@error('fulfillment_status')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror</label>
                <label class="np-os-field"><span class="admin-label">Internal note</span><textarea class="admin-textarea" name="admin_note">{{ old('admin_note', $order->admin_note) }}</textarea>@error('admin_note')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror</label>
                <x-admin.orders.studio-notice>Required artwork and other order requirements must be approved before production. Shipment and fulfillment should reflect actual packages.</x-admin.orders.studio-notice>
            </form>


</x-admin.orders.studio-drawer><x-admin.orders.studio-drawer id="create-shipment" title="Create shipment" :subtitle="$order->order_number.' · Package allocation'" form-id="studio-create-shipment-form" submit="Create shipment" :auto-open="$errors->any() && old('studio_form')==='create-shipment'">
            <form method="POST" id="studio-create-shipment-form" action="{{ route('admin.orders.shipments.store', $order) }}" class="np-os-form">
                @csrf
                <input type="hidden" name="studio_form" value="create-shipment">
                <label class="np-os-field"><span class="admin-label">Shipment status</span><select class="admin-input" name="status">@foreach($shipmentStatuses as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>@error('status')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror</label>
                <div class="np-os-cols2"><label><span class="admin-label">Carrier</span><input class="admin-input" name="carrier" maxlength="100">@error('carrier')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror</label><label><span class="admin-label">Service</span><input class="admin-input" name="service" maxlength="120">@error('service')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror</label></div>
                <label class="np-os-field"><span class="admin-label">Tracking number</span><input class="admin-input" name="tracking_number" maxlength="190">@error('tracking_number')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror</label>
                <label class="np-os-field"><span class="admin-label">Tracking URL</span><input class="admin-input" type="url" name="tracking_url" maxlength="2048">@error('tracking_url')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror</label>
                <label class="np-os-field"><span class="admin-label">Estimated delivery</span><input class="admin-input" type="datetime-local" data-np-utc-input name="estimated_delivery_at">@error('estimated_delivery_at')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror</label>
                <div class="np-os-soft"><span class="admin-label">Items in this package</span><div class="mt-2 grid gap-2">
                    @foreach($order->items as $item)
                        @php($available = $item->remainingFulfillableQuantity())
                        <div class="np-os-stack">
                            <div><p class="text-sm font-black">{{ $item->product_name }}</p><p class="np-os-code">{{ $item->sku ?: 'Custom item' }}</p><p class="np-os-muted">{{ $available }} pieces available for this package.</p></div>
                            <label><span class="admin-label">Quantity allocated</span><input type="hidden" name="items[{{ $loop->index }}][id]" value="{{ $item->id }}"><input class="admin-input" type="number" name="items[{{ $loop->index }}][quantity]" min="0" max="{{ $available }}" value="{{ old('items.'.$loop->index.'.quantity',0) }}" @readonly($available < 1)></label>
                        </div>
                    @endforeach
                </div></div>
                <label class="np-os-field"><span class="admin-label">Shipment note</span><textarea class="admin-textarea min-h-[80px]" name="notes" maxlength="1500"></textarea>@error('notes')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror</label>
                <x-admin.orders.studio-notice>Preparing a shipment does not mark the order fulfilled. Fulfillment updates when packages are shipped.</x-admin.orders.studio-notice>
            </form>


</x-admin.orders.studio-drawer><x-admin.orders.studio-drawer id="add-private-file" title="Add private download" subtitle="Attach a controlled file to this order." form-id="studio-add-private-file-form" submit="Upload secure file" :auto-open="$errors->any() && old('studio_form')==='add-private-file'">
            <form method="POST" enctype="multipart/form-data" id="studio-add-private-file-form" action="{{ route('admin.orders.downloads.store', $order) }}" class="np-os-form">
                @csrf
                <input type="hidden" name="studio_form" value="add-private-file">
                <label class="np-os-field"><span class="admin-label">Title</span><input class="admin-input" name="title" required maxlength="220">@error('title')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror</label>
                <label class="np-os-field"><span class="admin-label">File</span><span class="np-os-upload"><x-admin.dashboard-icon name="download" :size="23" /><span>Choose a file</span><input class="admin-input" type="file" name="file" required></span>@error('file')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror</label>
                <div class="np-os-cols2"><label><span class="admin-label">Download limit</span><input class="admin-input" type="number" name="download_limit" min="1" max="1000">@error('download_limit')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror</label><label><span class="admin-label">Expires</span><input class="admin-input" type="datetime-local" data-np-utc-input name="expires_at">@error('expires_at')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror</label></div>
                <label class="np-os-field"><span class="admin-label">License note</span><textarea class="admin-textarea" name="license_note" maxlength="2000"></textarea>@error('license_note')<p class="mt-1 text-sm text-red-700" role="alert">{{ $message }}</p>@enderror</label>
                <x-admin.orders.studio-notice>Private downloads require authorized access. Download limits and expiry are enforced by the server.</x-admin.orders.studio-notice>
            </form>

</x-admin.orders.studio-drawer><x-admin.orders.studio-drawer id="forward-order" title="Forward for confirmation" subtitle="Email order details and original artwork files." form-id="studio-forward-order-form" submit="Send confirmation email" :auto-open="$errors->has('forward')||$errors->has('recipients')">
@include('admin.orders.partials.studio-forward-form')
</x-admin.orders.studio-drawer>@if($canApprove)<x-admin.orders.studio-drawer id="approve-order" title="Approve order" form-id="studio-approve-order-form" submit="Approve order & start design review">
            @if($canApprove)
                <form method="POST" id="studio-approve-order-form" action="{{ route('admin.orders.approve', $order) }}" class="np-os-form" onsubmit="return window.confirm('Approve this paid order and move it to Design Review?')">
                    @csrf @method('PATCH')
                    <p class="text-xs font-black uppercase tracking-[.16em] text-emerald-700">Payment confirmed</p>
                    <h3 class="mt-2 text-lg font-black text-emerald-950">Approve Order</h3>
                    <p class="mt-2 text-sm leading-6 text-emerald-800">Payment is marked as paid. Approving will move this order to Design Review so the artwork and production workflow can begin.</p>
                    
                </form>
            @endif


</x-admin.orders.studio-drawer>@endif        @endif
    </div>
</x-layouts.admin>