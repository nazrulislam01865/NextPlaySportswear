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

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
