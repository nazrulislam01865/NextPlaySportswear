<?php

namespace App\Services\Storefront;

use App\Services\Catalog\CategoryTreeService;
use Illuminate\Support\Facades\DB;
use WeakMap;

/**
 * Publish catalogue changes only after the writing transaction succeeds.
 * One generation advance per committed transaction, including nested editor
 * and import operations. A discarded savepoint must not suppress a later write.
 */
final class ProductCatalogInvalidation
{
    private static ?WeakMap $batches = null;

    private static ?WeakMap $registrations = null;

    public static function afterCommit(bool $categoryTree = false): void
    {
        self::clearRuntimeAvailability();

        $connection = DB::connection();
        // Laravel's transaction manager also excludes the artificial test
        // wrapper in tests using RefreshDatabase. Use the records themselves,
        // not a process-wide flag or numeric transaction level that is reused.
        $transactions = app('db.transactions')->callbackApplicableTransactions()
            ->filter(static fn ($record) => $record->connection === $connection->getName());
        $root = $transactions->first();
        $current = $transactions->last();

        if ($current === null) {
            app(ProductCatalogCacheService::class)->flush();
            if ($categoryTree) {
                app(CategoryTreeService::class)->flushCache();
            }

            return;
        }

        self::$batches ??= new WeakMap;
        self::$registrations ??= new WeakMap;
        $batch = self::$batches[$root] ??= (object) ['products' => false, 'categories' => false];

        // Register at the current savepoint. The framework removes its callback
        // if that savepoint rolls back, even if the root transaction later commits.
        // Weak keys release all state when the transaction record is discarded.
        if (isset(self::$registrations[$current])) {
            self::$registrations[$current]->categoryTree = self::$registrations[$current]->categoryTree || $categoryTree;

            return;
        }

        $request = (object) ['categoryTree' => $categoryTree];
        self::$registrations[$current] = $request;

        $current->addCallback(static function () use ($batch, $request): void {
            self::clearRuntimeAvailability();

            if (! $batch->products) {
                app(ProductCatalogCacheService::class)->flush();
                $batch->products = true;
            }
            if ($request->categoryTree && ! $batch->categories) {
                app(CategoryTreeService::class)->flushCache();
                $batch->categories = true;
            }
        });
        $current->addCallbackForRollback(static fn () => self::clearRuntimeAvailability());
    }

    private static function clearRuntimeAvailability(): void
    {
        request()->attributes->remove('nextplay.available_markets');
    }
}
