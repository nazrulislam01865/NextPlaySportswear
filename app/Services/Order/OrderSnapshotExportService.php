<?php

namespace App\Services\Order;

use App\Models\Order;
use App\Models\OrderItem;
use App\Payments\Exceptions\PaymentGatewayException;
use App\Payments\Money;

/** Safe, read-only export of the order's own persisted commercial snapshot. */
final class OrderSnapshotExportService
{
    public function __construct(private readonly OrderPdfService $pdf) {}

    public function pdf(Order $order): string
    {
        $order->loadMissing('items');
        $currency = strtoupper((string)$order->currency);
        $financials = $this->financials($order);
        $lines = [
            (string) config('storefront.name','NextPlay Sportswear'),
            'ORDER DETAILS '.$order->order_number,
            'Placed: '.($order->placed_at ? $order->placed_at->copy()->utc()->format('Y-m-d H:i').' UTC' : 'Not recorded'),
            'Order source: '.$this->source($order),
            'Order status: '.$order->statusLabel(),
            'Payment status: '.$order->paymentStatusLabel(),
            'Fulfillment status: '.$order->fulfillmentStatusLabel(),
            'Currency: '.$currency,
        ];
        if ($order->direct_invoice_id && filled(data_get($order->information,'invoice_number'))) {
            $lines[]='Source invoice: '.$this->text(data_get($order->information,'invoice_number'));
        }
        $lines=[...$lines,'','CUSTOMER',
            'Name: '.$this->text($order->customer_name),'Email: '.$this->text($order->customer_email),
            'Phone: '.$this->text($order->customer_phone),
            'Company: '.$this->text(data_get($order->information,'company')),
            'Reference: '.$this->text(data_get($order->information,'external_reference')),
            '', 'SHIPPING ADDRESS', ...$this->addressLines($order->shipping_address),
            '', 'BILLING ADDRESS',
            ...$this->billingLines($order),
            'Shipping method: '.$this->text(data_get($order->shipping_method,'title') ?? data_get($order->shipping_method,'label') ?? data_get($order->shipping_method,'name')),
            'Estimated delivery: '.$this->text($order->formattedEstimatedDelivery()),
            '', 'ORDER ITEMS',
        ];
        foreach ($order->items as $index=>$item) {
            $lines[] = ($index+1).'. '.$this->text($item->product_name).' | '.$this->text($item->sku ?: 'Custom item');
            $lines[] = 'Quantity: '.$item->quantity.' | Unit price: '.$currency.' '.$this->decimal($item->unit_price,$currency);
            $lines[] = 'Customization/unit: '.$currency.' '.$this->decimal($item->customization_unit_price,$currency)
                .' | Line total: '.$currency.' '.$this->decimal($item->line_total,$currency);
            foreach ($this->specifications($item) as $spec) $lines[] = '  '.$spec;
            foreach ($this->artworkNames($item) as $file) $lines[] = '  Artwork: '.$file;
            $lines[]='';
        }
        if ($order->items->isEmpty()) $lines[]='No order items recorded.';
        $lines=[...$lines,'ORDER FINANCIAL SUMMARY'];
        foreach ($this->totals($order) as $label=>$amount) $lines[] = $label.': '.$currency.' '.$amount;
        foreach ($financials as $label=>$value) {
            $lines[] = $label.': '.($value === '' ? 'Not available' : ($label==='Financial note' ? $value : $currency.' '.$value));
        }
        if (filled($order->customer_note)) {
            $lines[]='';$lines[]='CUSTOMER NOTE';$lines[]=$this->text($order->customer_note);
        }
        $lines[]='';$lines[]='Order snapshot, not a payment receipt.';
        // Shared paginated renderer keeps long item/specification lists printable.
        $lines=array_map(static fn ($line)=>iconv('UTF-8','ASCII//TRANSLIT//IGNORE',(string)$line) ?: (string)$line,$lines);
        // Preserve multiline notes/addresses before the existing ASCII renderer.
        $lines=collect($lines)->flatMap(fn($line)=>preg_split('/\R/',(string)$line) ?: [''])->all();
        return $this->pdf->pagedDocument($lines,'Order '.$order->order_number);
    }

    /** Write a row per item (order-level amounts explicitly repeat). */
    public function csv(Order $order, $stream): void
    {
        $order->loadMissing('items');
        $currency = strtoupper((string)$order->currency);
        $totals = $this->totals($order);
        $financials = $this->financials($order);
        $headers = ['Order number','Order source','Currency','Order status','Payment status','Fulfillment status','Item number',
            'Product','SKU or reference','Quantity','Unit price','Customization per unit','Line total','Saved specifications and size breakdown','Artwork filenames',
            ...array_map(fn($label)=>$label.' (order, repeated)',array_keys($totals)),
            ...array_map(fn($label)=>$label.' (order, repeated)',array_keys($financials)),
        ];
        // UTF-8 BOM for Excel and explicit CSV delimiter/quote/escape behavior.
        fwrite($stream,"\xEF\xBB\xBF");
        fputcsv($stream,$headers,',','"','');
        $rows = $order->items->isEmpty() ? [null] : $order->items;
        foreach ($rows as $index=>$item) {
            $row = [
                $this->csvText($order->order_number),$this->csvText($this->source($order)),$this->csvText($currency),
                $this->csvText($order->statusLabel()),$this->csvText($order->paymentStatusLabel()),$this->csvText($order->fulfillmentStatusLabel()),
                $item ? $index+1 : '',
                $item ? $this->csvText($item->product_name) : '',$item ? $this->csvText($item->sku) : '',
                $item ? (int)$item->quantity : '',$item ? $this->decimal($item->unit_price,$currency) : '',
                $item ? $this->decimal($item->customization_unit_price,$currency) : '',$item ? $this->decimal($item->line_total,$currency) : '',
                $item ? $this->csvText(implode('; ',$this->specifications($item))) : '',
                $item ? $this->csvText(implode('; ',$this->artworkNames($item))) : '',
                ...array_values($totals),
            ];
            foreach ($financials as $label=>$value) $row[] = $label==='Financial note' ? $this->csvText($value) : $value;
            fputcsv($stream,$row,',','"','');
        }
    }

    private function source(Order $order): string
    {
        if ($order->direct_invoice_id) return 'Direct invoice';
        return match ((string)data_get($order->information,'source')) {
            'bulk_quote','quotation' => 'Bulk quote',
            default => 'Order',
        };
    }

    private function decimal(mixed $amount,string $currency): string
    {
        return number_format(Money::fromMinor(Money::toMinor((string)($amount ?? '0'),$currency),$currency),2,'.','');
    }

    private function totals(Order $order): array
    {
        $currency = strtoupper((string)$order->currency);
        $money=fn($amount)=>$this->decimal($amount,$currency);
        $shipping=Money::toMinor((string)$order->displayShippingTotal(),$currency);
        $additional=Money::toMinor((string)($order->rural_surcharge_total ?? '0'),$currency);
        // Existing checkout stores the surcharge inside shipping_total;
        // direct invoices record the separate amount. Display each once.
        if (!$order->direct_invoice_id) $shipping=max(0,$shipping-$additional);
        return [
            'Merchandise subtotal'=>$money($order->subtotal),
            'Customization charges'=>$money($order->displayCustomizationTotal()),
            'Discount (deducted)'=>$money($order->discount_total),
            'Shipping charges'=>$money(Money::fromMinor($shipping,$currency)),
            'Additional delivery fee'=>$money(Money::fromMinor($additional,$currency)),
            'Tax'=>$money($order->tax_total),
            'Grand total'=>$money($order->grand_total),
        ];
    }

    private function financials(Order $order): array
    {
        try {
            $state = $order->financialState();
            $currency = $state['currency'];
            $format=fn($minor)=>number_format(Money::fromMinor((int)$minor,$currency),2,'.','');
            return [
                'Recorded receipts'=>$format($state['gross_captured_minor']),
                'Confirmed refunds'=>$format($state['confirmed_refunded_minor']),
                'Net receipts'=>$format($state['net_received_minor']),
                'Recorded outstanding'=>$state['legacy_unverified_receipts'] ? '' : $format($state['outstanding_minor']),
                'Financial note'=>$state['legacy_unverified_receipts']
                    ? 'Legacy financial provenance requires verification; outstanding is not asserted.'
                    : 'Based on recorded receipts and confirmed refunds; refunds do not automatically reinstate collection.',
            ];
        } catch (PaymentGatewayException) {
            // Keep the recorded order snapshot exportable; never manufacture
            // receipt amounts from inconsistent financial entries.
            return ['Recorded receipts'=>'','Confirmed refunds'=>'','Net receipts'=>'','Recorded outstanding'=>'',
                'Financial note'=>'Financial review required; recorded payment amounts could not be reconciled.'];
        }
    }

    /** Only known, displayable immutable values; no credentials, raw JSON or storage paths. */
    private function specifications(OrderItem $item): array
    {
        $rows = [];
        $custom=(array)$item->customization;
        if (filled($custom['item_type'] ?? null)) $rows[]='Order type: '.$this->text($custom['item_type']);
        elseif ((bool)data_get($custom,'sample.requested')) $rows[]='Order type: Sample';
        foreach ((array)($custom['specifications'] ?? []) as $spec) {
            if (!is_array($spec) || !is_scalar($spec['label'] ?? null) || !is_scalar($spec['value'] ?? null)) continue;
            $rows[]=$this->text($spec['label']).': '.$this->text($spec['value']);
        }
        foreach ($item->selectedOptions() as $option) {
            $values=collect((array)$option['selected_values'])->pluck('label')->filter(fn($value)=>is_scalar($value))->map(fn($value)=>$this->text($value))->all();
            if (is_scalar($option['input_value'] ?? null) && filled($option['input_value'])) $values[]=$this->text($option['input_value']);
            if ($values) $rows[]=$this->text($option['group_label']).': '.implode(', ',$values);
        }
        foreach ($item->selectedSizes() as $size) {
            $rows[]='Size: '.$this->text($size['group_label']).' '.$this->text($size['size_label']).' x '.(int)$size['quantity'];
        }
        if (filled($custom['size_summary'] ?? null)) $rows[]='Size summary: '.$this->text($custom['size_summary']);
        foreach (['production'=>'Production','shipping'=>'Shipping'] as $key=>$label) {
            $value=data_get($custom,'fulfillment.'.$key.'.label');
            if (filled($value)) $rows[]=$label.': '.$this->text($value);
        }
        if (filled($custom['design_option'] ?? null)) $rows[]='Design: '.$this->text($custom['design_option']);
        // Roster snapshots may contain file references; export labels and
        // original names only, never a raw upload path or provider response.
        $fields=collect($item->rosterFields())->keyBy('key');
        $files=collect((array)($custom['personalization_files'] ?? []))
            ->filter(fn($file)=>is_array($file))->keyBy(fn($file)=>($file['row'] ?? '').':'.($file['key'] ?? ''));
        foreach ($item->rosterRows() as $index=>$roster) {
            $parts=[];
            if (filled($roster['size_label'] ?? null)) $parts[]='Size: '.$this->text($roster['size_label']);
            foreach ((array)($roster['values'] ?? []) as $key=>$value) {
                $field=$fields->get($key,[]);
                $upload=$files->get($index.':'.$key) ?? $files->get('-1:'.$key);
                if (is_array($upload)) {
                    $value=basename(str_replace('\\','/',(string)($upload['original_name'] ?? 'File')));
                } elseif (in_array(strtolower((string)($field['type'] ?? '')),['file','upload','image','attachment'],true)) {
                    continue;
                }
                if (filled($value)) $parts[]=$this->text($field['label'] ?? $key).': '.$this->text($value);
            }
            if ($parts) $rows[]='Roster '.($index+1).': '.implode(' | ',$parts);
        }
        if (filled($custom['notes'] ?? null)) $rows[]='Notes: '.$this->text($custom['notes']);
        return array_values(array_unique($rows));
    }

    private function artworkNames(OrderItem $item): array
    {
        return array_values(array_filter(array_map(fn($file)=>$this->text(basename(str_replace('\\','/',(string)($file['original_name'] ?? '')))),$item->artworkFiles())));
    }

    private function billingLines(Order $order): array
    {
        if (data_get($order->billing_address,'same_as_shipping')) return ['Same as shipping address.'];
        return $this->addressLines($order->billing_address);
    }

    private function addressLines(mixed $snapshot): array
    {
        $address=(array)data_get($snapshot,'address',$snapshot ?? []);
        return array_values(array_filter(array_map(fn($value)=>$this->text($value),[
            trim((string)($address['first_name'] ?? '').' '.(string)($address['last_name'] ?? '')),
            $address['company_name'] ?? null,$address['address_line_1'] ?? null,$address['address_line_2'] ?? null,
            $address['city'] ?? null,$address['state'] ?? null,$address['postal_code'] ?? null,$address['country'] ?? null,
        ]),fn($value)=>$value!==''));
    }

    private function text(mixed $value): string
    {
        if (!is_scalar($value)) return '';
        $value=(string)$value;
        // Expected export fields are display labels. A corrupt historical value
        // must never disclose an internal artwork or private filesystem path.
        $value=preg_replace('~(?:customer-artwork/|storage/app/private/|direct-invoices/)[^\s,;]+~i','[private file]',$value) ?? '';
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u','',$value) ?? '';
    }

    private function csvText(mixed $value): string
    {
        $value=$this->text($value);
        // Excel/Sheets may evaluate formulas even when preceded by whitespace,
        // Unicode separators, tabs, CR or LF. Prefix all risky untrusted cells.
        if (preg_match('/^(?:[\p{Z}\s\x{FEFF}]*)[=+@-]|^[\t\r\n]/u',$value)) return "'".$value;
        return $value;
    }
}
