<?php

namespace App\Services\Email;

use App\Models\ArtworkProof;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Payments\Exceptions\PaymentGatewayException;
use App\Payments\Money;
use App\Services\DirectInvoices\DirectInvoiceStripeGateway;
use App\Services\Payments\ApprovedInstallmentService;
use App\Support\MarketContext;
use App\Support\OrderArtworkPreview;
use DateTimeInterface;
use Illuminate\Support\Str;

final class CustomerOrderEmailData
{
    public function placed(Order $order): array
    {
        $summary = $this->summary($order);
        $delivery = $order->formattedEstimatedDelivery();
        $shipping = $this->address(data_get($order->shipping_address, 'address', $order->shipping_address));
        $lines = $order->items->count();
        $pieces = (int) $order->items->sum('quantity');
        $billing = data_get($order->billing_address, 'same_as_shipping')
            ? $shipping
            : $this->address(data_get($order->billing_address, 'address', $order->billing_address));

        return [
            'summary' => $summary,
            'products' => $order->items->map(fn (OrderItem $item) => $this->product($item, $order))->all(),
            'count' => $lines.' '.Str::plural('product line', $lines).' · '.$pieces.' '.Str::plural('piece', $pieces),
            'files' => $order->items->flatMap(fn (OrderItem $item) => $this->files($order, $item))->all(),
            'totals' => $order->awaitingQuotePrice() ? [] : $this->amounts([
                'Merchandise subtotal' => $order->subtotal,
                'Customization' => $order->displayCustomizationTotal() ?: null,
                'Discount' => $order->discount_total > 0 || filled($order->coupon_code) ? -(float) $order->discount_total : null,
                'Shipping' => $order->displayShippingTotal(),
                'Remote area surcharge' => (float) $order->rural_surcharge_total ?: null,
                'Tax' => $order->tax_total,
            ], $order),
            'delivery' => $this->rows([
                'Delivery method' => data_get($order->shipping_method, 'title') ?? data_get($order->shipping_method, 'name'),
                'Estimated delivery' => $delivery,
                'Estimate starts' => match (data_get($order->shipping_method, 'delivery_estimate.start_event')) {
                    'artwork_confirmation' => 'After artwork approval',
                    'order_placement' => 'At order placement',
                    default => null,
                },
                'Payment method' => $this->paymentMethod($order),
                'Payment status' => $summary['status'],
            ]),
            'delivery_note' => filled($delivery) ? 'Delivery timing is subject to final artwork approval, payment and the production schedule.' : null,
            'addresses' => array_filter(['Shipping address' => $shipping, 'Billing address' => $billing]),
            'payment_step' => $summary['tone'] === 'paid'
                ? 'Payment has been received.'
                : 'Complete payment if a balance is outstanding.',
        ];
    }

    public function artwork(Order $order, ArtworkProof $proof): array
    {
        $summary = $this->summary($order);
        $item = $proof->orderItem;

        return [
            'summary' => array_replace($summary, [
                'subline' => $summary['tone'] === 'paid' ? 'Payment received' : $summary['status'],
                'status' => 'Awaiting artwork approval',
                'tone' => 'pending',
            ]),
            'product' => $item && (int) $item->order_id === (int) $order->id ? $this->product($item, $order) : null,
            'proof' => [
                'name' => $this->filename($proof->original_name, 'Artwork proof'),
                'version' => $proof->version,
                'uploaded' => $this->date($proof->created_at),
                'preview' => $proof->isImage() && is_string($proof->file_path)
                    && OrderArtworkPreview::underPrefix($proof->file_path, 'artwork-proofs/')
                    ? $this->httpsImage(route('account.artwork.file', $proof))
                    : null,
            ],
        ];
    }

    private function settlement(Order $order): ?array
    {
        if ($order->payment_status !== 'paid' || ! $order->paid_at
            || in_array($order->status, ['pending_payment', 'payment_failed', 'payment_review', 'on_hold', 'cancelled'], true)
            || $order->invoiceFinanceHold()) {
            return null;
        }

        try {
            $state = $order->financialState();

            if ($state['collection_status'] !== 'paid' || $state['outstanding_minor'] !== 0
                || $state['legacy_unverified_receipts'] || $state['refund_status'] !== 'none'
                || $state['gross_captured_minor'] !== Money::toMinor((string) $order->grand_total, $order->currency)
                || ! app(ApprovedInstallmentService::class)->isFullyPaid($order)) {
                return null;
            }

            $reviewRequired = $order->payments()->where('status', 'paid')->get(['metadata'])
                ->contains(fn (OrderPayment $payment) => data_get($payment->metadata, 'duplicate_payment_review_required')
                    || data_get($payment->metadata, 'installment_review_required'));

            return $reviewRequired ? null : $state;
        } catch (PaymentGatewayException) {
            return null;
        }
    }

    public function verifiedReceiptState(Order $order, OrderPayment $payment): ?array
    {
        if ((int) $payment->order_id !== (int) $order->id || $payment->status !== 'paid'
            || $payment->provider !== 'stripe' || ! $payment->paid_at) {
            return null;
        }

        return $this->settlement($order);
    }

    public function receipt(Order $order, OrderPayment $payment): ?array
    {
        $state = $this->verifiedReceiptState($order, $payment);
        if ($state === null) {
            return null;
        }

        $payments = $order->payments()->where('status', 'paid')->with('paymentMethod')->get();
        $intent = $payment->provider_payment_id;
        $reference = DirectInvoiceStripeGateway::validIntent($intent) && ! str_contains($intent, '_secret_') ? $intent : null;
        $received = $this->money(Money::fromMinor($state['net_received_minor'], $order->currency), $order);
        $methods = $payments->map(fn (OrderPayment $receipt) => $receipt->paymentMethod?->name ?: $this->paymentMethod($order))
            ->filter()->unique()->implode(' · ');

        return [
            'summary' => array_replace($this->summary($order, true), ['amount_label' => 'Amount received', 'amount' => $received]),
            'confirmation' => $this->rows([
                'Order total' => $this->money($order->grand_total, $order),
                'Payment received' => $received,
                'Outstanding balance' => $this->money(Money::fromMinor($state['outstanding_minor'], $order->currency), $order),
                'Payment date' => $this->date($payment->paid_at),
                'Payment method' => $methods,
                ($payments->count() > 1 ? 'Final payment reference' : 'Payment reference') => $reference,
            ]),
            'products' => $order->items->map(fn (OrderItem $item) => $this->product($item, $order))->all(),
        ];
    }

    private function summary(Order $order, ?bool $paid = null): array
    {
        $paid ??= $this->settlement($order) !== null;
        $status = match (true) {
            $paid => 'Paid in full',
            in_array($order->status, ['on_hold', 'payment_review'], true) || $order->invoiceFinanceHold() => 'Payment under review',
            $order->payment_status === 'paid' => 'Payment recorded',
            $order->payment_status === 'pending' => 'Pending payment',
            default => $order->paymentStatusLabel(),
        };

        return [
            'number' => $order->order_number,
            'subline' => $this->date($order->placed_at ?? $order->created_at),
            'amount_label' => 'Order total',
            'amount' => $order->grand_total === null || $order->awaitingQuotePrice() ? null : $this->money($order->grand_total, $order),
            'status' => $status,
            'tone' => $paid ? 'paid' : 'pending',
        ];
    }

    private function product(OrderItem $item, Order $order): array
    {
        $custom = $item->customization ?? [];
        $snapshot = $item->product_snapshot ?? [];
        $options = [];
        foreach ($item->selectedOptions() as $option) {
            $label = $option['group_label'];
            $value = $this->join([...array_column($option['selected_values'], 'label'), $option['input_value']]);
            if ($value === '') {
                continue;
            }
            $row = match (true) {
                preg_match('/fabric|material/i', $label) === 1 => 'Fabric',
                preg_match('/sleeve|pocket/i', $label) === 1 => 'Sleeve / pocket',
                preg_match('/hood|zip/i', $label) === 1 => 'Hood / zipper',
                preg_match('/imprint|print|decoration|sublimation/i', $label) === 1 => 'Imprint',
                preg_match('/names?|numbers?|personali[sz]/i', $label) === 1 => 'Names & numbers',
                default => $label,
            };
            $options[$row][] = $value;
        }
        $options = array_map(fn (array $values) => $this->join($values, ' / '), $options);
        $sizes = collect($item->selectedSizes());
        $shortSizes = $sizes->map(fn (array $size) => $size['size_label'].' × '.$size['quantity'])->implode(', ');
        $groupedSizes = $sizes->groupBy('group_label')->map(fn ($group, $label) => $this->join([
            $label === 'Sizes' ? null : $label,
            $group->map(fn (array $size) => $size['size_label'].' × '.$size['quantity'])->implode(', '),
        ]))->implode('; ');
        $merchandise = data_get($snapshot, 'order_context.line_subtotal');
        if ($merchandise === null && (float) $item->customization_unit_price === 0.0 && ! data_get($snapshot, 'order_context.product_shipping_total')) {
            $merchandise = $item->line_total;
        }

        return [
            'name' => $item->product_name,
            'sku' => $item->sku,
            'image' => $this->httpsImage($item->image_url),
            'description' => Str::limit(trim(strip_tags((string) (
                data_get($snapshot, 'product.storefront.summary')
                ?? data_get($snapshot, 'product.storefront.short_description')
                ?? data_get($snapshot, 'product.attributes.short_description')
                ?? data_get($snapshot, 'product.storefront.description')
            ))), 160),
            'quantity' => $item->quantity.' pcs',
            'unit_price' => $item->unit_price === null ? null : $this->money($item->unit_price, $order),
            'merchandise' => $merchandise === null ? null : $this->money($merchandise, $order),
            'short' => $this->join([$item->quantity.' pcs', $shortSizes ?: data_get($custom, 'size_summary'), $options['Imprint'] ?? null]),
            'configuration' => $this->rows([
                'Size breakdown' => $groupedSizes ?: data_get($custom, 'size_summary'),
                'Fabric' => $options['Fabric'] ?? null,
                'Sleeve / pocket' => $options['Sleeve / pocket'] ?? null,
                'Hood / zipper' => $options['Hood / zipper'] ?? null,
                'Imprint' => $options['Imprint'] ?? null,
                'Names & numbers' => $options['Names & numbers'] ?? ($item->rosterRows() || data_get($custom, 'personalization_files') ? 'Personalization provided' : null),
                'Artwork selection' => data_get($custom, 'artwork_status'),
                'Sample' => match (data_get($custom, 'sample.requested')) {
                    true => 'Requested',
                    false => 'Not requested',
                    default => null,
                },
            ] + $options),
        ];
    }

    private function files(Order $order, OrderItem $item): array
    {
        $files = [];
        foreach (['artwork' => $item->artworkFiles(), 'personalisation' => array_values((array) data_get($item->customization, 'personalization_files', []))] as $kind => $entries) {
            foreach ($entries as $index => $file) {
                $path = data_get($file, 'path');
                $prefix = $kind === 'artwork' ? 'customer-artwork/' : 'customer-personalization/';
                $safe = is_string($path) && OrderArtworkPreview::underPrefix($path, $prefix);
                $type = $kind === 'artwork' ? (data_get($file, 'purpose') === 'reference' ? 'Artwork reference' : 'Artwork') : 'Personalization';
                if (! is_string($path) || blank($path)) {
                    continue;
                }
                $params = ['order' => $order, 'orderItem' => $item, 'kind' => $kind, 'fileIndex' => $index];
                $mime = data_get($file, 'mime_type');
                $files[] = [
                    'name' => $this->filename(data_get($file, 'original_name'), $type.' file'),
                    'meta' => $this->join([
                        $type,
                        OrderArtworkPreview::typeLabel($file),
                        data_get($file, 'size') > 0 ? number_format(data_get($file, 'size') / 1024, 1).' KB' : null,
                    ]),
                    'description' => data_get($file, 'artwork_field_label'),
                    'url' => $safe ? route('account.orders.configuration-file', $params) : route('account.orders.show', $order),
                    'label' => $safe ? 'View sample file' : 'View order files',
                    'preview' => $safe && $kind === 'artwork' && OrderArtworkPreview::allowsDetectedMime($mime)
                        ? $this->httpsImage(route('account.orders.configuration-file.preview', array_diff_key($params, ['kind' => true])))
                        : null,
                ];
            }
        }

        return $files;
    }

    private function address(mixed $address): array
    {
        return array_values($this->rows([
            trim(data_get($address, 'first_name').' '.data_get($address, 'last_name')),
            data_get($address, 'company_name'),
            data_get($address, 'address_line_1'),
            data_get($address, 'address_line_2'),
            trim($this->join([data_get($address, 'city'), data_get($address, 'state')], ', ').' '.data_get($address, 'postal_code')),
            data_get($address, 'country'),
        ]));
    }

    private function paymentMethod(Order $order): ?string
    {
        return data_get($order->payment_method, 'label') ?? data_get($order->payment_method, 'name');
    }

    private function rows(array $rows): array
    {
        return array_filter($rows, fn ($value) => is_scalar($value) && filled($value));
    }

    private function join(array $values, string $separator = ' · '): string
    {
        return implode($separator, $this->rows($values));
    }

    private function amounts(array $amounts, Order $order): array
    {
        return array_map(fn ($amount) => $this->money($amount, $order), array_filter($amounts, fn ($amount) => $amount !== null));
    }

    private function money(float|int|string $amount, Order $order): string
    {
        return MarketContext::format($amount, $order->currency);
    }

    private function date(?DateTimeInterface $date): ?string
    {
        return $date?->format('d M Y · g:i A');
    }

    private function filename(?string $name, string $fallback): string
    {
        return basename(str_replace('\\', '/', (string) $name)) ?: $fallback;
    }

    public function httpsImage(?string $url): ?string
    {
        if (is_string($url) && str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            $url = rtrim((string) config('app.url'), '/').$url;
        }

        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $parts = parse_url($url);

        return ($parts['scheme'] ?? null) === 'https' && ! isset($parts['user']) && ! isset($parts['pass']) ? $url : null;
    }
}
