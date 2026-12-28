<?php

namespace App\Services\Invoices;

use App\Models\DirectInvoice;

final class DirectInvoiceTokenService
{
    /** Caller must hold the invoice row lock; renew only after expiry. */
    public function renew(DirectInvoice $invoice): void
    {
        $token = bin2hex(random_bytes(32));
        $invoice->forceFill([
            'token_hash' => hash('sha256', $token),
            'token_cipher' => $token,
            'token_expires_at' => now()->addDays(30),
        ]);
    }

    public function resolve(string $token): ?DirectInvoice
    {
        if (! preg_match('/^[a-f0-9]{64}$/D', $token)) {
            return null;
        }

        return DirectInvoice::query()->where('token_hash', hash('sha256', $token))
            ->whereNotNull('issued_at')->whereNull('cancelled_at')
            ->where('token_expires_at', '>', now())->first();
    }

    public function url(DirectInvoice $invoice): ?string
    {
        if (! $invoice->issued_at || $invoice->cancelled_at || ! $invoice->token_expires_at?->isFuture()
            || ! $invoice->token_cipher || ! is_string($invoice->token_hash)
            || ! hash_equals($invoice->token_hash, hash('sha256', $invoice->token_cipher))) {
            return null;
        }

        return route('direct-invoices.token', ['token' => $invoice->token_cipher]);
    }
}
