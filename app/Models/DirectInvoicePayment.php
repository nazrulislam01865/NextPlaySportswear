<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class DirectInvoicePayment extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['checkout_url', 'idempotency_key', 'provider_session_id', 'provider_payment_id'];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer', 'refunded_minor' => 'integer',
            'review_required' => 'boolean', 'checkout_url' => 'encrypted',
            'expires_at' => 'datetime', 'paid_at' => 'datetime',
            'terms_accepted_at' => 'datetime', 'last_reconciled_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $payment): void {
            if ($payment->isDirty(['direct_invoice_id', 'payment_method_id', 'idempotency_key', 'currency', 'amount_minor', 'provider_mode', 'terms_accepted_at'])) {
                throw new \LogicException('Established invoice attempt identity and amount cannot be changed.');
            }
            if ($payment->getOriginal('status') === 'paid' && $payment->isDirty(['status', 'paid_at', 'provider_session_id', 'provider_payment_id', 'order_payment_id'])) {
                // Only the first settlement may attach the order receipt, atomically.
                if (! ($payment->getOriginal('order_payment_id') === null && $payment->isDirty('order_payment_id') && ! $payment->isDirty(['status', 'paid_at', 'provider_session_id', 'provider_payment_id']))) {
                    throw new \LogicException('A confirmed invoice receipt cannot be rewritten.');
                }
            }
        });
        static::deleting(fn () => throw new \LogicException('Invoice payment records cannot be deleted.'));
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(DirectInvoice::class, 'direct_invoice_id');
    }

    public function orderPayment(): BelongsTo
    {
        return $this->belongsTo(OrderPayment::class);
    }
}
