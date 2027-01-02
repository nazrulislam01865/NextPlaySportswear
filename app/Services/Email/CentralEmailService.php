<?php

namespace App\Services\Email;

use App\Contracts\EmailService;
use App\Data\EmailMessage;
use App\Jobs\SendTransactionalEmail;
use App\Mail\TransactionalEmail;
use App\Models\ArtworkProof;
use App\Models\Order;
use App\Models\OrderPayment;
use Illuminate\Contracts\Mail\Factory as MailFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

final class CentralEmailService implements EmailService
{
    public function __construct(
        private readonly MailFactory $mailManager,
        private readonly MailDeliveryConfiguration $configuration,
    ) {
    }

    public function enabled(): bool
    {
        return (bool) config(
            'transactional_email.enabled',
            true
        );
    }

    public function sendNow(EmailMessage $message): void
    {
        if (! $this->enabled()) {
            return;
        }

        if ($message->staffOrder !== null) {
            $this->sendStaffOrder($message);

            return;
        }

        if ($message->key === 'payment.customer-received') {
            $this->sendPaymentReceipt($message);

            return;
        }

        if ($message->key === 'artwork.customer-proof-ready' && $message->customerOrder !== null) {
            $proof = ArtworkProof::query()->find($message->metadata['artwork_proof_id'] ?? null);
            if (! $proof || $proof->status !== ArtworkProof::PENDING || ! $proof->isCurrentReviewVersion()) {
                return;
            }
        }

        $this->deliver($message);
    }

    private function sendStaffOrder(EmailMessage $message): void
    {
        $order = Order::query()->find($message->metadata['order_id'] ?? null);
        $address = $this->validRecipients($message);
        if (! $order || count($address) !== 1 || $address[0]['email'] === strtolower(trim((string) $order->customer_email))) {
            return;
        }

        if ($message->key === 'admin.confirmation-forward' && $message->staffOrder['event'] === 'placed') {
            $this->deliver($message);

            return;
        }

        if (! in_array($message->key, ['order.internal-placed', 'payment.internal-received', 'admin.confirmation-auto-forward'], true)) {
            return;
        }

        $recipient = $address[0]['email'];
        if ($message->key === 'admin.confirmation-auto-forward') {
            $settings = app(ForwardingSettings::class);
            try {
                $forwarding = $settings->recipients(strtolower((string) ($settings->get()['recipients'] ?? '')));
                if (! in_array($recipient, array_column($forwarding, 'email'), true)) {
                    return;
                }
            } catch (\RuntimeException) {
                return;
            }
        } elseif ($recipient !== StaffOrderNotifications::teamAddress($order)) {
            return;
        }

        $paymentId = $message->metadata['settling_payment_id'] ?? null;
        $paid = $message->staffOrder['event'] === 'paid';
        if ($paid !== ($paymentId !== null)) {
            return;
        }

        $identity = hash('sha256', implode(':', [$paid ? 'paid' : 'placed', $order->id, $paymentId, $recipient]));
        DB::transaction(function () use ($message, $order, $paid, $paymentId, $identity): void {
            if ($paid) {
                $currentOrder = $order->fresh();
                $payment = $currentOrder?->payments()->find($paymentId);
                if (! $payment || app(CustomerOrderEmailData::class)->verifiedReceiptState($currentOrder, $payment) === null) {
                    return;
                }
            }

            if (DB::table('staff_order_mail_deliveries')->insertOrIgnore([
                'delivery_key' => $identity,
                'created_at' => now(),
            ]) === 0) {
                return;
            }

            // A provider failure rolls back the claim for this recipient only.
            $message->deliveryId = $identity;
            $this->deliver($message);
        });
    }

    private function sendPaymentReceipt(EmailMessage $message): void
    {
        DB::transaction(function () use ($message): void {
            $payment = OrderPayment::query()->lockForUpdate()->find($message->metadata['settling_payment_id'] ?? null);
            if (! $payment || (int) $payment->order_id !== (int) ($message->metadata['order_id'] ?? 0)
                || data_get($payment->metadata, 'customer_receipt_delivered_at')
                || ! $payment->order
                || app(CustomerOrderEmailData::class)->verifiedReceiptState($payment->order, $payment) === null) {
                return;
            }

            // Serialize retries on the same verified settlement. A failed send
            // rolls back the marker. E2a also receives the stable transport key.
            $this->deliver($message);
            $payment->update(['metadata' => [
                ...($payment->metadata ?? []),
                'customer_receipt_delivered_at' => now()->toIso8601String(),
            ]]);
        });
    }

    private function deliver(EmailMessage $message): void
    {
        $recipients = $this->validRecipients($message);

        if ($recipients === []) {
            throw new InvalidArgumentException(
                'Transactional email has no valid recipient address.'
            );
        }

        $mailerName = $this->configuration->mailerName();

        $mailable = new TransactionalEmail($message);

        foreach ($recipients as $recipient) {
            $mailable->to(
                $recipient['email'],
                $recipient['name'] !== ''
                    ? $recipient['name']
                    : null,
            );
        }

        if ($this->validEmail($message->replyTo)) {
            $mailable->replyTo(
                (string) $message->replyTo,
                trim((string) $message->replyToName) ?: null,
            );
        }

        try {
            $this->assertDeliverableMailer($message, $mailerName);
            $this->mailManager
                ->mailer($mailerName)
                ->send($mailable);
        } catch (Throwable $exception) {
            Log::error(
                'Transactional email delivery failed.',
                [
                    'email_key' => $message->key,
                    'mailer' => $mailerName,
                    'recipient_count' => count($recipients),
                    'exception' => $exception::class,
                    'error' => $message->staffOrder !== null ? 'Order notification delivery failed.'
                        : ($message->key === 'invoice.customer-proforma' ? 'Direct invoice delivery failed.' : $this->safeErrorMessage($exception)),
                ]
            );

            throw $exception;
        }

        Log::info(
            'Transactional email sent.',
            [
                'email_key' => $message->key,
                'mailer' => $mailerName,
                'recipient_count' => count($recipients),
            ]
        );
    }

    public function queue(EmailMessage $message): void
    {
        if (! $this->enabled()) {
            return;
        }

        // Validate before deferring/queuing so production cannot silently
        // accept email work while using a non-delivery transport such as log.
        $this->assertDeliverableMailer($message, $this->configuration->mailerName());

        $mode = strtolower(trim((string) config(
            'transactional_email.delivery.mode',
            'after_response'
        )));

        if ($mode === 'sync') {
            $this->sendNow($message);

            return;
        }

        if ($mode === 'after_response') {
            // Queue workers and Artisan commands do not have an HTTP response
            // lifecycle to terminate. Send directly in console contexts so
            // after-response mail cannot be stranded until a long-running
            // worker process exits.
            if (app()->runningInConsole()) {
                $this->sendNow($message);

                return;
            }

            // An exception during an after-response callback can escape the
            // HTTP kernel after headers are already sent, resulting in a 500
            // and preventing later terminating callbacks (including automatic
            // order/quote forwarding) from executing. Isolate this delivery.
            app()->terminating(function () use ($message): void {
                try {
                    $this->sendNow($message);
                } catch (Throwable $exception) {
                    // sendNow() already logs the provider error. Do not rethrow
                    // after the customer response has been sent.
                    Log::warning('Transactional email failed after response.', [
                        'email_key' => $message->key,
                        'exception' => $exception::class,
                        'error' => $message->staffOrder !== null ? 'Order notification delivery failed.' : $this->safeErrorMessage($exception),
                    ]);
                }
            });

            return;
        }

        if ($mode !== 'queue') {
            throw new InvalidArgumentException(
                'Unsupported transactional email delivery mode: '.$mode
            );
        }

        // This legacy switch remains available for deployments that explicitly
        // select queue mode but temporarily need synchronous delivery.
        if (! (bool) config(
            'transactional_email.queue.enabled',
            true
        )) {
            $this->sendNow($message);

            return;
        }

        $pending = SendTransactionalEmail::dispatch(
            $message
        );

        $connection = trim(
            (string) config(
                'transactional_email.queue.connection',
                ''
            )
        );

        if ($connection !== '') {
            $pending->onConnection($connection);
        }

        $queue = trim(
            (string) config(
                'transactional_email.queue.name',
                ''
            )
        );

        if ($queue !== '') {
            $pending->onQueue($queue);
        }

        /*
         * Prevent the worker from sending an email before the related DB
         * transaction commits.
         */
        $pending->afterCommit();
    }

    public function safelyQueue(
        EmailMessage $message
    ): bool {
        if (! $this->enabled()) {
            // Callers use this result for notification timestamps and outboxes.
            // A deliberately disabled send is not a successful enqueue.
            return false;
        }

        try {
            $this->queue($message);

            return true;
        } catch (Throwable $exception) {
            Log::error(
                'Transactional email could not be dispatched.',
                [
                    'email_key' => $message->key,
                    'recipient_count' => count(
                        $message->recipients
                    ),
                    'exception' => $exception::class,
                    'error' => $message->staffOrder !== null ? 'Order notification delivery failed.' : $this->safeErrorMessage($exception),
                ]
            );

            if ($message->staffOrder === null) {
                report($exception);
            }

            return false;
        }
    }

    private function assertDeliverableMailer(EmailMessage $message, string $mailerName): void
    {
        $critical = in_array($message->key, [
            'customer.pre-registration-code',
            'customer.email-verification',
            'customer.password-reset',
            'invoice.customer-proforma',
        ], true);

        $this->configuration->assertReady(
            $mailerName,
            requireDelivery: app()->environment('production', 'staging')
                || ($critical && ! app()->environment('testing')),
            inspectBackupSettings: false,
        );
    }

    private function safeErrorMessage(Throwable $exception): string
    {
        // Provider errors are valuable operationally, but keep the log entry
        // compact and never include message bodies or recipients here.
        return mb_substr(trim($exception->getMessage()), 0, 500);
    }

    /**
     * @return array<int, array{email: string, name: string}>
     */
    private function validRecipients(
        EmailMessage $message
    ): array {
        $recipients = [];
        $seen = [];

        foreach ($message->recipients as $recipient) {
            $email = strtolower(
                trim(
                    (string) (
                        $recipient['email'] ?? ''
                    )
                )
            );

            if (
                ! $this->validEmail($email)
                || isset($seen[$email])
            ) {
                continue;
            }

            $seen[$email] = true;

            $name = trim(
                (string) (
                    $recipient['name'] ?? ''
                )
            );

            $recipients[] = [
                'email' => $email,
                'name' => $name,
            ];
        }

        return $recipients;
    }

    private function validEmail(
        ?string $email
    ): bool {
        return is_string($email)
            && $email !== ''
            && filter_var(
                $email,
                FILTER_VALIDATE_EMAIL
            ) !== false;
    }
}
