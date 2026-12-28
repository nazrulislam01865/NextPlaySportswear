<?php

namespace App\Services\Invoices;

use App\Models\DirectInvoice;
use App\Services\Order\OrderPdfService;

final class DirectInvoicePdfService
{
    public function __construct(private readonly OrderPdfService $documents) {}

    /** Snapshot PDF. Never include bearer tokens, private paths or mutable payment status. */
    public function render(DirectInvoice $invoice): string
    {
        $invoice->loadMissing('items');
        $amount = fn (int $minor) => $invoice->currency.' '.number_format($minor / 100, 2, '.', ',');
        $lines = [
            strtoupper((string) config('storefront.name', 'NextPlay Sportswear')),
            'PROFORMA INVOICE '.$invoice->number,
            'Issue date: '.$invoice->issue_date->format('Y-m-d'),
            'Due date: '.($invoice->due_date?->format('Y-m-d') ?: 'Not specified'),
            'Currency: '.$invoice->currency,
            'Order type: '.$invoice->orderType(),
            'Reference: '.($invoice->reference ?: '-'),
            '', 'BILL TO:', $invoice->customer_name, $invoice->company, $invoice->customer_email,
            $invoice->customer_phone, $invoice->country, ...preg_split('/\R/', (string) $invoice->billing_address),
            '', 'DELIVERY ADDRESS:', ...preg_split('/\R/', (string) $invoice->shipping_address),
            '', 'ITEMS',
        ];
        foreach ($invoice->items as $item) {
            $lines[] = $item->name.' ['.($item->sku ?: 'Custom item').'] ('.ucfirst($item->item_type).')';
            $lines[] = 'Quantity: '.$item->quantity.' | Unit: '.$amount($item->unit_price_minor).' | Line: '.$amount($item->line_total_minor);
            foreach ($item->specifications as $spec) $lines[] = '  '.$spec['label'].': '.$spec['value'];
            $lines[] = '';
        }
        $lines = [...$lines,
            'Subtotal: '.$amount($invoice->subtotal_minor),
            'Shipping: '.$amount($invoice->shipping_minor), 'Remote/private area fee: '.$amount($invoice->remote_fee_minor),
            'Discount: -'.$amount($invoice->discount_minor), 'Tax: '.$amount($invoice->tax_minor),
            'INVOICE TOTAL: '.$amount($invoice->total_minor),
            'Required payment ('.$invoice->deposit_percent.'%): '.$amount($invoice->required_minor),
            'Balance after required payment: '.$amount($invoice->total_minor - $invoice->required_minor),
            '', 'PAYMENT TERMS',
            'An order can be created only after the required payment is verified.',
            ...preg_split('/\R/', (string) $invoice->terms),
            'This is a proforma invoice; not a receipt or proof of payment.',
        ];
        return $this->documents->pagedDocument(array_map(static function ($text) {
            $text = (string) $text;
            $transliterated = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
            return $transliterated === false ? $text : $transliterated;
        }, $lines), 'Proforma invoice '.$invoice->number);
    }
}
