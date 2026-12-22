# NextPlay: local email delivery repair

## What was reproduced and fixed

When Laravel receives an explicitly empty `MAIL_URL`, it can replace the configured SMTP transport with an empty driver before it connects. On the original reconciled build, a local SMTP capture server received **zero** messages with `MAIL_URL=` and otherwise valid synthetic SMTP fields. The fixed build delivered **one** test message to that same isolated capture server with the same settings.

- An empty or whitespace-only SMTP URL no longer overrides the separate SMTP configuration fields.
- Secure SMTP URLs use Laravel's SMTP driver with Symfony's implicit TLS mode. Configured ports remain supported, and a port supplied in the URL takes precedence.
- Local registration codes, verification links, and password resets cannot claim delivery via a log or in-memory mailer. The existing explicit local registration preview remains a preview; it does not test delivery.
- The diagnostic checks the same selected mailer as the application, including the configuration of configured backup transports. It detects non-delivery mailers and prints no SMTP password, credential URL, or API key. Without `--send` it does not send mail or query queue tables.
- Registration still advances only after delivery acceptance. Password reset still gives the same public response for known and unknown accounts; it does not reveal which addresses exist. The failure path does not leave a reset token usable after a rejected provider request.

## Check the Mac local copy

Run from your local NextPlay folder. Keep your existing local `.env` and database; do not copy production credentials into the test package.

```bash
php artisan email:diagnose
```

If the diagnostic says **Configuration cached**, and you recently changed your **local** environment or installed this code, clear only the local configuration cache and rerun:

```bash
php artisan config:clear
php artisan email:diagnose
```

If it reports a **non-delivery mailer**, choose your own working test SMTP or supported API mailer. `TRANSACTIONAL_EMAIL_MAILER` overrides `MAIL_MAILER` when set. For SMTP, use the hostname, port, sender, and credentials supplied by your provider, or use your own local SMTP capture service. Leave `MAIL_URL` blank if using separate SMTP fields. If you use an SMTP URL, avoid pasting or printing it: it can include credentials.

If you use E2A, the configured sender must match the provider's approved sender and be allowed to send to the recipient. A message held for approval is not sent; choose an approved transactional sender rather than weakening verification. Queue mode also requires a worker for deferred mail; the diagnostic test bypasses that queue. See [Laravel mail configuration](https://laravel.com/php/docs/13.x/mail) and [E2A delivery and approval](https://e2a.dev/).

After the configuration check passes, you can send one test to an inbox you control:

```bash
php artisan email:diagnose --send=your-test-inbox@example.com
```

Replace the example with your own address. Provider acceptance is not proof it reached the inbox; check the inbox, spam folder and provider delivery history. No schema migration or frontend rebuild is required for this update. Do not change the working production mail setup just for this local fix.

## Verification and limits

- Local SMTP capture reproduced the original failure and verified one actual SMTP message using the repaired package and a synthetic recipient. No real mail provider or inbox was contacted.
- Seven added checks passed, including blank SMTP URL, secure SMTP URL, local log mailer rejection, safe diagnostics, sign-up, recovery and signed verification through a simulated provider, and the rejected-send response.
- Email-focused regression: **123/129 passed before; 130/136 passed after**. The same six pre-existing tests failed in both copies: five admin email-customization presentation/queue assertions and one centralized queue assertion. No new failing test names. Existing email layout coverage includes the 34-reference-screen audit. This was not an end-to-end send for every mail type.
- The application's existing live provider, inbox delivery from the Mac, queued workers, and all production settings remain unverified. No deployment, remote mail test, database mutation outside isolated test databases, or live configuration change was made.
