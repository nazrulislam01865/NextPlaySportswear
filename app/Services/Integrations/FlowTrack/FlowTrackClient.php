<?php

namespace App\Services\Integrations\FlowTrack;

use App\Exceptions\Integrations\FlowTrackIntegrationException;
use App\Models\BulkQuoteRequest;
use App\Models\Order;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final class FlowTrackClient
{
    public function __construct(
        private readonly FlowTrackOrderPayloadFactory $orderPayloadFactory,
        private readonly FlowTrackInquiryPayloadFactory $inquiryPayloadFactory,
    ) {
    }

    /** @return array<string, mixed> */
    public function health(): array
    {
        return $this->healthAt('health', 'FlowTrack order health check');
    }

    /** @return array<string, mixed> */
    public function inquiryHealth(): array
    {
        return $this->healthAt('inquiry_health', 'FlowTrack Inquiry health check');
    }

    /** @return array<string, mixed> */
    public function sendOrder(Order $order): array
    {
        $this->assertConfigured();

        $freshOrder = Order::query()
            ->withTrashed()
            ->with('items')
            ->findOrFail($order->id);

        if ($freshOrder->direct_invoice_id !== null && ($freshOrder->trashed() || $freshOrder->payment_status !== 'paid'
            || $freshOrder->invoiceFinanceHold() || in_array($freshOrder->status, ['cancelled', 'on_hold'], true))) {
            throw new FlowTrackIntegrationException('Direct-invoice order is held pending full settlement or review.');
        }
        $payload = $this->orderPayloadFactory->make($freshOrder);
        $idempotencyKey = trim((string) ($freshOrder->idempotency_key ?: 'nextplay-order-'.$freshOrder->id));

        try {
            $response = $this->request()
                ->withHeaders(['Idempotency-Key' => $idempotencyKey])
                ->post($this->endpoint('orders'), $payload);
        } catch (ConnectionException $exception) {
            throw new FlowTrackIntegrationException(
                'Could not connect to FlowTrack while sending order '.$freshOrder->order_number.'.',
                previous: $exception,
            );
        }

        return $this->validatedJsonResponse($response, 'FlowTrack order receiver');
    }

    /** @return array<string, mixed> */
    public function sendInquiry(BulkQuoteRequest $quote): array
    {
        $this->assertConfigured();

        $freshQuote = BulkQuoteRequest::query()
            ->with('user')
            ->findOrFail($quote->id);

        $payload = $this->inquiryPayloadFactory->make($freshQuote);
        if ($freshQuote->flowtrack_source_inquiry_id !== null) {
            $payload['flowtrack_inquiry_id'] = (int) $freshQuote->flowtrack_source_inquiry_id;
        }
        $idempotencyKey = $this->inquiryPayloadFactory->idempotencyKey($freshQuote);

        try {
            $response = $this->request()
                ->withHeaders(['Idempotency-Key' => $idempotencyKey])
                ->post($this->endpoint($freshQuote->flowtrack_source_inquiry_id !== null ? 'reverse_bulk_updates' : 'inquiries'), $payload);
        } catch (ConnectionException $exception) {
            throw new FlowTrackIntegrationException(
                'Could not connect to FlowTrack while sending bulk quote '.$freshQuote->reference.'.',
                previous: $exception,
            );
        }

        return $this->validatedJsonResponse($response, 'FlowTrack Inquiry receiver');
    }

    /** @return array<string, mixed> */
    public function sendArtworkReview(array $payload): array
    {
        $this->assertConfigured();
        try {
            $response = $this->request()->post(
                rtrim((string) config('flowtrack.base_url'), '/').'/api/integrations/nextplay/artwork-reviews',
                $payload,
            );
        } catch (ConnectionException $exception) {
            throw new FlowTrackIntegrationException('Could not deliver artwork review to FlowTracker.', previous: $exception);
        }
        return $this->validatedJsonResponse($response, 'FlowTracker artwork review');
    }

    /** @return array<string, mixed> */
    private function healthAt(string $endpoint, string $context): array
    {
        $this->assertConfigured();

        try {
            $response = $this->request()->get($this->endpoint($endpoint));
        } catch (ConnectionException $exception) {
            throw new FlowTrackIntegrationException(
                'Could not connect to the configured FlowTrack endpoint.',
                previous: $exception,
            );
        }

        return $this->validatedJsonResponse($response, $context);
    }

    private function request(): PendingRequest
    {
        return Http::acceptJson()
            ->asJson()
            ->withoutRedirecting()
            ->withToken(trim((string) config('flowtrack.token')))
            ->connectTimeout((int) config('flowtrack.http.connect_timeout', 2))
            ->timeout((int) config('flowtrack.http.timeout', 10));
    }

    private function endpoint(string $name): string
    {
        $path = trim((string) config("flowtrack.endpoints.$name"));
        if ($path === '') {
            throw new FlowTrackIntegrationException('FlowTrack endpoint ['.$name.'] is not configured.');
        }

        return rtrim((string) config('flowtrack.base_url'), '/')
            .'/'.ltrim($path, '/');
    }

    private function assertConfigured(): void
    {
        if (! (bool) config('flowtrack.enabled')) {
            throw new FlowTrackIntegrationException('FlowTrack integration is disabled in NextPlay.');
        }

        if (app()->environment('production')
            && ! str_starts_with(strtolower((string) config('flowtrack.base_url')), 'https://')) {
            throw new FlowTrackIntegrationException('FlowTrack must use HTTPS in production.');
        }

        if (trim((string) config('flowtrack.base_url')) === '') {
            throw new FlowTrackIntegrationException('FLOWTRACK_BASE_URL is not configured.');
        }

        if (trim((string) config('flowtrack.token')) === '') {
            throw new FlowTrackIntegrationException('FLOWTRACK_INTEGRATION_TOKEN is not configured.');
        }
    }

    /** @return array<string, mixed> */
    private function validatedJsonResponse(Response $response, string $context): array
    {
        $json = $response->json();

        if (! $response->successful() || ! is_array($json) || ($json['ok'] ?? false) !== true) {
            // Remote messages or HTML can include order/customer details. Keep a
            // useful known operator hint without persisting arbitrary response text.
            $hint = ($json['message'] ?? null) === 'No active complete Order workflow.'
                ? 'No active complete Order workflow.'
                : 'Check the integration service for details.';

            throw new FlowTrackIntegrationException(sprintf(
                '%s failed with HTTP %d: %s', $context, $response->status(), $hint,
            ));
        }

        return $json;
    }
}
