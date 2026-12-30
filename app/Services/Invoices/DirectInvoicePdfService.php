<?php

namespace App\Services\Invoices;

use App\Models\DirectInvoice;
use App\Models\DirectInvoiceItem;
use App\Support\CountryCatalog;
use App\Support\PublicMedia;
use App\Support\PublicUrl;
use App\Support\StorefrontBranding;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class DirectInvoicePdfService
{
    private const MAX_IMAGE_BYTES = 10 * 1024 * 1024;

    public function __construct(private readonly DirectInvoicePdfDocument $document) {}

    /**
     * Snapshot PDF laid out like the admin invoice preview. Never include bearer
     * tokens or private paths. Pass $issuing while the issue transaction renders
     * the archived copy, before the status and issue timestamp are saved.
     */
    public function render(DirectInvoice $invoice, bool $issuing = false): string
    {
        $invoice->loadMissing('items');
        $money = fn (int $minor): string => $invoice->money($minor);
        $status = $issuing ? 'awaiting_payment' : (string) ($invoice->status ?: 'draft');
        $draft = ! $issuing && ! $invoice->issued_at;
        $tax = rtrim(rtrim(number_format((int) $invoice->tax_basis_points / 100, 2, '.', ''), '0'), '.') ?: '0';

        $totals = [['Subtotal', $money((int) $invoice->subtotal_minor)], ['Shipping', $money((int) $invoice->shipping_minor)]];
        if ($invoice->remote_fee_minor) {
            $totals[] = ['Additional delivery fee', $money((int) $invoice->remote_fee_minor)];
        }
        if ($invoice->discount_minor) {
            $totals[] = ['Discount', '-'.$money((int) $invoice->discount_minor)];
        }
        $totals[] = ["Tax ({$tax}%)", $money((int) $invoice->tax_minor)];

        // A new invoice has no payments yet, so only later renders query them.
        $paid = $draft || $issuing ? 0 : $invoice->paidMinor();
        $refunded = $draft || $issuing ? 0 : $invoice->refundMinor();
        $after = [];
        if ($paid) {
            $after[] = ['Paid', $money($paid)];
        }
        if ($refunded > 0) {
            $after[] = ['Refunded', $money($refunded)];
        }
        $after[] = ['Balance', $money($draft || $issuing ? (int) $invoice->total_minor : $invoice->balanceMinor())];

        $meta = [
            ['ISSUE DATE', $invoice->issue_date?->format('d M Y') ?: '—'],
            ['DUE DATE', $invoice->due_date?->format('d M Y') ?: '—'],
            ['CURRENCY', (string) $invoice->currency],
        ];
        if (filled($invoice->reference)) {
            $meta[] = ['REFERENCE', (string) $invoice->reference];
        }

        $country = CountryCatalog::find((string) $invoice->country)['name'] ?? $invoice->country;
        $brand = (string) config('storefront.name', 'NextPlay Sportswear');

        return $this->document->render([
            'title' => 'Proforma invoice '.$invoice->number,
            'number' => $draft ? 'Draft — not yet issued' : (string) $invoice->number,
            'status' => Str::headline($status),
            'tone' => match ($status) {
                'paid' => 'paid', 'partial', 'awaiting_payment' => 'awaiting',
                'processing', 'review' => 'processing', 'cancelled', 'expired' => 'failed',
                default => 'neutral',
            },
            'logo' => $this->logo(),
            'brand' => $brand,
            'billTo' => array_values(array_filter([
                (string) $invoice->customer_name, (string) $invoice->company, (string) $invoice->customer_email,
                (string) $invoice->customer_phone, (string) $invoice->billing_address, (string) $country,
            ], filled(...))),
            'meta' => $meta,
            'delivery' => trim($invoice->deliveryAddressText()),
            'items' => $invoice->items->map(fn (DirectInvoiceItem $item): array => [
                'name' => (string) $item->name,
                'code' => (string) $item->sku,
                'details' => [
                    Str::headline((string) $item->item_type),
                    ...collect($item->specifications ?? [])->map(fn ($spec) => data_get($spec, 'label').': '.data_get($spec, 'value'))->all(),
                ],
                'quantity' => (string) $item->quantity,
                'unit' => $money((int) $item->unit_price_minor),
                'total' => $money((int) $item->line_total_minor),
                'image' => $this->itemImage($item),
            ])->values()->all(),
            'totals' => $totals,
            'total' => ['Invoice total', $money((int) $invoice->total_minor)],
            'after' => $after,
            'terms' => number_format((int) $invoice->deposit_percent).'% required before order creation. '
                .($invoice->terms ?: 'Production begins after the required verified payment and artwork approval, where applicable.'),
            'footer' => $brand.' · www.nextplaysportswear.com',
        ]);
    }

    /** The merchant's uploaded logo, else the shared wordmark. Local files only. */
    private function logo(): ?string
    {
        $path = StorefrontBranding::hasCustomLogo() ? StorefrontBranding::logoPath() : null;

        return ($path ? $this->storedImage($path) : null) ?? $this->publicImage('/images/checkout-wordmark.png');
    }

    /** Same sources as the preview thumbnail; remote URLs are never fetched. */
    private function itemImage(DirectInvoiceItem $item): ?string
    {
        $url = data_get($item->product_snapshot, 'image_url');
        if (! is_string($url)) {
            return null;
        }
        $stored = PublicMedia::storedPathFromUrl($url);
        if ($stored) {
            return $this->storedImage($stored);
        }

        return str_starts_with($url, '/images/') && PublicUrl::isAllowed($url) ? $this->publicImage($url) : null;
    }

    private function storedImage(string $path): ?string
    {
        try {
            $path = PublicMedia::normalizePath($path);
            $disk = Storage::disk('public');
            if (str_contains($path, '..') || ! $disk->exists($path) || $disk->size($path) > self::MAX_IMAGE_BYTES) {
                return null;
            }

            return $disk->get($path);
        } catch (Throwable) {
            return null;
        }
    }

    private function publicImage(string $url): ?string
    {
        $root = realpath(public_path('images'));
        $file = realpath(public_path(ltrim(rawurldecode((string) parse_url($url, PHP_URL_PATH)), '/')));
        if (! $root || ! $file || ! str_starts_with($file, $root.DIRECTORY_SEPARATOR) || filesize($file) > self::MAX_IMAGE_BYTES) {
            return null;
        }

        return file_get_contents($file) ?: null;
    }
}
