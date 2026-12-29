<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DirectInvoice extends Model
{
    public const CURRENCIES = ['USD', 'GBP', 'AUD', 'EUR'];
    public const STATUSES = ['draft' => 'Draft', 'awaiting_payment' => 'Awaiting payment', 'partial' => 'Partial', 'paid' => 'Paid', 'processing' => 'Processing', 'cancelled' => 'Cancelled'];

    protected $guarded = ['id'];

    protected $hidden = ['token_cipher', 'token_hash', 'pdf_path', 'pdf_sha256'];

    protected static function booted(): void
    {
        static::updating(function (self $invoice) {
            if ($invoice->getOriginal('issued_at') !== null) {
                if ($invoice->isDirty([
                    'number', 'user_id', 'created_by', 'customer_name', 'customer_email', 'company',
                    'customer_phone', 'country', 'reference', 'billing_address', 'shipping_address', 'postal_code', 'state', 'city', 'is_remote_area',
                    'currency', 'issue_date', 'due_date', 'subtotal_minor', 'shipping_minor',
                    'remote_fee_minor', 'discount_minor', 'tax_minor', 'tax_basis_points',
                    'total_minor', 'required_minor', 'deposit_percent', 'terms', 'issued_at', 'issued_by',
                    'pdf_path', 'pdf_sha256', 'revision',
                ]) || $invoice->status === 'draft') {
                    throw new \LogicException('An issued invoice is immutable.');
                }
            }
        });
        static::deleting(function (self $invoice) {
            if ($invoice->issued_at) {
                throw new \LogicException('Issued invoice history cannot be deleted.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'issue_date' => 'date', 'due_date' => 'date',
            'issued_at' => 'datetime', 'cancelled_at' => 'datetime',
            'token_expires_at' => 'datetime', 'token_cipher' => 'encrypted',
            'subtotal_minor' => 'integer', 'shipping_minor' => 'integer',
            'remote_fee_minor' => 'integer', 'discount_minor' => 'integer',
            'tax_minor' => 'integer', 'tax_basis_points' => 'integer',
            'total_minor' => 'integer', 'required_minor' => 'integer',
            'deposit_percent' => 'integer', 'revision' => 'integer', 'is_remote_area'=>'boolean',
        ];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function issuer(): BelongsTo { return $this->belongsTo(User::class, 'issued_by'); }
    public function canceller(): BelongsTo { return $this->belongsTo(User::class, 'cancelled_by'); }
    public function items(): HasMany { return $this->hasMany(DirectInvoiceItem::class)->orderBy('position'); }
    public function payments(): HasMany { return $this->hasMany(DirectInvoicePayment::class); }
    public function emails(): HasMany { return $this->hasMany(DirectInvoiceEmail::class)->latest('id'); }
    public function order(): HasOne { return $this->hasOne(Order::class, 'direct_invoice_id')->withTrashed(); }

    /** Retain the original address and append only missing structured delivery fields. */
    public function deliveryAddressText(): string
    {
        $address=(string)$this->shipping_address;
        $missing=[];
        foreach ([$this->city,$this->state] as $location) {
            if (!filled($location)) continue;
            $pattern=preg_quote(trim((string)$location),'/');
            if (!preg_match('/(?<![\p{L}\p{N}])'.$pattern.'(?![\p{L}\p{N}])/iu',$address.' '.implode(' ',$missing))) {
                $missing[]=$location;
            }
        }
        if (filled($this->postal_code)) {
            $postal=preg_replace('/[^A-Za-z0-9]/','',(string)$this->postal_code);
            $pattern=implode('[\s-]*',array_map(static fn($char)=>preg_quote($char,'/'),str_split($postal)));
            if ($pattern!=='' && !preg_match('/(?<![A-Za-z0-9])'.$pattern.'(?![A-Za-z0-9])/iu',$address)) {
                $missing[]=$this->postal_code;
            }
        }
        return !$missing ? $address : implode("\n",array_filter([trim($address),implode(' ',$missing)],static fn($text)=>$text!==''));
    }

    public function statusLabel(): string { return self::STATUSES[$this->status] ?? ucfirst($this->status); }

    public function paidMinor(): int
    {
        if (array_key_exists('paid_sum', $this->attributes)) {
            return (int) $this->attributes['paid_sum'];
        }

        return (int) $this->payments()->where('status', 'paid')->sum('amount_minor');
    }

    public function refundMinor(): int
    {
        return $this->payments()->where('status', 'paid')->with('orderPayment:id,refunded_amount,currency')->get()
            ->sum(fn ($payment) => $payment->orderPayment
                ? \App\Payments\Money::toMinor((string) ($payment->orderPayment->refunded_amount ?? '0'), $payment->currency)
                : (int) $payment->refunded_minor);
    }

    public function balanceMinor(): int { return max(0, $this->total_minor - $this->paidMinor()); }
    public function totalQuantity(): int
    {
        return $this->relationLoaded('items')
            ? (int) $this->items->sum('quantity')
            : (int) $this->items()->sum('quantity');
    }
    public function orderType(): string
    {
        $types = ($this->relationLoaded('items') ? $this->items : $this->items()->select('id', 'item_type')->get())
            ->pluck('item_type')->unique()->values()->all();

        return count($types) > 1 ? 'Mixed order' : (($types[0] ?? '') === 'sample' ? 'Sample order' : 'Regular order');
    }

    public function money(int $minor): string
    {
        $symbol = match ($this->currency) { 'GBP' => '£', 'USD' => 'US$', 'AUD' => 'A$', 'EUR' => '€', default => $this->currency.' ' };
        return $symbol.number_format($minor / 100, 2);
    }
}
