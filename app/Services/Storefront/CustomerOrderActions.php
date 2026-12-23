<?php

namespace App\Services\Storefront;

use App\Models\ArtworkProof;
use App\Models\User;
use App\Services\Artwork\ArtworkProofService;
use Illuminate\Database\Eloquent\Builder;

/** Customer-visible actions shared by the My Orders list, attention filter, and sidebar. */
final class CustomerOrderActions
{
    public static function apply(Builder $orders, int $customerId): void
    {
        $proofs = app(ArtworkProofService::class)->currentForCustomer($customerId)
            ->where('artwork_proofs.status', ArtworkProof::PENDING)->select('artwork_proofs.order_id');

        $orders->whereIn('orders.id', $proofs)->orWhere(function (Builder $payable): void {
            // Mirror Order::canPay; the existing payment route independently enforces eligibility.
            $payable->whereIn('status', config('commerce.payable_statuses', []))->where('grand_total', '>', 0)
                ->where(function (Builder $payment): void {
                    $payment->whereIn('payment_status', ['pending', 'failed', 'processing']);
                    if (config('payments.installments.enabled', false)) {
                        $payment->orWhere(fn (Builder $q) => $q->where('payment_status', 'partially_paid')->whereHas('installmentSchedule'));
                    }
                });
        });
    }

    /** A local request memo avoids recomputing the same scoped aggregate for the navigation. */
    public static function countFor(User $customer): int
    {
        $memo = request()->attributes;
        $key = 'account_order_actions_count:'.$customer->getKey();
        if (! $memo->has($key)) {
            $memo->set($key, $customer->orders()->reorder()
                ->where(fn (Builder $q) => self::apply($q, (int) $customer->getKey()))->count());
        }

        return (int) $memo->get($key);
    }
}
