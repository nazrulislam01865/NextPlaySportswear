<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ProductMarketPrice extends Model
{
    protected $fillable = ['product_id', 'currency', 'enabled', 'ready', 'base_price', 'compare_at_price', 'listing_price', 'minimum_quantity', 'data'];

    protected static function booted(): void
    {
        static::saved(static function (self $book): void {
            if ($book->wasRecentlyCreated || $book->wasChanged(['enabled','ready','currency','product_id'])) {
                \App\Support\MarketContext::invalidateAvailability();
            }
        });
        static::deleted(static fn () => \App\Support\MarketContext::invalidateAvailability());
    }

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'ready' => 'boolean', 'base_price' => 'decimal:2', 'compare_at_price' => 'decimal:2',
            'listing_price' => 'decimal:2', 'minimum_quantity' => 'integer', 'data' => 'array'];
    }

    /** True once any amount has been entered, including in an unfinished or switched-off book. */
    public function hasPrices(): bool
    {
        if ((float) $this->base_price > 0 || (float) $this->compare_at_price > 0 || (float) $this->listing_price > 0) {
            return true;
        }

        $data = $this->data ?? [];
        if (! empty($data['adjustments']) || ($data['compare_at_price'] ?? '') !== '') {
            return true;
        }

        $tables = array_merge([$data['general'] ?? []], $data['fabrics'] ?? [], $data['size_price_tables'] ?? []);
        foreach ($tables as $table) {
            foreach ($table['rows'] ?? [] as $row) {
                // The first cell is the quantity label; every other cell is an authored amount.
                if (implode('', array_slice(array_values($row), 1)) !== '') {
                    return true;
                }
            }
        }

        return false;
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
