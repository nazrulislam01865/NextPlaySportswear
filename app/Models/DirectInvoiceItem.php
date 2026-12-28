<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DirectInvoiceItem extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['attachment', 'product_snapshot'];

    protected static function booted(): void
    {
        $assertDraft = function (self $item): void {
            if ($item->invoice()->whereNotNull('issued_at')->exists()) {
                throw new \LogicException('An issued invoice line is immutable.');
            }
        };
        static::saving($assertDraft);
        static::deleting($assertDraft);
    }

    protected function casts(): array
    {
        return [
            'specifications' => 'array', 'product_snapshot' => 'array', 'attachment' => 'array',
            'quantity' => 'integer', 'unit_price_minor' => 'integer', 'line_total_minor' => 'integer',
        ];
    }

    public function invoice(): BelongsTo { return $this->belongsTo(DirectInvoice::class, 'direct_invoice_id'); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class)->withTrashed(); }
}
