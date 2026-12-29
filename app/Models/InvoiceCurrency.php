<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class InvoiceCurrency extends Model
{
    protected $primaryKey = 'code';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['name', 'is_active', 'sort_order', 'storefront_enabled', 'storefront_default',
        'storefront_region', 'storefront_label', 'storefront_flag', 'storefront_flag_path', 'storefront_symbol', 'storefront_sort_order'];

    protected static function booted(): void
    {
        static::saved(static function (InvoiceCurrency $currency): void {
            if ($currency->wasRecentlyCreated || $currency->wasChanged(['storefront_enabled','storefront_default','storefront_region',
                'storefront_label','storefront_flag','storefront_flag_path','storefront_symbol','storefront_sort_order'])) {
                \App\Support\MarketContext::invalidateAvailability();
                \Illuminate\Support\Facades\DB::afterCommit(static fn()=>app(\App\Services\Storefront\ProductCatalogCacheService::class)->flush());
            }
        });
    }

    protected function casts(): array
    {
        return ['is_active'=>'boolean', 'sort_order'=>'integer', 'storefront_enabled'=>'boolean', 'storefront_default'=>'boolean', 'storefront_sort_order'=>'integer'];
    }

    /**
     * Currencies available for direct invoices now follow the storefront Currencies master:
     * a currency is available once it is enabled for storefront pricing.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('storefront_enabled', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('code');
    }
}
