<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\Artwork\ArtworkProofService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * One-time (re-runnable) backfill for direct-sell orders that were paid before
 * artwork proofs were auto-published at settlement. Publishing is idempotent and
 * fully guarded inside ArtworkProofService, so skipping ineligible or already
 * reviewed items is safe and this command may be run repeatedly.
 */
final class PublishDirectInvoiceArtwork extends Command
{
    protected $signature = 'nextplay:publish-direct-invoice-artwork {order? : Limit to one order number or id}';

    protected $description = 'Publish saved artwork as a pending review proof for eligible direct-invoice orders';

    public function handle(ArtworkProofService $proofs): int
    {
        $totals = ['orders' => 0, 'published' => 0, 'skipped' => 0];

        $query = Order::query()
            ->whereNotNull('direct_invoice_id')
            ->whereIn('payment_status', ['paid', 'partially_paid'])
            ->whereNotIn('status', ['cancelled', 'completed', 'shipped', 'delivered', 'on_hold'])
            ->whereDoesntHave('artworkProofs');

        if ($identifier = $this->argument('order')) {
            $query->where(fn (Builder $q) => $q->where('order_number', $identifier)
                ->orWhere('id', ctype_digit((string) $identifier) ? (int) $identifier : 0));
        }

        $query->select(['id', 'order_number', 'direct_invoice_id', 'payment_status', 'status'])
            ->orderBy('id')
            ->chunkById(100, function ($orders) use ($proofs, &$totals): void {
                foreach ($orders as $order) {
                    $outcome = $proofs->publishSavedArtworkForOrder($order);
                    if ($outcome['published'] > 0 || $outcome['skipped'] > 0) {
                        $totals['orders']++;
                    }
                    $totals['published'] += $outcome['published'];
                    $totals['skipped'] += $outcome['skipped'];
                    if ($outcome['published'] > 0) {
                        $this->line("  {$order->order_number}: published {$outcome['published']} proof(s)");
                    }
                }
            });

        $this->info("Processed {$totals['orders']} order(s). Published {$totals['published']} proof(s); skipped {$totals['skipped']} item(s) already reviewed or not eligible.");

        return self::SUCCESS;
    }
}
