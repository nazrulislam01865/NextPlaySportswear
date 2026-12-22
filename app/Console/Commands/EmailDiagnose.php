<?php

namespace App\Console\Commands;

use App\Contracts\EmailService;
use App\Data\EmailMessage;
use App\Services\Email\MailDeliveryConfiguration;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

final class EmailDiagnose extends Command
{
    protected $signature = 'email:diagnose
        {--send= : Send a real transactional test email to your own test inbox}';

    protected $description = 'Check mail configuration without sending; optionally test delivery to your own inbox.';

    public function handle(EmailService $emails, MailDeliveryConfiguration $configuration): int
    {
        $mailer = $configuration->mailerName();
        $mode = strtolower(trim((string) config('transactional_email.delivery.mode', 'after_response')));
        $transport = (string) config('mail.mailers.'.$mailer.'.transport', 'missing');

        $this->table(['Setting', 'Value'], [
            ['Application environment', app()->environment()],
            ['Configuration cached', app()->configurationIsCached() ? 'yes' : 'no'],
            ['Transactional email enabled', $emails->enabled() ? 'yes' : 'no'],
            ['Delivery mode', $mode],
            ['Signed email verification sends synchronously', config('transactional_email.critical.email_verification_sync') ? 'yes' : 'no'],
            ['Password reset sends synchronously', config('transactional_email.critical.password_reset_sync') ? 'yes' : 'no'],
            ['Mailer', $mailer ?: '(missing)'],
            ['Transport', $transport],
            ['SMTP URL configured', filled(config('mail.mailers.smtp.url')) ? 'yes' : 'no'],
            ['SMTP username field configured', filled(config('mail.mailers.smtp.username')) ? 'yes' : 'no'],
            ['SMTP password field configured', filled(config('mail.mailers.smtp.password')) ? 'yes' : 'no'],
            ['E2A API key configured', filled(config('mail.mailers.e2a.api_key')) ? 'yes' : 'no'],
        ]);

        try {
            if (! $emails->enabled()) {
                throw new RuntimeException('TRANSACTIONAL_EMAIL_ENABLED is false.');
            }
            if (! in_array($mode, ['after_response', 'queue', 'sync'], true)) {
                throw new RuntimeException('TRANSACTIONAL_EMAIL_DELIVERY_MODE must be after_response, queue, or sync.');
            }
            $configuration->assertReady($mailer, requireDelivery: true);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Configuration checks passed. No provider or database was contacted by these checks.');
        if ($mode === 'queue') {
            $this->warn('Queued messages require a running worker; this command does not check its status.');
        }

        $recipient = trim((string) $this->option('send'));
        if ($recipient === '') {
            return self::SUCCESS;
        }
        if (! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            $this->error('Provide a valid address you control for --send.');

            return self::FAILURE;
        }

        try {
            $emails->sendNow(new EmailMessage(
                key: 'diagnostic.provider-test',
                recipients: [['email' => $recipient]],
                subject: 'NextPlay transactional email test',
                heading: 'Email delivery test',
                introLines: ['If this reached your inbox, the configured mail provider delivered this test.'],
            ));
        } catch (Throwable $exception) {
            // Transport exceptions can contain credentials, addresses, or
            // reply text. Only emit an allowlisted reason to the terminal.
            $this->error('Provider test failed: '.$this->failureReason($exception));

            return self::FAILURE;
        }

        $this->info('Provider accepted the test message. Check the inbox or spam folder to confirm delivery.');

        return self::SUCCESS;
    }

    private function failureReason(Throwable $exception): string
    {
        $message = strtolower($exception->getMessage());

        return match (true) {
            str_contains($message, 'pending_review') => 'the provider held this message for approval.',
            str_contains($message, 'external_sending_not_enabled') => 'the provider has not enabled external sending for this sender.',
            (bool) preg_match('/(?:http\s+40[13]|\b53[45]\b)/', $message) => 'the provider rejected authentication or sending permission.',
            str_contains($message, 'timeout') || str_contains($message, 'timed out') => 'the connection timed out.',
            default => 'check the configured transport, verified sender and provider delivery log.',
        };
    }
}
