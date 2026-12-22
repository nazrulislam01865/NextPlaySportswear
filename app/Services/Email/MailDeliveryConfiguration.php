<?php

namespace App\Services\Email;

use Illuminate\Support\ConfigurationUrlParser;
use RuntimeException;
use Throwable;

/** Checks the same effective connections that Laravel will use for delivery. */
final class MailDeliveryConfiguration
{
    public function mailerName(): string
    {
        return trim((string) config('transactional_email.mailer'))
            ?: trim((string) config('mail.default', 'log'));
    }

    public function assertReady(string $mailer, bool $requireDelivery, bool $inspectBackupSettings = true): void
    {
        if (! filter_var(trim((string) config('mail.from.address')), FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('MAIL_FROM_ADDRESS must contain a valid email address.');
        }

        $this->checkMailer($mailer, $requireDelivery, $inspectBackupSettings);
    }

    /** @param array<string, true> $parents */
    private function checkMailer(string $name, bool $requireDelivery, bool $inspectBackupSettings, array $parents = []): void
    {
        if ($name === '' || isset($parents[$name])) {
            throw new RuntimeException('The transactional mailer chain is empty or circular.');
        }

        $mailer = config('mail.mailers.'.$name);
        if (! is_array($mailer) || empty($mailer['transport'])) {
            throw new RuntimeException('The selected transactional mailer is not configured.');
        }

        $transport = (string) $mailer['transport'];
        if ($requireDelivery && in_array($transport, ['log', 'array', 'null'], true)) {
            throw new RuntimeException('Transactional email uses a non-delivery mailer. Configure SMTP or another real provider.');
        }

        if (in_array($transport, ['failover', 'roundrobin'], true)) {
            $parents[$name] = true;
            $children = (array) ($mailer['mailers'] ?? []);
            if ($children === []) {
                throw new RuntimeException('The transactional mailer chain is empty or circular.');
            }
            foreach ($children as $child) {
                $this->checkMailer(trim((string) $child), $requireDelivery, $inspectBackupSettings, $parents);
            }

            return;
        }

        // Symfony selects a working configured transport within a composite.
        // An unavailable backup must not prevent use of a healthy primary.
        if ($parents !== [] && ! $inspectBackupSettings) {
            return;
        }

        if ($transport === 'smtp') {
            $url = trim((string) ($mailer['url'] ?? ''));
            if ($url !== '') {
                try {
                    $mailer = (new ConfigurationUrlParser)->parseConfiguration($mailer);
                    $host = parse_url($url, PHP_URL_HOST);
                } catch (Throwable) {
                    throw new RuntimeException('MAIL_URL must be a valid SMTP URL.');
                }
                if (($mailer['driver'] ?? null) !== 'smtp' || ! is_string($host) || $host === '') {
                    throw new RuntimeException('MAIL_URL must be a valid SMTP URL.');
                }
            }
            if (trim((string) ($mailer['host'] ?? '')) === ''
                || ! in_array($mailer['scheme'] ?? null, [null, 'smtp', 'smtps'], true)
                || (int) ($mailer['port'] ?? 0) < 1 || (int) ($mailer['port'] ?? 0) > 65535) {
                throw new RuntimeException('SMTP requires a valid host, port and MAIL_SCHEME (smtp or smtps).');
            }
        }

        if ($transport === 'e2a') {
            $sender = trim((string) ($mailer['sender'] ?? ''));
            if (trim((string) ($mailer['api_key'] ?? '')) === '' || ! filter_var($sender, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('E2A requires E2A_API_KEY and a valid E2A_FROM_EMAIL.');
            }
            if (strcasecmp(trim((string) config('mail.from.address')), $sender) !== 0) {
                throw new RuntimeException('MAIL_FROM_ADDRESS must match E2A_FROM_EMAIL when using E2A.');
            }
            $url = trim((string) ($mailer['api_url'] ?? ''));
            if (parse_url($url, PHP_URL_SCHEME) !== 'https' || ! parse_url($url, PHP_URL_HOST)) {
                throw new RuntimeException('E2A_API_URL must use HTTPS and include a host.');
            }
        }
    }
}
