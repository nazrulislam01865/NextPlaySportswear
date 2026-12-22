<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SecurityPreflightTest extends TestCase
{
    public function test_preflight_passes_without_contacting_services_or_printing_synthetic_credentials(): void
    {
        $this->configureSyntheticProduction();

        $this->artisan('nextplay:security:preflight')
            ->expectsOutput('Configuration checks passed. Separately verify TLS, actual cookies, database grants, MFA and backups on staging.')
            ->doesntExpectOutput('synthetic-fixture-password')
            ->assertSuccessful();
    }

    public function test_preflight_rejects_unsafe_configuration_without_showing_values(): void
    {
        $this->configureSyntheticProduction();
        config([
            'app.debug' => true,
            'session.secure' => false,
            'database.connections.mysql.username' => 'root',
            'payments.gateways.stripe.enabled' => true,
            'payments.gateways.stripe.webhook_secret' => null,
        ]);

        $this->artisan('nextplay:security:preflight')
            ->expectsOutput('Disable application debug output.')
            ->expectsOutput('Require Secure, HttpOnly and an approved SameSite value for the session cookie.')
            ->expectsOutput('Use a dedicated password-authenticated runtime database account, not a default administrator.')
            ->expectsOutput('Complete Stripe configuration or keep the gateway disabled.')
            ->doesntExpectOutput('synthetic-fixture-password')
            ->assertFailed();
    }

    public function test_stripe_preflight_checks_key_family_in_production_and_explicit_sandbox(): void
    {
        $this->configureSyntheticProduction();
        config([
            'payments.gateways.stripe.enabled' => true,
            'payments.gateways.stripe.secret_key' => 'sk_test_fixture',
            'payments.gateways.stripe.publishable_key' => 'pk_test_fixture',
            'payments.gateways.stripe.webhook_secret' => 'whsec_fixture',
        ]);

        $this->artisan('nextplay:security:preflight')
            ->expectsOutput('Stripe credential types or modes do not match the selected release environment.')
            ->assertFailed();

        $this->artisan('nextplay:security:preflight', ['--stripe-sandbox' => true])
            ->assertSuccessful();

        config()->set('payments.gateways.stripe.publishable_key', 'pk_live_fixture');
        $this->artisan('nextplay:security:preflight', ['--stripe-sandbox' => true])
            ->expectsOutput('Stripe credential types or modes do not match the selected release environment.')
            ->doesntExpectOutput('sk_test_fixture')
            ->assertFailed();
    }

    private function configureSyntheticProduction(): void
    {
        Http::preventStrayRequests();
        $this->app->detectEnvironment(fn () => 'production');
        config([
            'app.debug' => false,
            'app.url' => 'https://shop.example.test',
            'session.secure' => true,
            'session.http_only' => true,
            'session.same_site' => 'lax',
            'database.default' => 'mysql',
            'database.connections.mysql.url' => null,
            'database.connections.mysql.username' => 'example_runtime',
            'database.connections.mysql.password' => 'synthetic-fixture-password',
            'security.email_verification.enabled' => true,
            'payments.gateways.stripe.enabled' => false,
            'flowtrack.enabled' => false,
        ]);
    }
}
