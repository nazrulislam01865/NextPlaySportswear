<?php

namespace App\Services\Email;

use App\Contracts\EmailService;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

final class StaffOrderNotifications
{
    public function __construct(
        private readonly EmailService $emails,
        private readonly StaffOrderEmailData $data,
        private readonly AutomaticConfirmationForwarder $forwarder,
    ) {}

    public static function afterCommit(Order $order, ?int $settlementId = null): void
    {
        DB::afterCommit(function () use ($order, $settlementId): void {
            try {
                app(self::class)->notify($order, $settlementId);
            } catch (Throwable $exception) {
                Log::warning('Staff order notifications could not be scheduled.', [
                    'order_id' => $order->id,
                    'exception' => $exception::class,
                ]);
            }
        });
    }

    private function notify(Order $order, ?int $settlementId): void
    {
        $team = self::teamAddress($order);
        if ($team !== null) {
            try {
                $payment = $settlementId === null ? null : $order->payments()->findOrFail($settlementId);
                $data = $this->data->build($order, $payment);
                if ($data !== null) {
                    $message = $this->data->message($order, $data, $payment ? 'payment.internal-received' : 'order.internal-placed', $settlementId);
                    $message->recipients = [['email' => $team, 'name' => config('transactional_email.brand.name')]];
                    if ($payment === null) {
                        $message->replyTo = $order->customer_email;
                        $message->replyToName = $order->customer_name;
                    }

                    $this->emails->safelyQueue($message);
                }
            } catch (Throwable $exception) {
                Log::warning('Order-team notification could not be scheduled.', [
                    'order_id' => $order->id,
                    'exception' => $exception::class,
                ]);
            }
        }

        if ($settlementId === null) {
            $this->forwarder->orderCreated($order, excludeTeam: $team);
        } else {
            $this->forwarder->orderPaid($order, $settlementId, $team);
        }
    }

    public static function teamAddress(Order $order): ?string
    {
        $address = strtolower(trim((string) config('transactional_email.recipients.orders', '')));

        return filter_var($address, FILTER_VALIDATE_EMAIL) && $address !== strtolower(trim((string) $order->customer_email)) ? $address : null;
    }
}
