@php
    $hasTrackingResult = is_array($order)
        && filled($order['order_number'] ?? null)
        && ! $errors->any();
    $statusLabel = $hasTrackingResult
        ? (string) ($order['status_label'] ?? 'Order Update')
        : '';

    // FlowTracker owns production progress, but not NextPlay's payment/refund state.
    if ($hasTrackingResult && filled($order['flowtrack_operational_status'] ?? null)
        && ! in_array($order['status'] ?? '', ['cancelled', 'refunded', 'delivered', 'completed'], true)) {
        $operationalStage = (string) ($order['flowtrack_operational_stage'] ?? '');
        $operationalState = (string) str($order['flowtrack_operational_status'])->headline();
        $statusLabel = $operationalStage !== ''
            ? $operationalStage.' · '.$operationalState
            : $operationalState;
    }

    $displayOrderNumber = $hasTrackingResult ? (string) $order['order_number'] : '';
    $dateLabel = $hasTrackingResult
        ? \Illuminate\Support\Str::before((string) ($order['placed_display'] ?? ''), ' ·')
        : '';

    $sourceItem = $hasTrackingResult ? (array) (($orderSummary['items'][0] ?? null) ?: []) : [];
    $sourceCustomization = (array) ($sourceItem['customization'] ?? []);

    $summaryItem = $hasTrackingResult
        ? [
            'title' => (string) ($sourceItem['title'] ?? 'Custom Product'),
            'image' => (string) ($sourceItem['image'] ?? asset('images/product-placeholder.svg')),
            'alt' => (string) ($sourceItem['alt'] ?? $sourceItem['title'] ?? 'Order item'),
            'size' => (string) ($sourceCustomization['size_summary'] ?? 'To be confirmed'),
            'quantity' => (int) ($sourceItem['quantity'] ?? 1),
            'personalisation' => trim((string) ($sourceCustomization['notes'] ?? ''))
                ?: (string) ($sourceCustomization['design_option'] ?? 'Custom details'),
        ]
        : [];

    $shipments = $hasTrackingResult ? collect((array) ($order['shipments'] ?? [])) : collect();
    $shipment = $shipments->first(fn ($item) => filled(data_get($item, 'tracking_number')))
        ?? $shipments->first();
    $tracking = is_array($shipment) ? $shipment : [];
@endphp

<x-layouts.storefront :seo="$seo">
    <div class="np-track-order-page">
        <section class="np-track-hero">
            <div class="site-container np-track-hero-inner">
                <p class="np-track-hero-eyebrow">NextPlay Sportswear</p>
                <h1>Track Your Order</h1>
                <p class="np-track-hero-subtitle">Check the latest status of your NextPlay order.</p>
            </div>
        </section>

        <section class="np-track-main">
            <div class="site-container">
                <div class="np-track-lookup-wrap">
                    <x-storefront.order.tracking.lookup-card :order="$reviewOwner ? ($order ?? []) : []" />
                </div>

                @if ($hasTrackingResult)
                    <div class="np-track-divider" aria-hidden="true"></div>

                    <div class="np-track-result-intro">
                        <h2>Tracking Result</h2>
                        <p>Here is the latest information available for your verified order.</p>
                    </div>

                    @if(filled($order['flowtrack_operational_status'] ?? null))
                        <div class="mb-5 rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-brand-ink">
                            <strong>Production update:</strong>
                            {{ $order['flowtrack_operational_stage'] ?: str($order['flowtrack_operational_status'])->headline() }}
                            @if(isset($order['flowtrack_operational_progress']))
                                · {{ (int) $order['flowtrack_operational_progress'] }}% complete
                            @endif
                        </div>
                    @endif

                    <x-storefront.order.tracking.result-card
                        :display-order-number="$displayOrderNumber"
                        :status-label="$statusLabel"
                        :date-label="$dateLabel"
                        date-caption="Order date"
                        :steps="$trackingTimeline"
                        :item="$summaryItem"
                        :tracking="$tracking"
                        :order="$order"
                        :review-proofs="$reviewProofs"
                        :review-owner="$reviewOwner"
                        :details-href="$detailsUrl"
                    />
                @endif
            </div>
        </section>
    </div>
</x-layouts.storefront>
