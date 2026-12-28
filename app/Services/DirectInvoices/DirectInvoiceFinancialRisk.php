<?php

namespace App\Services\DirectInvoices;

use App\Models\DirectInvoicePayment;
use App\Payments\StripeIdentity;
use Illuminate\Support\Facades\DB;

final class DirectInvoiceFinancialRisk
{
    /** Ingest only after the existing Stripe signature/mode/account checks. */
    public function fromVerifiedWebhook(string $eventId, string $type, array $object): void
    {
        $mode = StripeIdentity::apiMode();
        if (! $this->financialEvent($type) || ! $mode) {
            return;
        }
        $intent = DirectInvoiceStripeGateway::validIntent($object['payment_intent'] ?? null)
            ? $object['payment_intent'] : null;
        $charge = $type === 'charge.refunded' ? ($object['id'] ?? null) : ($object['charge'] ?? null);
        $objectId = is_string($object['id'] ?? null) && preg_match('/^(?:re|ch|dp)_[a-zA-Z0-9]{3,180}$/D', $object['id']) ? $object['id'] : null;
        $this->mark('event:'.hash('sha256', $eventId), $mode, $intent, $this->validCharge($charge) ? $charge : null,
            $objectId, str_starts_with($type, 'charge.dispute.') ? 'provider_dispute' : 'provider_refund_review');
    }

    /** Resolve an unknown charge identity only from a provider-authenticated response. */
    public function resolvedCharge(string $chargeId, string $intent, string $riskKey, string $reason): void
    {
        $mode = StripeIdentity::apiMode();
        if (! $mode || ! $this->validCharge($chargeId) || ! DirectInvoiceStripeGateway::validIntent($intent)) {
            return;
        }
        $this->resolveMatchingCharge($mode, $chargeId, $intent);
        $objectId = str_starts_with($riskKey, 'refund:') ? substr($riskKey, strlen('refund:')) : null;
        if (is_string($objectId) && preg_match('/^re_[a-zA-Z0-9]{3,180}$/D', $objectId)) {
            DB::table('direct_invoice_provider_holds')->where('provider_mode', $mode)
                ->where('provider_object_id', $objectId)->whereNull('provider_payment_id')
                ->update(['provider_payment_id' => $intent, 'charge_id' => $chargeId]);
        }
        // The provider may return a refund that was not present on the webhook.
        $this->mark('resolved:'.hash('sha256', $riskKey), $mode, $intent, $chargeId, $objectId, $reason);
    }

    public function resolveMatchingCharge(string $mode, string $chargeId, string $intent): void
    {
        DB::table('direct_invoice_provider_holds')->where('provider_mode', $mode)
            ->where('charge_id', $chargeId)->whereNull('provider_payment_id')
            ->update(['provider_payment_id' => $intent]);
    }

    public function hasUnresolvedCharge(DirectInvoicePayment $payment): bool
    {
        // A charge in this attempt window is first resolved against the
        // captured PaymentIntent's authenticated latest_charge reference.
        return DB::table('direct_invoice_provider_holds')
            ->where('provider_mode', $payment->provider_mode)
            ->whereNull('provider_payment_id')->whereNotNull('charge_id')
            ->where('received_at', '>=', $payment->created_at)->exists();
    }

    public function hasRisk(DirectInvoicePayment $payment, string $intent, ?string $verifiedCharge = null): bool
    {
        if (! DirectInvoiceStripeGateway::validIntent($intent)) {
            return true;
        }

        return DB::table('direct_invoice_provider_holds')
            ->where('provider_mode', $payment->provider_mode)
            ->where(function ($query) use ($intent, $verifiedCharge): void {
                $query->where('provider_payment_id', $intent);
                if ($verifiedCharge !== null) {
                    $query->orWhere('charge_id', $verifiedCharge);
                }
            })->exists();
    }

    public function invoiceHasRisk(int $invoiceId): bool
    {
        foreach (DirectInvoicePayment::query()->where('direct_invoice_id', $invoiceId)
            ->whereNotNull('provider_payment_id')->get() as $payment) {
            if ($this->hasRisk($payment, $payment->provider_payment_id)) {
                return true;
            }
        }

        return false;
    }

    private function mark(string $key, string $mode, ?string $intent, ?string $charge, ?string $objectId, string $reason): void
    {
        // Provider identifiers only; no customer details or raw payload.
        DB::table('direct_invoice_provider_holds')->insertOrIgnore([
            'risk_key' => $key, 'provider_mode' => $mode, 'provider_payment_id' => $intent,
            'charge_id' => $charge, 'provider_object_id' => $objectId, 'reason' => $reason, 'received_at' => now(),
        ]);
    }

    private function financialEvent(string $type): bool
    {
        return in_array($type, ['refund.created', 'refund.updated', 'refund.failed', 'charge.refund.updated', 'charge.refunded'], true)
            || str_starts_with($type, 'charge.dispute.');
    }

    private function validCharge(mixed $id): bool
    {
        return is_string($id) && preg_match('/^ch_[a-zA-Z0-9]{3,180}$/D', $id) === 1;
    }
}
