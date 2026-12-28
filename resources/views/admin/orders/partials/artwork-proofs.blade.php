@php
    // This is the actual current set (including independent FlowTrack slots), not just max(version).
    $proofsByItem = $order->artworkProofs->sortByDesc('version')->groupBy('order_item_id');
    $currentIds = $currentArtworkProofs->keyBy('id');
    $reviewedItemIds = $currentArtworkProofs->keyBy('order_item_id');
    // Presentation coverage, not a new order/production gate. Cancelled normal-order
    // lines do not require new proof work. Invoice readiness stays with the existing domain rule.
    $activeItems = $order->items->filter(fn ($item) => $item->quantity > (int) $item->cancelled_quantity);
    $unpublishedArtwork = $activeItems->contains(fn ($item) => !$reviewedItemIds->has($item->id)
        && (data_get($item->customization, 'artwork_required')
            || collect($item->artworkFiles())->contains(fn ($file) => ($file['purpose'] ?? 'artwork') === 'artwork')));
    $allPublishedApproved = $currentIds->isNotEmpty() && $currentIds->every(fn ($proof) => $proof->status === 'approved');
    $summaryStatus = match (true) {
        $currentIds->isEmpty() => $uploadedCount > 0 ? 'not_sent' : 'not_uploaded',
        $currentIds->contains('status', 'rejected') => 'rejected',
        $currentIds->contains('status', 'needs_revision') => 'needs_revision',
        $currentIds->contains('status', 'pending_review') => 'pending_review',
        $unpublishedArtwork || ($order->direct_invoice_id && $allPublishedApproved && !$artworkApproved) => 'incomplete',
        $artworkApproved && $activeItems->contains(fn ($item) => !$reviewedItemIds->has($item->id)) => 'published_approved',
        $artworkApproved => 'approved',
        default => 'unknown',
    };
@endphp
<section class="np-os-card np-os-approval" id="order-artwork-proofs" aria-label="Artwork and customer approval">
    <x-admin.orders.studio-heading title="Artwork & customer approval" icon="image" subtitle="Customer design, proof versions and approval history">
        <x-slot:actions>
            @if($firstCanPublish && $firstUploadItem)
                <button type="button" class="btn btn-red" data-studio-open="upload-artwork-{{ $firstUploadItem->id }}"><x-admin.dashboard-icon name="upload" :size="16" /> {{ $firstCurrentProof ? 'Upload revision' : ($firstHasOriginal ? 'Review uploaded artwork' : 'Upload artwork') }}</button>
            @endif
        </x-slot:actions>
    </x-admin.orders.studio-heading>
    <div class="np-os-card-body">
        <div class="np-os-subhead"><h3>Customer submitted artwork</h3><span>{{ $uploadedCount }} original {{ \Illuminate\Support\Str::plural('file', $uploadedCount) }}</span></div>
        <div class="np-os-stack">
            @forelse($order->items->filter(fn ($item) => $item->artworkFiles() !== []) as $item)
                @if($order->items->count() > 1)<strong>{{ $item->product_name }}</strong>@endif
                <x-admin.orders.artwork-files :item="$item" :order="$order" :approval="true" />
            @empty
                <p class="np-os-muted">No original artwork has been uploaded.</p>
            @endforelse
        </div>

        <div class="np-os-section-gap">
            <div class="np-os-subhead"><h3>Designer proofs</h3><x-admin.orders.artwork-status :status="$summaryStatus" /></div>
            @if($currentIds->isEmpty())
                <x-admin.orders.studio-empty :title="$uploadedCount > 0 ? 'Uploaded artwork awaiting review' : 'No artwork uploaded'" icon="image"
                    :description="$uploadedCount > 0 ? 'Your original artwork is saved. Review it and send a version for customer approval.' : 'Upload artwork to send it to the customer for approval.'" />
            @endif
            <div class="np-os-stack">
                @foreach($order->items as $item)
                    @php
                        $itemProofs = $proofsByItem->get($item->id, collect());
                        $currentProof = $itemProofs->first(fn ($proof) => $currentIds->has($proof->id));
                        $sourceOption = $sourceOptions->get($item->id, ['available' => false, 'message' => null, 'files' => []]);
                        $itemCanPublish = $canUploadArtwork && ($sourceOption['can_publish'] ?? !($sourceOption['publication_blocked'] ?? false));
                    @endphp
                    @if($order->items->count() > 1 && $itemCanPublish && $item->id !== $firstUploadItem?->id)
                        <div class="np-os-row">
                            <strong>{{ $item->product_name }}</strong>
                            <button class="btn btn-white" type="button" data-studio-open="upload-artwork-{{ $item->id }}">{{ $currentProof ? 'Upload revision' : ($item->artworkFiles() !== [] ? 'Review artwork' : 'Upload artwork') }}</button>
                        </div>
                    @endif
                    @foreach($itemProofs as $proof)
                        @include('admin.orders.partials.artwork-proof-review', ['isCurrent' => $currentIds->has($proof->id)])
                    @endforeach
                    @if($itemCanPublish)
                        <x-admin.orders.studio-drawer :id="'upload-artwork-'.$item->id" :title="$currentProof?'Upload revised artwork':($item->artworkFiles()!==[]?'Review uploaded artwork':'Upload artwork')" :subtitle="($item->sku?:$item->product_name).' · v'.(($currentProof?->version??0)+1)" :form-id="'upload-artwork-form-'.$item->id" :submit="$currentProof?'Publish Updated Proof (v'.($currentProof->version+1).')':'Send artwork to client for review'" :auto-open="$errors->any()&&old('order_item_id')==$item->id">
                            <div class="np-os-notice"><x-storefront.account.icon name="artwork" :size="22" /><div><strong>{{ $item->product_name }}</strong><p>{{ $item->quantity }} pieces</p></div></div>
                            @include('admin.orders.partials.artwork-proof-upload', ['studioUpload' => true])
                        </x-admin.orders.studio-drawer>
                    @elseif($canManageOrders && filled($sourceOption['message'] ?? null))
                        <p class="np-os-muted">{{ $sourceOption['message'] }}</p>
                    @endif
                @endforeach
            </div>
        </div>
        <div class="np-os-line"></div>
        <x-admin.orders.studio-notice>
            @if(filled($order->flowtrack_job_id))This order is linked to FlowTrack. Artwork publishing and feedback follow FlowTrack as the source of truth.
            @elseif($isClosed)This order is closed. Its artwork and approval history are retained here.
            @elseif(in_array($order->status, ['in_production', 'partially_shipped', 'shipped'], true))Order status: {{ $order->statusLabel() }}. The artwork files and approval history remain available here.
            @elseif($order->direct_invoice_id && $order->items->contains(fn ($item) => (bool) data_get($item->customization, 'artwork_required')) && !$artworkApproved)Production requires approval of the latest artwork for every required invoice item.
            @elseif($summaryStatus === 'incomplete')Not all submitted artwork has been sent for customer approval.
            @elseif($artworkApproved)The published artwork is approved. Other order requirements still apply before production.
            @elseif($summaryStatus === 'pending_review')The latest artwork has been sent to the customer for approval.
            @elseif($summaryStatus === 'needs_revision' || $summaryStatus === 'rejected')Review the customer’s feedback in Conversation before sending revised artwork.
            @else Send any required artwork for customer approval before production.
            @endif
        </x-admin.orders.studio-notice>
        @if($canManageOrders)<div class="np-os-section-gap"><button class="btn btn-white" type="button" data-studio-open="forward-order"><x-admin.dashboard-icon name="mail" :size="16" /> Forward for confirmation</button></div>@endif
    </div>
</section>
@include('admin.orders.partials.artwork-conversation')
