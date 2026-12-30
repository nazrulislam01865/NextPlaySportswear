<?php

namespace App\Services\Email;

use App\Data\EmailMessage;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Payments\Money;
use App\Support\MarketContext;
use App\Support\OrderArtworkPreview;
use App\Support\PrivateFileType;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class StaffOrderEmailData
{
    public function __construct(private readonly CustomerOrderEmailData $customers) {}

    public function build(Order $order, ?OrderPayment $payment = null): ?array
    {
        $order->loadMissing('items');
        $receipt = $payment ? $this->customers->receipt($order, $payment) : null;
        if ($payment && ! $receipt) {
            return null;
        }

        $source = $this->customers->placed($order);
        $summary = $receipt['summary'] ?? $source['summary'];
        if ($receipt) {
            $summary['subline'] = 'Paid '.$receipt['confirmation']['Payment date'];
        }
        $confirmation = $receipt['confirmation'] ?? [];
        if ($payment) {
            $confirmation['Payment provider'] = Str::headline($payment->provider);
        }
        $paymentMethod = $order->payment_method;
        $shippingMethod = $order->shipping_method;
        $currency = $order->currency;
        $money = fn (int $amount): string => MarketContext::format(Money::fromMinor($amount, $currency), $currency);
        $minor = fn ($value): int => Money::toMinor((string) ($value ?? 0), $currency);
        $ship = $minor($order->displayShippingTotal());
        $remote = $minor($order->rural_surcharge_total);
        $base = data_get($shippingMethod, 'base_price');
        $components = [
            'Merchandise subtotal' => $minor($order->subtotal),
            'Customization' => $minor($order->displayCustomizationTotal()),
            'Discount' => -$minor($order->discount_total),
            'Shipping' => $ship,
            'Remote area surcharge' => $remote,
            'Tax' => $minor($order->tax_total),
        ];
        $grand = $minor($order->grand_total);
        $componentsSum = array_sum($components);
        // Checkout includes the surcharge in shipping; direct invoices store it separately.
        if ($remote > 0 && (($base !== null && $ship === $minor($base) + $remote)
            || ($order->direct_invoice_id === null && $componentsSum - $remote === $grand))) {
            $components['Shipping'] = $ship - $remote;
        }
        $difference = $grand - array_sum($components);
        $start = data_get($shippingMethod, 'delivery_estimate.start_event');
        $productionMin = (int) data_get($shippingMethod, 'delivery_estimate.production_minimum_days');
        $productionMax = (int) data_get($shippingMethod, 'delivery_estimate.production_maximum_days');
        $shipmentPlan = data_get($order->information, 'shipment_plan') ?? data_get($order->shipping_address, 'shipment_plan');
        $files = $this->files($order);
        $missingRoster = $order->items->contains(fn (OrderItem $item) => data_get($item->customization, 'configuration.roster_enabled')
            && $item->rosterRows() === [] && ! data_get($item->customization, 'personalization_files'));
        $documents = ['Order details' => ['name' => 'Order details PDF', 'url' => route('admin.orders.export-pdf', $order)]];
        if ($order->direct_invoice_id !== null) {
            $documents['Invoice'] = ['name' => 'Direct invoice PDF', 'url' => route('admin.direct-invoices.pdf', $order->direct_invoice_id)];
        }
        $customer = $this->rows([
            'Customer' => $order->customer_name,
            'Email' => $order->customer_email,
            'Phone' => $order->customer_phone,
            'Order status' => $payment ? null : $order->statusLabel(),
        ]);
        $products = $order->items->values()->map(function (OrderItem $item, int $index) use ($source): array {
            $product = $source['products'][$index];
            // Older snapshots stored selected options directly on customization.
            foreach ((array) data_get($item->customization, 'selected_options', []) as $option) {
                if (is_array($option) && is_string($option['label'] ?? null) && is_scalar($option['value'] ?? null)) {
                    $product['configuration'][$option['label']] ??= (string) $option['value'];
                }
            }

            return $product;
        })->all();

        return [
            'event' => $payment ? 'paid' : 'placed',
            'summary' => $summary,
            'confirmation' => $confirmation,
            'customer' => $customer,
            'customer_note' => $order->customer_note,
            'addresses' => $source['addresses'],
            'products' => $products,
            'count' => $source['count'],
            'files' => $files,
            'documents' => $documents,
            'shipping' => $this->rows([
                'Shipping method' => $source['delivery']['Delivery method'] ?? null,
                'Shipment plan' => match ($shipmentPlan) {
                    'separate' => 'Separate shipment',
                    'together' => 'Ship together',
                    default => null,
                },
                'Carrier / surcharge' => $this->combine([
                    data_get($shippingMethod, 'carrier') ?? data_get($shippingMethod, 'provider'),
                    data_get($shippingMethod, 'rural_surcharge.region') ?? data_get($shippingMethod, 'rural_surcharge.label'),
                ]),
                'Base shipping' => $money($components['Shipping']),
                'Remote surcharge' => $money($remote),
                'Total shipping' => $money($components['Shipping'] + $remote),
                'Estimated delivery' => $source['delivery']['Estimated delivery'] ?? null,
                'Estimate starts' => match ($start) {
                    'artwork_confirmation' => 'After artwork approval',
                    'order_placement' => 'At order placement',
                    default => null,
                },
                'Production duration' => $productionMin > 0
                    ? ($productionMax > $productionMin ? $productionMin.'–'.$productionMax : $productionMin).' business days'
                    : null,
            ]),
            'totals' => $summary['amount'] === null ? [] : array_map($money, $components),
            'payment' => $this->rows([
                'Payment method' => $source['delivery']['Payment method'] ?? data_get($paymentMethod, 'title'),
                'Payment provider' => data_get($paymentMethod, 'provider') ? Str::headline(data_get($paymentMethod, 'provider')) : null,
                'Payment status' => $summary['status'],
            ]),
            'checks' => [
                'Address validation' => 'Confirm the shipping address, country and postcode before release.',
                'Price reconciliation' => $summary['amount'] === null
                    ? 'Confirm the price when the pending quotation is finalized.'
                    : ($difference === 0
                        ? 'Recorded merchandise, charges, discount and tax reconcile to the order total.'
                        : 'The recorded order total differs from the listed components by '.$money(abs($difference)).'. Review the saved charges.'),
                'Personalization' => $missingRoster
                    ? 'Personalization was selected, but no roster is saved. Confirm the names and numbers before production.'
                    : 'Confirm the names and numbers roster where personalization is required.',
            ],
            'actions' => $payment ? [
                'Verify requirements' => 'Confirm personalization, roster, product details and artwork inputs.',
                'Prepare artwork' => 'Create the final production artwork for the selected order item.',
                'Upload and notify' => 'Upload the new proof with its version and send the approval request.',
                'Hold production' => 'Do not release the order until final artwork approval and other required checks are complete.',
            ] : [
                'Payment' => $summary['tone'] === 'paid' ? 'Payment verified in full.' : 'Verify payment before production release.',
                'Delivery' => 'Validate the address, surcharge and schedule.',
                'Artwork' => 'Review the files and prepare the proof for approval.',
                'Personalization' => 'Collect or confirm the names and numbers roster where required.',
                'Production' => 'Release only after required approvals.',
            ],
        ];
    }

    public function message(Order $order, array $data, string $key, ?int $settlementId = null): EmailMessage
    {
        $paid = $data['event'] === 'paid';
        $message = new EmailMessage(
            key: $key,
            recipients: [],
            subject: $paid ? 'Payment received — start artwork preparation: '.$order->order_number : 'New order for review: '.$order->order_number.' | NextPlay Sportswear',
            heading: $paid ? 'Payment received — start artwork preparation' : 'New order received',
            introLines: [$paid
                ? 'The customer has paid in full. Please review the order and assign artwork preparation.'
                : 'Review the payment, customization, artwork and delivery details before releasing the order to production.'],
            actionText: 'Open order in admin',
            actionUrl: route('admin.orders.show', $order),
            metadata: ['order_id' => $order->id, 'settling_payment_id' => $settlementId],
        );
        $message->staffOrder = $data;

        return $message;
    }

    private function files(Order $order): array
    {
        $files = [];
        $disk = Storage::disk('local');
        foreach ($order->items as $item) {
            $groups = [
                ['Artwork', 'customer-artwork/', $item->artworkFiles(), 'admin.orders.artwork.show', 'artworkIndex'],
                ['Personalization', 'customer-personalization/', array_values((array) data_get($item->customization, 'personalization_files', [])), 'admin.orders.personalization.show', 'fileIndex'],
            ];
            foreach ($groups as [$label, $prefix, $entries, $route, $indexKey]) {
                foreach ($entries as $index => $file) {
                    $path = data_get($file, 'path');
                    if (! is_string($path) || ! OrderArtworkPreview::underPrefix($path, $prefix)) {
                        continue;
                    }
                    $params = ['order' => $order, 'orderItem' => $item, $indexKey => $index];
                    $exists = $disk->exists($path);
                    $image = $exists && $label === 'Artwork' && OrderArtworkPreview::isCandidate($file)
                        && OrderArtworkPreview::allowsDetectedMime(PrivateFileType::detect($disk, $path));
                    $files[] = [
                        'name' => basename(str_replace('\\', '/', (string) data_get($file, 'original_name', $label))),
                        'meta' => $this->combine([$label, OrderArtworkPreview::typeLabel($file), $exists ? number_format($disk->size($path) / 1024, 1).' KB' : 'File unavailable']),
                        'description' => data_get($file, 'artwork_field_label') ?: ($label === 'Artwork' && data_get($file, 'purpose') === 'reference' ? 'Artwork reference supplied with this order.' : null),
                        'url' => $exists ? route($route, $params + ['download' => 1]) : null,
                        'preview' => $image ? $this->customers->httpsImage(route($route, $params)) : null,
                    ];
                }
            }
        }

        $order->loadMissing('artworkProofs');
        foreach ($order->artworkProofs as $proof) {
            foreach ([
                ['proof', 'Artwork proof', $proof->file_path, $proof->original_name, 'artwork-proofs/'],
                ['reference', 'Revision reference', $proof->reference_path, $proof->reference_name, 'artwork-revisions/'],
            ] as [$type, $label, $path, $name, $prefix]) {
                if (! is_string($path) || ! OrderArtworkPreview::underPrefix($path, $prefix)) {
                    continue;
                }

                $exists = $disk->exists($path);
                $params = ['order' => $order, 'proof' => $proof, 'type' => $type];
                $name = basename(str_replace('\\', '/', $name ?: $label));
                $files[] = [
                    'name' => $name,
                    'meta' => $this->combine([$label.' · Version '.$proof->version, OrderArtworkPreview::typeLabel(['original_name' => $name]),
                        $exists ? number_format($disk->size($path) / 1024, 1).' KB' : 'File unavailable']),
                    'description' => null,
                    'url' => $exists ? route('admin.orders.artwork-proofs.file', $params + ['download' => 1]) : null,
                    'preview' => $exists && OrderArtworkPreview::isCandidate(['original_name' => $name])
                        && OrderArtworkPreview::allowsDetectedMime(PrivateFileType::detect($disk, $path))
                        ? $this->customers->httpsImage(route('admin.orders.artwork-proofs.file', $params))
                        : null,
                ];
            }
        }

        return $files;
    }

    private function rows(array $rows): array
    {
        return array_filter($rows, fn ($value) => is_scalar($value) && filled($value));
    }

    private function combine(array $parts): string
    {
        return implode(' · ', $this->rows($parts));
    }
}
