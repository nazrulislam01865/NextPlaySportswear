<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DirectInvoiceEmail extends Model
{
    protected $guarded = ['id'];
    protected function casts(): array { return ['sent_at' => 'datetime']; }
    public function sender(): BelongsTo { return $this->belongsTo(User::class, 'queued_by'); }
    public function invoice(): BelongsTo { return $this->belongsTo(DirectInvoice::class, 'direct_invoice_id'); }
}
