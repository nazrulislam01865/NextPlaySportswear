<?php

namespace App\Services\DirectInvoices;

use App\Models\DirectInvoice;
use App\Models\DirectInvoicePayment;
use App\Models\InvoiceCurrency;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\PaymentMethod;
use App\Models\PaymentWebhookEvent;
use App\Models\Product;
use App\Payments\Exceptions\PaymentGatewayException;
use App\Payments\Money;
use App\Payments\StripeIdentity;
use App\Payments\StripePresentmentCurrencies;
use App\Services\Artwork\ArtworkProofService;
use App\Services\Email\StaffOrderNotifications;
use App\Services\Email\TransactionalEmailManager;
use App\Services\Integrations\FlowTrack\FlowTrackOrderSyncManager;
use App\Services\Order\OrderProductSnapshotFactory;
use App\Services\Payments\PaymentAuditRecorder;
use App\Services\Payments\PaymentMethodService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Invoice-first payment lifecycle. The invoice lock serializes every attempt,
 * receipt, cancellation and conversion; Stripe idempotency survives uncertain
 * network responses. Only verified provider facts can create an order receipt.
 */
final class DirectInvoicePaymentService
{
    public function __construct(private readonly DirectInvoiceStripeGateway $gateway)
    {
    }

    public function payableMinor(DirectInvoice $invoice): int
    {
        $paid = (int) $invoice->payments()->where('status', 'paid')->sum('amount_minor');

        return max(0, ($paid < $invoice->required_minor ? $invoice->required_minor : $invoice->total_minor) - $paid);
    }

    /** Check both agreed installments before issuing a payable link; no provider call. */
    public function issuanceIssue(DirectInvoice $invoice): ?string
    {
        if (! config('storefront.checkout_enabled', false)) {
            return 'The central storefront checkout is paused. Enable storefront checkout before issuing payable invoices.';
        }
        if (! config('direct-invoices.enabled', false)) {
            return 'Direct invoice collection is disabled. Remove the DIRECT_INVOICES_ENABLED override to inherit central checkout, or enable it explicitly.';
        }
        if ($issue = $this->gateway->configurationIssue()) {
            return $issue;
        }
        if (! InvoiceCurrency::query()->active()->whereKey($invoice->currency)->exists()) {
            return 'The selected invoice currency is not active in Master Data. Save a draft or choose an active currency.';
        }
        if (! StripePresentmentCurrencies::accepts($invoice->currency)) {
            $allowed = StripePresentmentCurrencies::allowed();
            return 'The selected invoice currency '.$invoice->currency.' is not enabled for Stripe presentment.'
                .($allowed ? ' Allowed currencies: '.implode(', ', $allowed).'.' : ' No presentment currencies are configured.')
                .' Save a draft or use a supported currency.';
        }
        if ($invoice->required_minor < 1 || $invoice->required_minor > $invoice->total_minor
            || ! $this->method($invoice->currency, $invoice->required_minor)) {
            return 'The required payment is outside the active Stripe payment method limits.';
        }
        $balance = $invoice->total_minor - $invoice->required_minor;
        if ($balance > 0 && ! $this->method($invoice->currency, $balance)) {
            return 'The remaining balance is outside the active Stripe payment method limits. Adjust payment terms.';
        }

        return null;
    }

    /** Eligibility is only a presentation hint; checkout rechecks under lock. */
    public function canPay(DirectInvoice $invoice): bool
    {
        return $this->unavailableReason($invoice) === null;
    }

    /** Customer-safe explanation; never return credentials or deployment details. */
    public function unavailableReason(DirectInvoice $invoice): ?string
    {
        $amount = $this->payableMinor($invoice);
        if (! config('direct-invoices.enabled', false) || ! config('storefront.checkout_enabled', false)) {
            return 'Online payment is temporarily unavailable. Please contact NextPlay Sales for assistance.';
        }
        if (! $invoice->issued_at || $invoice->cancelled_at
            || ! in_array($invoice->status, ['awaiting_payment', 'partial', 'processing'], true) || $amount <= 0) {
            return 'This invoice is not currently eligible for payment. Please review its status or contact NextPlay Sales.';
        }
        if ($this->linkedCustomerUnavailable($invoice)) {
            return 'NextPlay needs to verify the invoice customer details before online payment can continue. Please contact Sales.';
        }
        if (! $this->gateway->configured()) {
            return 'Secure online payment is temporarily unavailable. Please contact NextPlay Sales and try again later.';
        }
        // The active master is an issuance gate, not retroactive cancellation of
        // the agreed denomination on an already issued invoice.
        if (! StripePresentmentCurrencies::accepts($invoice->currency)) {
            return 'Online payment is currently unavailable in this invoice’s currency. Please contact NextPlay Sales to review the payment options.';
        }
        if ($this->requiresReview($invoice)) {
            return 'A payment requires finance review. Please contact NextPlay Sales before trying to pay again.';
        }
        if (! $this->method($invoice->currency, $amount)) {
            return 'The current invoice amount is not eligible for online payment. Please contact NextPlay Sales to review your payment terms.';
        }

        return null;
    }

    /** A disabled feature blocks new money movement, not settlement of existing captures. */
    public function checkout(DirectInvoice $invoice, ?int $expectedMinor = null, ?string $expectedCurrency = null, ?int $expectedPaidMinor = null): string
    {
        // An old local deadline is NOT evidence that Stripe has expired an attempt.
        $existing = $invoice->payments()->whereIn('status', ['pending', 'processing'])->latest('id')->first();
        if ($existing?->provider_session_id && ($existing->expires_at->isPast() || blank($existing->checkout_url))) {
            $this->reconcile($existing);
        }

        $payment = DB::transaction(function () use ($invoice, $expectedMinor, $expectedCurrency, $expectedPaidMinor): DirectInvoicePayment {
            $locked = DirectInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
            // Client expectations only detect a stale displayed invoice, never
            // form the payable amount. The server recalculates it under lock.
            if ($expectedMinor !== null && ($expectedMinor !== $this->payableMinor($locked)
                || $expectedCurrency !== $locked->currency
                || $expectedPaidMinor !== $locked->paidMinor())) {
                throw new PaymentGatewayException('The payable balance has changed. Review the invoice again before payment.');
            }
            if ($reason = $this->unavailableReason($locked)) {
                throw new PaymentGatewayException($reason);
            }
            $current = $locked->payments()->whereIn('status', ['pending', 'processing'])->latest('id')->first();
            if ($current) {
                if ($current->provider_mode !== StripeIdentity::apiMode()
                    || $current->amount_minor !== $this->payableMinor($locked)
                    || $current->currency !== $locked->currency) {
                    throw new PaymentGatewayException('A prior invoice attempt requires finance verification.');
                }
                if (! $current->provider_session_id
                    && $current->expires_at->lessThan(now()->addMinutes(30))) {
                    // A create-attempt timeout is uncertain. Never rotate the idempotency
                    // key or send modified parameters, which could collect twice.
                    $current->update(['review_required' => true, 'review_reason' => 'uncertain_session_creation']);
                    // Return the held attempt so the transaction commits before the caller errors.
                }

                return $current;
            }
            if (! $locked->order()->exists() && $this->catalogAvailabilityIssue($locked)) {
                throw new PaymentGatewayException('An issued product is no longer available as agreed. Contact Sales before payment.');
            }
            $amount = $this->payableMinor($locked);
            $method = $this->method($locked->currency, $amount);
            if (! $method) {
                throw new PaymentGatewayException('No permitted online payment method matches this amount.');
            }

            $payment = $locked->payments()->create([
                'payment_method_id' => $method->id,
                'idempotency_key' => 'direct-invoice-'.Str::uuid(),
                'currency' => $locked->currency,
                'amount_minor' => $amount,
                'provider_mode' => StripeIdentity::apiMode(),
                'status' => 'pending',
                // Stripe requires >=30 minutes when creating; fixed stable window.
                'expires_at' => now()->addMinutes(max(45, min(1440, (int) config('payments.gateways.stripe.checkout_expires_minutes', 30)))),
                'terms_accepted_at' => now(),
            ]);
            $locked->update(['status' => 'processing']);

            return $payment;
        }, 3);

        if ($payment->review_required) {
            throw new PaymentGatewayException('A previous invoice payment requires finance verification. No new payment has been started.');
        }
        if ($payment->provider_session_id) {
            if ($payment->expires_at->isFuture() && StripeIdentity::validCheckoutUrl($payment->checkout_url)) {
                return $payment->checkout_url;
            }

            throw new PaymentGatewayException('The previous payment session is being verified. No new payment has been started.');
        }

        // Repeated calls use the very same attempt and Stripe idempotency key.
        $facts = $this->gateway->create($invoice->fresh(), $payment);
        $this->applyVerifiedSession($payment, $facts);
        $fresh = $payment->fresh();
        if (! in_array($fresh->status, ['pending', 'processing'], true)
            || ! StripeIdentity::validCheckoutUrl($fresh->checkout_url)) {
            throw new PaymentGatewayException('The payment session has already been processed. Review the updated invoice.');
        }

        return $fresh->checkout_url;
    }

    /** Return true only for a direct invoice event; leave all regular flows unchanged. */
    public function processVerifiedWebhook(PaymentWebhookEvent $event): bool
    {
        $object = (array) data_get($event->payload, 'data.object', []);
        $kind = $event->event_type;
        if ($event->provider !== 'stripe' || ! (str_starts_with($kind, 'checkout.session.')
            || str_starts_with($kind, 'payment_intent.') || str_starts_with($kind, 'charge.dispute.'))) {
            return false;
        }

        $hint = data_get($object, 'metadata.direct_invoice_payment_id');
        $payment = null;
        if (filled($hint) || filled(data_get($object, 'metadata.direct_invoice_id'))) {
            if (! ctype_digit((string) $hint)
                || ! ($payment = DirectInvoicePayment::find((int) $hint))) {
                throw new PaymentGatewayException('Verified invoice event could not be matched to its payment attempt.');
            }
        } elseif (str_starts_with($kind, 'charge.dispute.')) {
            $intent = $object['payment_intent'] ?? null;
            if (! DirectInvoiceStripeGateway::validIntent($intent) && is_string($charge = $object['charge'] ?? null)
                && preg_match('/^ch_[a-zA-Z0-9]{3,180}$/D', $charge)) {
                // Some dispute payloads contain only the Charge reference.
                $providerCharge = app(\App\Services\Payments\StripeRefundProvider::class)->charge($charge);
                if (($providerCharge['id'] ?? null) !== $charge || ! StripeIdentity::matchesMode($providerCharge['livemode'] ?? null)
                    || ! DirectInvoiceStripeGateway::validIntent($providerCharge['payment_intent'] ?? null)) {
                    throw new PaymentGatewayException('Disputed charge identity could not be verified.');
                }
                $intent = $providerCharge['payment_intent'];
                app(DirectInvoiceFinancialRisk::class)->resolvedCharge($charge, $intent, 'dispute:'.$event->provider_event_id, 'provider_dispute');
            }
            if (DirectInvoiceStripeGateway::validIntent($intent)) {
                $payment = DirectInvoicePayment::where('provider_payment_id', $intent)->first();
            }
        }
        if (! $payment) {
            return false;
        }
        if (! StripeIdentity::matchesMode(data_get($event->payload, 'livemode'))
            || $payment->provider_mode !== StripeIdentity::apiMode()) {
            throw new PaymentGatewayException('Invoice financial event mode mismatch.');
        }
        if (str_starts_with($kind, 'charge.dispute.')) {
            $this->flagForReview($payment, 'provider_dispute');
        } elseif (str_starts_with($kind, 'payment_intent.')) {
            $invoice = $payment->invoice;
            if ((string) data_get($object, 'metadata.direct_invoice_id', '') !== (string) $invoice->id
                || (string) data_get($object, 'metadata.direct_invoice_number', '') !== $invoice->number
                || ! DirectInvoiceStripeGateway::validIntent($object['id'] ?? null)
                || ($payment->provider_payment_id && $payment->provider_payment_id !== $object['id'])) {
                throw new PaymentGatewayException('Invoice PaymentIntent identity mismatch.');
            }
            // Do not release a still-open session after a recoverable decline.
            // A paid intent alone is not enough: require the matching hosted session.
            if ($kind === 'payment_intent.succeeded') {
                if (! is_int($object['amount_received'] ?? null) || $object['amount_received'] !== $payment->amount_minor
                    || strtoupper((string) ($object['currency'] ?? '')) !== $payment->currency) {
                    throw new PaymentGatewayException('Invoice PaymentIntent amount or currency mismatch.');
                }
                if ($payment->status !== 'paid' && $payment->provider_session_id) {
                    $this->reconcile($payment);
                }
            }
        } else {
            $this->applyVerifiedSession($payment, $object, $kind);
        }

        if ($id = $payment->fresh()->order_payment_id) {
            $event->forceFill(['order_payment_id' => $id])->save();
        }

        return true;
    }

    public function reconcile(DirectInvoicePayment $payment): void
    {
        if ($payment->status === 'paid' || ! $payment->provider_session_id) {
            return;
        }
        $facts = $this->gateway->retrieve($payment->invoice, $payment);
        $this->applyVerifiedSession($payment, $facts);
    }

    /**
     * The input must originate from the verified signed webhook or from the
     * gateway adapter's authenticated retrieval/create response, never HTTP.
     */
    private function applyVerifiedSession(DirectInvoicePayment $payment, array $facts, ?string $eventType = null): void
    {
        $verifiedCharge = null;
        $risk = app(DirectInvoiceFinancialRisk::class);
        $intent = $facts['payment_intent'] ?? null;
        if (($facts['payment_status'] ?? null) === 'paid' && ($facts['status'] ?? null) === 'complete'
            && DirectInvoiceStripeGateway::validIntent($intent) && $risk->hasUnresolvedCharge($payment)) {
            // Do not call the provider while holding invoice/order DB locks.
            $this->gateway->assertSession($payment->invoice, $payment, $facts);
            try {
                $verifiedCharge = $this->gateway->verifiedLatestCharge($payment, $intent);
                $risk->resolveMatchingCharge($payment->provider_mode, $verifiedCharge, $intent);
            } catch (PaymentGatewayException) {
                // A verified capture must still be recorded; the order stays
                // local/on hold until finance resolves the ambiguous charge.
            }
        }
        DB::transaction(function () use ($payment, $facts, $eventType, $verifiedCharge): void {
            $invoice = DirectInvoice::query()->lockForUpdate()->findOrFail($payment->direct_invoice_id);
            $locked = DirectInvoicePayment::query()->lockForUpdate()->findOrFail($payment->id);
            $this->gateway->assertSession($invoice, $locked, $facts);
            $intent = $facts['payment_intent'] ?? null;
            $paid = ($facts['payment_status'] ?? null) === 'paid' && ($facts['status'] ?? null) === 'complete';
            if ($locked->status === 'paid') {
                // Duplicate and out-of-order events are no-ops, not a second order.
                return;
            }

            if ($paid) {
                if (! DirectInvoiceStripeGateway::validIntent($intent)) {
                    throw new PaymentGatewayException('A captured invoice receipt requires a valid PaymentIntent.');
                }
                $this->recordCapture($invoice, $locked, $facts['id'], $intent, $verifiedCharge);
                return;
            }
            if (($facts['payment_status'] ?? null) === 'paid') {
                throw new PaymentGatewayException('Invoice payment is marked paid without a complete Checkout Session.');
            }

            // An old webhook must never downgrade an already terminal attempt to pending.
            if (in_array($locked->status, ['failed', 'expired', 'review'], true)) {
                return;
            }
            $terminal = match (true) {
                ($facts['status'] ?? null) === 'expired' => 'expired',
                $eventType === 'checkout.session.async_payment_failed'
                    && ($facts['status'] ?? null) === 'complete' => 'failed',
                default => null,
            };
            $updates = [
                'provider_session_id' => $facts['id'],
                'provider_payment_id' => $intent ?: $locked->provider_payment_id,
                'status' => $terminal ?: 'processing',
            ];
            if (StripeIdentity::validCheckoutUrl($facts['url'] ?? null)) {
                $updates['checkout_url'] = $facts['url'];
            }
            if ($terminal) {
                $updates['checkout_url'] = null;
            }
            $locked->update($updates);
            if ($invoice->status !== 'cancelled') {
                $invoice->update(['status' => $terminal
                    ? ($invoice->paidMinor() > 0 ? 'partial' : 'awaiting_payment')
                    : 'processing']);
            }
        }, 3);
    }

    private function recordCapture(DirectInvoice $invoice, DirectInvoicePayment $payment, string $session, string $intent, ?string $verifiedCharge): void
    {
        // Match provider identities across the existing order ledger as well as
        // the invoice ledger. Each accepted capture is attached exactly once.
        if (OrderPayment::query()->where('provider', 'stripe')->where(function ($q) use ($session, $intent): void {
            $q->where('provider_session_id', $session)->orWhere('provider_payment_id', $intent);
        })->exists()) {
            throw new PaymentGatewayException('Invoice capture identity already belongs to an order receipt.');
        }

        $before = $invoice->paidMinor();
        $after = $before + $payment->amount_minor;
        $order = $invoice->order()->lockForUpdate()->first();
        $reason = match (true) {
            $invoice->status === 'cancelled' || $invoice->cancelled_at !== null => 'capture_after_cancellation',
            $payment->review_required => $payment->review_reason ?: 'prior_payment_review',
            $invoice->payments()->where('review_required', true)->exists() => 'prior_payment_review',
            $this->linkedCustomerUnavailable($invoice) => 'customer_account_review',
            app(DirectInvoiceFinancialRisk::class)->hasRisk($payment, $intent, $verifiedCharge) => 'provider_financial_review',
            $verifiedCharge === null && app(DirectInvoiceFinancialRisk::class)->hasUnresolvedCharge($payment) => 'unresolved_charge_verification',
            $before >= $invoice->total_minor || $after > $invoice->total_minor => 'additional_provider_capture',
            $order && ($order->trashed() || in_array($order->status, ['cancelled', 'on_hold'], true)) => 'order_financial_review',
            $order && $order->refunds()->whereIn('status', ['pending', 'processing', 'issued'])->exists() => 'refund_financial_review',
            ! $order && $this->catalogAvailabilityIssue($invoice) => 'catalog_availability_changed',
            default => null,
        };

        $payment->update([
            'provider_session_id' => $session,
            'provider_payment_id' => $intent,
            'status' => 'paid',
            'paid_at' => now(),
            'checkout_url' => null,
            'review_required' => $reason !== null,
            'review_reason' => $reason,
        ]);

        $created = false;
        if (! $order && $after >= $invoice->required_minor) {
            $order = $this->createOrder($invoice, $payment, $after, $reason);
            $created = true;
        }
        if ($order) {
            $this->attachReceipt($order, $payment);
            // If the approved threshold has been achieved across more than
            // one verified receipt, mirror those earlier captures as well.
            if ($created) {
                foreach ($invoice->payments()->where('status', 'paid')->whereNull('order_payment_id')->get() as $prior) {
                    $this->attachReceipt($order, $prior);
                }
            }
            $oldStatus = $order->status;
            $oldPaymentStatus = $order->payment_status;
            $oldFulfillmentStatus = $order->fulfillment_status;
            $fullyPaid = $after >= $invoice->total_minor;
            $newStatus = $order->status;
            if ($reason && ! $order->trashed() && ! in_array($order->status, ['cancelled', 'completed', 'delivered'], true)) {
                $newStatus = 'on_hold';
            } elseif (! $reason && $fullyPaid && in_array($order->status, ['pending_payment', 'payment_review', 'payment_failed'], true)) {
                $newStatus = 'design_review';
            }
            $order->forceFill([
                'status' => $newStatus,
                'payment_status' => $order->refunds()->where('status', 'issued')->exists()
                    ? $order->payment_status : ($fullyPaid ? 'paid' : 'partially_paid'),
                'paid_at' => $fullyPaid ? ($order->paid_at ?: now()) : $order->paid_at,
            ])->save();
            $order->histories()->create([
                'status' => $newStatus,
                'title' => $reason ? 'Invoice payment requires finance review' : ($fullyPaid ? 'Invoice payment confirmed' : 'Invoice deposit confirmed'),
                'description' => 'Verified provider receipt for direct invoice '.$invoice->number.'.',
                'metadata' => ['direct_invoice_payment_id' => $payment->id, 'provider' => 'stripe', 'review_required' => $reason !== null],
                'occurred_at' => now(),
            ]);

            $orderId = $order->id;
            $settlingPaymentId = ! $reason && $fullyPaid && $before < $invoice->total_minor ? $payment->order_payment_id : null;
            DB::afterCommit(function () use ($created, $reason, $orderId, $oldStatus, $oldPaymentStatus, $oldFulfillmentStatus, $settlingPaymentId): void {
                $fresh = Order::query()->find($orderId);
                if (! $fresh) {
                    return;
                }
                try {
                    $emails = app(TransactionalEmailManager::class);
                    if ($created) {
                        $emails->orderPlaced($fresh);
                    }
                    $receiptSelected = $settlingPaymentId !== null && $emails->paymentReceived($fresh, $settlingPaymentId);
                    if (! $created && ! $receiptSelected) {
                        $emails->orderUpdated($fresh, $oldStatus, $oldPaymentStatus, $oldFulfillmentStatus);
                    }
                } catch (Throwable $exception) {
                    Log::warning('Invoice order notification needs retry.', ['order_id' => $orderId, 'type' => class_basename($exception)]);
                }
                // Downstream task gating is external to this app. Conservatively
                // start FlowTrack only after full settlement, not an advance.
                // A stock/capture review is held locally, never pushed into production.
                if (! $reason && $fresh->payment_status === 'paid' && ! $fresh->invoiceFinanceHold()) {
                    // Local (non-FlowTrack) direct-sell orders carry the agreed
                    // artwork in their immutable item snapshot. Publish it once as
                    // a pending proof so the customer can review it or request a
                    // revision without waiting on a manual admin publish. It is
                    // best-effort and idempotent; the service guards skip
                    // FlowTrack-managed and already-reviewed items.
                    try {
                        app(ArtworkProofService::class)->publishSavedArtworkForOrder($fresh);
                    } catch (Throwable $exception) {
                        Log::info('Direct-invoice artwork was not auto-published.', ['order_id' => $orderId, 'type' => class_basename($exception)]);
                    }
                    try {
                        app(FlowTrackOrderSyncManager::class)->dispatch($fresh);
                    } catch (Throwable $exception) {
                        Log::warning('Invoice order integration needs retry.', ['order_id' => $orderId, 'type' => class_basename($exception)]);
                    }
                }
            });
            if ($settlingPaymentId !== null) {
                StaffOrderNotifications::afterCommit($order, $settlingPaymentId);
            }
        }
        if ($invoice->status !== 'cancelled') {
            $invoice->update(['status' => $after >= $invoice->total_minor ? 'paid' : 'partial']);
        }
    }

    private function createOrder(DirectInvoice $invoice, DirectInvoicePayment $payment, int $captured, ?string $review): Order
    {
        $currency = $invoice->currency;
        $method = PaymentMethod::findOrFail($payment->payment_method_id);
        $order = new Order([
            'user_id' => $invoice->user_id,
            'order_number' => 'NPS-ORD-'.Str::upper(Str::random(20)),
            'status' => $review ? 'on_hold' : 'design_review',
            'payment_status' => $captured >= $invoice->total_minor ? 'paid' : 'partially_paid',
            'fulfillment_status' => 'unfulfilled',
            'currency' => $currency,
            'customer_name' => $invoice->customer_name,
            'customer_email' => $invoice->customer_email,
            'customer_phone' => $invoice->customer_phone,
            'subtotal' => Money::fromMinor($invoice->subtotal_minor, $currency),
            'discount_total' => Money::fromMinor($invoice->discount_minor, $currency),
            'shipping_total' => Money::fromMinor($invoice->shipping_minor, $currency),
            'rural_surcharge_total' => Money::fromMinor($invoice->remote_fee_minor, $currency),
            'is_remote_area' => $invoice->is_remote_area ?? ($invoice->remote_fee_minor > 0),
            'tax_total' => Money::fromMinor($invoice->tax_minor, $currency),
            'grand_total' => Money::fromMinor($invoice->total_minor, $currency),
            'total_quantity' => $invoice->totalQuantity(),
            'information' => [
                'source' => 'direct_invoice', 'direct_invoice_id' => $invoice->id,
                'invoice_number' => $invoice->number, 'order_type' => $invoice->orderType(),
                'company' => $invoice->company, 'external_reference' => $invoice->reference,
                'required_minor' => $invoice->required_minor, 'currency' => $currency,
            ],
            'shipping_address' => ['address' => ['address_line_1' => $invoice->shipping_address, 'country' => $invoice->country]
                + array_filter(['postal_code'=>$invoice->postal_code,'state'=>$invoice->state,'city'=>$invoice->city],static fn($value)=>filled($value))],
            'billing_address' => ['address' => ['address_line_1' => $invoice->billing_address, 'country' => $invoice->country]],
            'shipping_method' => ['name' => 'Agreed invoice shipping', 'totals_separated' => true],
            'payment_method' => ['code' => $method->code, 'method' => $method->code, 'provider' => 'stripe', 'name' => $method->name],
            'customer_note' => $invoice->terms,
            'placed_at' => now(),
            'paid_at' => $captured >= $invoice->total_minor ? now() : null,
            'idempotency_key' => 'direct-invoice-order-'.$invoice->id,
        ]);
        $order->direct_invoice_id = $invoice->id;
        $order->save();

        foreach ($invoice->items()->get() as $item) {
            $snapshot = (array) $item->product_snapshot;
            $custom = [
                'direct_invoice_item_id' => $item->id,
                'direct_invoice_number' => $invoice->number,
                'item_type' => $item->item_type,
                'sample' => ['requested' => $item->item_type === 'sample'],
                'artwork_required' => (bool) data_get($snapshot, 'artwork_upload_required', false) || filled(data_get($item->attachment, 'path')),
                'artwork_status' => filled(data_get($item->attachment, 'path')) ? 'Artwork provided with direct invoice' : 'Review agreed invoice specifications',
                'specifications' => (array) $item->specifications,
                'notes' => collect((array) $item->specifications)->map(fn ($spec) => ($spec['label'] ?? '').': '.($spec['value'] ?? ''))->implode("\n"),
            ];
            if (filled(data_get($item->attachment, 'path'))) {
                $custom['artwork_files'] = [$item->attachment];
            }
            $productSnapshot = app(OrderProductSnapshotFactory::class)->makeFallback($snapshot, $custom, ['direct_invoice_id' => $invoice->id]);
            $productSnapshot['capture_reason'] = 'issued_direct_invoice_snapshot';
            $productSnapshot['selected_configuration']['options'] = collect((array) $item->specifications)
                ->map(fn ($spec) => ['group_label' => $spec['label'] ?? 'Specification', 'selected_values' => [['label' => $spec['value'] ?? '']]])
                ->all();
            $order->items()->create([
                'product_id' => $item->product_id,
                'product_slug' => data_get($snapshot, 'slug'),
                'product_name' => $item->name,
                'sku' => $item->sku,
                'image_url' => data_get($snapshot, 'image_url'),
                'quantity' => $item->quantity,
                'unit_price' => Money::fromMinor($item->unit_price_minor, $currency),
                'customization_unit_price' => 0,
                'line_total' => Money::fromMinor($item->line_total_minor, $currency),
                'customization' => $custom,
                'product_snapshot_schema_version' => OrderProductSnapshotFactory::SCHEMA_VERSION,
                'product_snapshot' => $productSnapshot,
                'resolved_customization' => $productSnapshot['selected_configuration'],
                'product_snapshot_captured_at' => $invoice->issued_at,
            ]);
        }

        return $order;
    }

    private function attachReceipt(Order $order, DirectInvoicePayment $payment): void
    {
        if ($payment->order_payment_id) {
            return;
        }
        $receipt = $order->payments()->create([
            'payment_method_id' => $payment->payment_method_id,
            'gateway' => 'stripe', 'provider' => 'stripe',
            'idempotency_key' => $payment->idempotency_key,
            'provider_reference' => $payment->provider_session_id,
            'provider_session_id' => $payment->provider_session_id,
            'provider_payment_id' => $payment->provider_payment_id,
            'status' => 'paid',
            'amount' => Money::fromMinor($payment->amount_minor, $payment->currency),
            'currency' => $payment->currency,
            'attempted_at' => $payment->created_at,
            'paid_at' => $payment->paid_at,
            'expires_at' => $payment->expires_at,
            'metadata' => ['source' => 'direct_invoice', 'direct_invoice_payment_id' => $payment->id],
        ]);
        $payment->update(['order_payment_id' => $receipt->id]);
        app(PaymentAuditRecorder::class)->record(
            'stripe:direct_invoice:'.$payment->id.':paid',
            'payment_confirmed', $order->id, $receipt->id,
            providerReference: $payment->provider_payment_id,
            oldStatus: 'processing', newStatus: 'paid',
            amountMinor: $payment->amount_minor, currency: $payment->currency,
        );
    }

    private function flagForReview(DirectInvoicePayment $payment, string $reason): void
    {
        DB::transaction(function () use ($payment, $reason): void {
            $invoice = DirectInvoice::query()->lockForUpdate()->findOrFail($payment->direct_invoice_id);
            $locked = DirectInvoicePayment::query()->lockForUpdate()->findOrFail($payment->id);
            $locked->update(['review_required' => true, 'review_reason' => $reason]);
            $order = $invoice->order()->lockForUpdate()->first();
            if ($order && ! $order->trashed() && ! in_array($order->status, ['cancelled', 'completed', 'delivered'], true)) {
                $order->update(['status' => 'on_hold']);
            }
        }, 3);
    }

    /** Keep the invoice payment display in sync with the existing Stripe refund ledger. */
    public function syncRefundProjection(OrderPayment $receipt): void
    {
        $payment = DirectInvoicePayment::where('order_payment_id', $receipt->id)->first();
        if (! $payment) {
            return;
        }
        DB::transaction(function () use ($payment, $receipt): void {
            $invoice = DirectInvoice::query()->lockForUpdate()->findOrFail($payment->direct_invoice_id);
            $locked = DirectInvoicePayment::query()->lockForUpdate()->findOrFail($payment->id);
            $locked->update([
                'refunded_minor' => Money::toMinor((string) $receipt->fresh()->refunded_amount, $locked->currency),
                'review_required' => true,
                'review_reason' => 'provider_refund_review',
            ]);
            $order = $invoice->order()->lockForUpdate()->first();
            if ($order && ! $order->trashed() && ! in_array($order->status, ['cancelled', 'completed', 'delivered'], true)) {
                $order->update(['status' => 'on_hold']);
            }
        }, 3);
    }

    /** Shared invoice admission and presentation guard; reads persisted financial state only. */
    public function requiresReview(DirectInvoice $invoice): bool
    {
        if ($invoice->payments()->where(function ($q): void {
            $q->where('review_required', true)->orWhere('status', 'review');
        })->exists()) {
            return true;
        }
        if (app(DirectInvoiceFinancialRisk::class)->invoiceHasRisk($invoice->id)) {
            return true;
        }
        $order = $invoice->order()->first();

        return $order && ($order->trashed()
            || in_array($order->status, ['cancelled', 'on_hold'], true)
            || $order->refunds()->whereIn('status', ['pending', 'processing', 'issued'])->exists());
    }

    private function method(string $currency, int $amount): ?PaymentMethod
    {
        // Stripe's documented minor unit bounds for supported invoice currencies.
        // Merchant settlement FX and active method constraints can be stricter.
        $minimum = match ($currency) {
            'GBP' => 30,
            'USD', 'EUR', 'AUD' => 50,
            default => null,
        };
        if ($minimum === null || $amount < $minimum || $amount > 99999999) {
            return null;
        }

        return PaymentMethod::query()->active()->where('provider', 'stripe')
            ->where('is_online', true)->where('requires_provider_redirect', true)
            ->where('requires_manual_review', false)->orderBy('sort_order')->orderBy('id')->get()
            ->first(fn (PaymentMethod $method): bool =>
                PaymentMethodService::currencyAllowed($method,$currency,existingOrder:true)
                && ($method->minimum_total === null || $amount >= Money::toMinor((string) $method->minimum_total, $currency))
                && ($method->maximum_total === null || $amount <= Money::toMinor((string) $method->maximum_total, $currency)));
    }

    private function linkedCustomerUnavailable(DirectInvoice $invoice): bool
    {
        if ($invoice->user_id === null) {
            // Guest invoice is allowed only when no account-bound artwork approval
            // is required, enforced at issue and checked again before collection.
            return $invoice->items()->get()->contains(fn ($item) =>
                (bool) data_get($item->product_snapshot, 'artwork_upload_required', false)
                || filled(data_get($item->attachment, 'path')));
        }
        $customer = $invoice->user()->first();

        return ! $customer || ! $customer->isCustomer() || $customer->email_verified_at === null;
    }

    private function catalogAvailabilityIssue(DirectInvoice $invoice): bool
    {
        $quantities = $invoice->items()->where('source_type', 'catalogue')->get()->groupBy('product_id');
        foreach ($quantities as $productId => $lines) {
            $product = Product::query()->published()->lockForUpdate()->find($productId);
            if (! $product || ($product->track_inventory && ! $product->allow_backorder && $lines->sum('quantity') > $product->stock_quantity)) {
                return true;
            }
        }

        return false;
    }
}
