<?php

namespace App\Console\Commands;

use App\Payments\StripeIdentity;
use Illuminate\Console\Command;
use Illuminate\Support\ConfigurationUrlParser;
use Throwable;

final class SecurityPreflight extends Command
{
    protected $signature = 'nextplay:security:preflight {--stripe-sandbox : Expect Stripe test-mode keys on isolated production-like staging}';

    protected $description = 'Check production security settings without connecting to services or displaying credential values';

    public function handle(): int
    {
        if (! app()->environment('production')) {
            $this->warn('This check is for the effective production configuration. Nothing was checked or connected.');

            return self::INVALID;
        }

        $failures = [];
        if (config('app.debug')) {
            $failures[] = 'Disable application debug output.';
        }
        if (! filled(config('app.key'))) {
            $failures[] = 'Configure the existing production application key securely.';
        }
        if (parse_url((string) config('app.url'), PHP_URL_SCHEME) !== 'https') {
            $failures[] = 'Set an HTTPS application URL.';
        }

        if (config('session.secure') !== true || config('session.http_only') !== true
            || ! in_array(config('session.same_site'), ['lax', 'strict'], true)) {
            $failures[] = 'Require Secure, HttpOnly and an approved SameSite value for the session cookie.';
        }

        $connection = (string) config('database.default');
        try {
            $configured = config('database.connections.'.$connection, []);
            $database = (new ConfigurationUrlParser)->parseConfiguration($configured);
            if (in_array($database['driver'] ?? null, ['mysql', 'mariadb', 'pgsql', 'sqlsrv'], true)) {
                $identity = strtolower(trim((string) ($database['username'] ?? '')));
                if (in_array($identity, ['', 'root', 'postgres', 'sa'], true) || ! filled($database['password'] ?? null)) {
                    $failures[] = 'Use a dedicated password-authenticated runtime database account, not a default administrator.';
                }
            } else {
                $this->warn('Confirm the expected database engine and protection settings independently.');
            }
        } catch (Throwable) {
            $failures[] = 'Review the configured database connection format.';
        }

        if (config('payments.gateways.stripe.enabled')) {
            $secret = (string) config('payments.gateways.stripe.secret_key');
            $publishable = (string) config('payments.gateways.stripe.publishable_key');
            $signing = (string) config('payments.gateways.stripe.webhook_secret');
            $mode = $this->option('stripe-sandbox') ? 'test' : 'live';

            if (! filled($secret) || ! filled($publishable) || ! filled($signing)) {
                $failures[] = 'Complete Stripe configuration or keep the gateway disabled.';
            } elseif (! preg_match('/^pk_'.$mode.'_[A-Za-z0-9_]+$/D', $publishable)
                || StripeIdentity::apiMode() !== $mode || ! StripeIdentity::hasSigningSecret()) {
                $failures[] = 'Stripe credential types or modes do not match the selected release environment.';
            }

            if (! StripeIdentity::validCheckoutHost(config('payments.gateways.stripe.checkout_host'))) {
                $failures[] = 'Configure a single valid HTTPS Stripe Checkout hostname.';
            }
        } elseif (config('storefront.checkout_enabled')) {
            $this->warn('Storefront checkout is open but Stripe is disabled; verify the intended checkout policy.');
        }

        if (config('flowtrack.enabled') && (! filled(config('flowtrack.token'))
            || parse_url((string) config('flowtrack.base_url'), PHP_URL_SCHEME) !== 'https')) {
            $failures[] = 'Use a configured integration credential and HTTPS or keep the integration disabled.';
        }

        if (! config('security.email_verification.enabled')) {
            $this->warn('Signed-link email verification is off. Confirm the registration OTP and legacy-account policy.');
        }

        foreach ($failures as $failure) {
            $this->error($failure);
        }

        if ($failures !== []) {
            $this->error('Preflight failed. No service was contacted.');

            return self::FAILURE;
        }

        $this->info('Configuration checks passed. Separately verify TLS, actual cookies, database grants, MFA and backups on staging.');

        return self::SUCCESS;
    }
}
