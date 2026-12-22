<?php

namespace Tests\Feature\Integrations;

use App\Exceptions\Integrations\FlowTrackIntegrationException;
use App\Http\Middleware\VerifyFlowTrackIntegration;
use App\Services\FlowTrackBrandingPublisher;
use App\Jobs\Integrations\NotifyFlowTrackCatalogChange;
use App\Services\Integrations\FlowTrack\FlowTrackClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class FlowTrackDiagnosticPrivacyTest extends TestCase
{
    public function test_remote_error_is_represented_by_operation_and_status_only(): void
    {
        config(['flowtrack.enabled' => true, 'flowtrack.token' => 'synthetic', 'flowtrack.base_url' => 'https://integration.example.test']);
        Http::preventStrayRequests();
        Http::fake(['integration.example.test/*' => Http::response(['message' => 'Synthetic reference: example@example.test'], 422)]);

        try {
            app(FlowTrackClient::class)->health();
            self::fail('A failed response must not be accepted.');
        } catch (FlowTrackIntegrationException $exception) {
            self::assertSame('FlowTrack order health check failed with HTTP 422: Check the integration service for details.', $exception->getMessage());
        }
    }

    public function test_production_branding_requires_https_before_sending(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['flowtrack.enabled' => true, 'flowtrack.token' => 'synthetic', 'flowtrack.base_url' => 'http://integration.example.test']);
        Http::fake();
        self::assertFalse(app(FlowTrackBrandingPublisher::class)->publish());
        Http::assertNothingSent();
    }

    public function test_production_catalog_event_requires_https_before_sending(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['flowtrack.catalog_events_enabled' => true, 'flowtrack.token' => 'synthetic', 'flowtrack.base_url' => 'http://integration.example.test']);
        Http::fake();
        try {
            (new NotifyFlowTrackCatalogChange('product', 1))->handle();
            self::fail('Production callback must require HTTPS.');
        } catch (\RuntimeException $exception) {
            self::assertSame('FlowTracker catalog callback requires HTTPS.', $exception->getMessage());
        }
        Http::assertNothingSent();
    }

    public function test_every_declared_flowtrack_api_route_has_integration_auth_and_throttle(): void
    {
        $count = 0;
        foreach (Route::getRoutes() as $route) {
            if (!str_starts_with($route->uri(), 'api/integrations/flowtrack/')) {
                continue;
            }
            $count++;
            self::assertContains(VerifyFlowTrackIntegration::class, $route->gatherMiddleware(), $route->uri());
            self::assertNotEmpty(array_filter($route->gatherMiddleware(), fn ($m) => str_starts_with($m, 'throttle:')), $route->uri());
        }
        self::assertGreaterThan(0, $count);
    }
}
