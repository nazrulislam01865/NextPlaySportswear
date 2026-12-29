<?php

namespace App\Services\DirectInvoices;

use App\Models\DirectInvoice;
use App\Models\DirectInvoicePayment;
use App\Payments\Exceptions\PaymentGatewayException;
use App\Payments\Gateways\StripeGateway;
use App\Payments\PaymentGatewayManager;
use App\Payments\StripeIdentity;
use App\Payments\StripePresentmentCurrencies;
use Stripe\Checkout\Session;
use Stripe\StripeClient;
use Throwable;

/** Reuse the established Stripe account, mode and redirect boundary. Never store card details. */
final class DirectInvoiceStripeGateway
{
    public function __construct(private readonly PaymentGatewayManager $gateways)
    {
    }

    public function configured(): bool
    {
        return $this->configurationIssue() === null;
    }

    /** Admin-only readiness explanation; never include keys or provider errors. */
    public function configurationIssue(): ?string
    {
        try {
            $gateway = $this->gateways->gateway('stripe');
            if (! $gateway instanceof StripeGateway || ! $gateway->configured()) {
                return 'The central Stripe gateway is not ready. Check Stripe activation, credential and webhook configuration, SDK availability and TLS verification.';
            }
            // Local Stripe test mode can use localhost HTTP. Actual invoices must
            // be issued and returned over a configured HTTPS storefront.
            if (app()->isProduction() || StripeIdentity::apiMode() === 'live') {
                if (parse_url((string) config('app.url'), PHP_URL_SCHEME) !== 'https') {
                    return 'Invoice payments require an HTTPS storefront. Configure APP_URL as the secure public website URL.';
                }
                if (parse_url(route('direct-invoices.return'), PHP_URL_SCHEME) !== 'https') {
                    return 'The generated invoice return URL is not HTTPS. Check the website HTTPS and trusted reverse-proxy configuration.';
                }
            }

            return null;
        } catch (PaymentGatewayException) {
            return 'The central Stripe gateway is not ready. Check the existing Stripe gateway registration and configuration.';
        }
    }

    /** @return array<string,mixed> Only non-sensitive, verified session facts. */
    public function create(DirectInvoice $invoice, DirectInvoicePayment $payment): array
    {
        $this->assertConfigured($payment);
        // Recheck initiation policy before any provider request. This policy is deliberately
        // absent from retrieve(), signed-session verification and historical financial events.
        if ($payment->currency !== $invoice->currency
            || ! StripePresentmentCurrencies::accepts($payment->currency)) {
            throw new PaymentGatewayException('This invoice currency cannot start a new Stripe payment.');
        }
        $metadata = [
            'direct_invoice_id' => (string) $invoice->id,
            'direct_invoice_number' => (string) $invoice->number,
            'direct_invoice_payment_id' => (string) $payment->id,
        ];

        try {
            $session = $this->client()->checkout->sessions->create([
                'mode' => 'payment',
                // Present exactly the agreed invoice currency; never use Stripe Adaptive Pricing.
                'adaptive_pricing' => ['enabled' => false],
                'client_reference_id' => $invoice->number,
                'customer_email' => $invoice->customer_email,
                'success_url' => route('direct-invoices.return').'?session_id={CHECKOUT_SESSION_ID}',
                'cancel_url' => route('direct-invoices.show', ['number' => $invoice->number]),
                // Stable parameters are essential when retrying an uncertain request.
                'expires_at' => $payment->expires_at->timestamp,
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => strtolower($payment->currency),
                        'unit_amount' => $payment->amount_minor,
                        'product_data' => ['name' => 'NextPlay invoice '.$invoice->number],
                    ],
                ]],
                'metadata' => $metadata,
                'payment_intent_data' => ['metadata' => $metadata],
            ], ['idempotency_key' => $payment->idempotency_key]);
            $facts = $this->facts($session);
            $this->assertSession($invoice, $payment, $facts);
            if (! StripeIdentity::validCheckoutUrl($facts['url'])) {
                throw new PaymentGatewayException('Stripe returned an unexpected checkout destination.');
            }
            return $facts;
        } catch (Throwable) {
            // Provider errors may include request data; never propagate raw details.
            throw new PaymentGatewayException('Stripe could not start secure invoice checkout; its status must be verified before retrying.');
        }
    }

    /** @return array<string,mixed> */
    public function retrieve(DirectInvoice $invoice, DirectInvoicePayment $payment): array
    {
        $this->assertConfigured($payment);
        if (! StripeIdentity::validSessionId($payment->provider_session_id)) {
            throw new PaymentGatewayException('Invoice payment does not have a verifiable Stripe Session.');
        }
        try {
            $facts = $this->facts($this->client()->checkout->sessions->retrieve($payment->provider_session_id, []));
            $this->assertSession($invoice, $payment, $facts);
            return $facts;
        } catch (Throwable) {
            throw new PaymentGatewayException('Stripe invoice payment status could not be reconciled.');
        }
    }

    /** Validate signed Checkout session payloads and fetched sessions identically. */
    public function assertSession(DirectInvoice $invoice, DirectInvoicePayment $payment, array $facts): void
    {
        if ($payment->currency !== $invoice->currency
            || ! StripeIdentity::validSessionId($facts['id'] ?? null)
            || $payment->provider_mode !== StripeIdentity::apiMode()
            || ($payment->provider_session_id && $payment->provider_session_id !== $facts['id'])
            || ($facts['mode'] ?? null) !== 'payment'
            || (string) data_get($facts, 'metadata.direct_invoice_id', '') !== (string) $invoice->id
            || (string) data_get($facts, 'metadata.direct_invoice_number', '') !== (string) $invoice->number
            || (string) data_get($facts, 'metadata.direct_invoice_payment_id', '') !== (string) $payment->id
            || ($facts['client_reference_id'] ?? null) !== $invoice->number
            || ! is_int($facts['amount_total'] ?? null)
            || $facts['amount_total'] !== $payment->amount_minor
            || strtoupper((string) ($facts['currency'] ?? '')) !== $payment->currency
            || ($payment->provider_payment_id && filled($facts['payment_intent'] ?? null)
                && $payment->provider_payment_id !== $facts['payment_intent'])) {
            throw new PaymentGatewayException('Stripe invoice Session does not match the stored identity and amount.');
        }
        if (filled($facts['payment_intent'] ?? null)
            && ! self::validIntent($facts['payment_intent'])) {
            throw new PaymentGatewayException('Stripe invoice PaymentIntent identity is invalid.');
        }
    }

    /** Only needed when an earlier signed event could be related but lists Charge ID alone. */
    public function verifiedLatestCharge(DirectInvoicePayment $payment, string $intent): string
    {
        $this->assertConfigured($payment);
        if (! self::validIntent($intent)) {
            throw new PaymentGatewayException('Invalid invoice PaymentIntent.');
        }
        try {
            $remote = $this->client()->paymentIntents->retrieve($intent, []);
            if ($remote->id !== $intent || ! StripeIdentity::matchesMode($remote->livemode ?? null)
                || $remote->status !== 'succeeded' || ! is_int($remote->amount_received)
                || $remote->amount_received !== $payment->amount_minor
                || strtoupper((string) $remote->currency) !== $payment->currency
                || (string) ($remote->metadata?->direct_invoice_payment_id ?? '') !== (string) $payment->id
                || (string) ($remote->metadata?->direct_invoice_id ?? '') !== (string) $payment->direct_invoice_id
                || ! is_string($remote->latest_charge) || ! preg_match('/^ch_[a-zA-Z0-9]{3,180}$/D', $remote->latest_charge)) {
                throw new PaymentGatewayException('Invoice PaymentIntent charge identity mismatch.');
            }

            return $remote->latest_charge;
        } catch (Throwable) {
            throw new PaymentGatewayException('A prior provider financial event needs charge verification.');
        }
    }

    public static function validIntent(mixed $value): bool
    {
        return is_string($value) && preg_match('/^pi_[a-zA-Z0-9_]{3,180}$/D', $value) === 1;
    }

    private function facts(Session $session): array
    {
        if (! StripeIdentity::matchesMode($session->livemode ?? null)) {
            throw new PaymentGatewayException('Stripe invoice mode mismatch.');
        }
        return [
            'id' => $session->id, 'mode' => $session->mode, 'status' => $session->status,
            'payment_status' => $session->payment_status, 'payment_intent' => $session->payment_intent,
            'amount_total' => $session->amount_total, 'currency' => $session->currency,
            'client_reference_id' => $session->client_reference_id,
            'metadata' => $session->metadata?->toArray() ?? [], 'url' => $session->url,
        ];
    }

    private function assertConfigured(DirectInvoicePayment $payment): void
    {
        if (! $this->configured() || $payment->provider_mode !== StripeIdentity::apiMode()) {
            throw new PaymentGatewayException('Stripe invoice payments are not configured in the matching mode.');
        }
    }

    private function client(): StripeClient
    {
        $gateway = $this->gateways->gateway('stripe');
        if (! $gateway instanceof StripeGateway) {
            throw new PaymentGatewayException('The registered Stripe gateway does not support invoice checkout.');
        }

        return $gateway->client();
    }
}
