<?php

namespace Tests\Feature;

use App\Contracts\EmailService;
use App\Data\EmailMessage;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Tests\TestCase;

final class MailConfigurationReliabilityTest extends TestCase
{
    public function test_blank_smtp_url_keeps_individual_smtp_fields(): void
    {
        $this->configureSmtp(['MAIL_URL' => '', 'MAIL_HOST' => 'mail.example.test', 'MAIL_PORT' => '2526']);

        $transport = Mail::mailer('smtp')->getSymfonyTransport();
        $this->assertInstanceOf(EsmtpTransport::class, $transport);
        $this->assertSame('mail.example.test', $transport->getStream()->getHost());
        $this->assertSame(2526, $transport->getStream()->getPort());
    }

    public function test_smtps_url_resolves_the_smtp_driver_with_tls(): void
    {
        $this->configureSmtp(['MAIL_URL' => 'smtps://mail.example.test', 'MAIL_HOST' => 'ignored.example.test']);

        $transport = Mail::mailer('smtp')->getSymfonyTransport();
        $this->assertInstanceOf(EsmtpTransport::class, $transport);
        $this->assertSame('mail.example.test', $transport->getStream()->getHost());
        $this->assertSame(465, $transport->getStream()->getPort());
        $this->assertTrue($transport->getStream()->isTLS());
    }

    public function test_diagnostics_refuses_a_log_backup_without_sending(): void
    {
        Mail::fake();
        config()->set([
            'transactional_email.enabled' => true,
            'transactional_email.mailer' => 'failover',
            'mail.mailers.failover.mailers' => ['smtp', 'log'],
        ]);
        $this->artisan('email:diagnose', ['--send' => 'owned@example.test'])
            ->expectsOutput('Transactional email uses a non-delivery mailer. Configure SMTP or another real provider.')
            ->assertExitCode(1);
        Mail::assertNothingSent();
    }

    public function test_diagnostics_refuses_a_disabled_mailer_without_sending(): void
    {
        Mail::fake();
        config()->set('transactional_email.enabled', false);
        $this->artisan('email:diagnose', ['--send' => 'owned@example.test'])
            ->expectsOutput('TRANSACTIONAL_EMAIL_ENABLED is false.')
            ->assertExitCode(1);
        Mail::assertNothingSent();
    }

    public function test_local_auth_email_cannot_be_counted_as_delivered_by_the_log_mailer(): void
    {
        $this->app['env'] = 'local';
        Mail::fake();
        config()->set(['transactional_email.enabled' => true, 'transactional_email.mailer' => 'log']);

        try {
            app(EmailService::class)->sendNow(new EmailMessage(
                key: 'customer.pre-registration-code',
                recipients: [['email' => 'customer@example.test']],
                subject: 'Verify email',
                heading: 'Verify email',
            ));
            $this->fail('Log mail must not count as a local inbox delivery.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('non-delivery mailer', $exception->getMessage());
        }
        Mail::assertNothingSent();
    }

    /** @param array<string, string> $values */
    private function configureSmtp(array $values): void
    {
        $saved = [];
        foreach ($values as $key => $value) {
            $saved[$key] = [$_ENV[$key] ?? null, $_SERVER[$key] ?? null, getenv($key)];
            $_ENV[$key] = $_SERVER[$key] = $value;
            putenv("$key=$value");
        }

        try {
            config()->set('mail.mailers.smtp', (require config_path('mail.php'))['mailers']['smtp']);
            Mail::purge('smtp');
        } finally {
            foreach ($saved as $key => [$env, $server, $process]) {
                if ($env === null) { unset($_ENV[$key]); } else { $_ENV[$key] = $env; }
                if ($server === null) { unset($_SERVER[$key]); } else { $_SERVER[$key] = $server; }
                putenv($process === false ? $key : "$key=$process");
            }
        }
    }
}
