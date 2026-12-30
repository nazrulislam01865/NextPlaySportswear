@php
    $order = $emailMessage->staffOrder;
@endphp
{{ $emailMessage->heading }}
@foreach ($emailMessage->introLines as $line)
{{ $line }}
@endforeach

Order number: {{ $order['summary']['number'] }}
{{ $order['summary']['subline'] }}
{{ $order['summary']['amount_label'] }}: {{ $order['summary']['amount'] }}
{{ $order['summary']['status'] }}
{{ $emailMessage->actionText }}: {{ $emailMessage->actionUrl }}

@foreach (['note', 'attachment_notice', 'forward_context'] as $line)
@if (filled($order[$line] ?? null))
{{ $order[$line] }}
@endif
@endforeach
@if ($order['event'] === 'paid')
Next action
Prepare artwork
Confirm the order requirements, check uploaded files and prepare the final proof. Upload it against the correct order line and version, then send it for customer approval.

Payment confirmation
@foreach ($order['confirmation'] as $label => $value)
{{ $label }}: {{ $value }}
@endforeach
@else
Review before confirmation
@foreach ($order['checks'] as $label => $value)
{{ $label }}: {{ $value }}
@endforeach
@endif

Customer information
@foreach ($order['customer'] as $label => $value)
{{ $label }}: {{ $value }}
@endforeach
@if (filled($order['customer_note']))
Customer note: {{ $order['customer_note'] }}
@endif
@if ($order['event'] === 'placed')
@foreach ($order['addresses'] as $label => $lines)
{{ $label }}
{{ implode(', ', $lines) }}
@endforeach
@endif

@if ($order['products'])
Product & customization
{{ $order['count'] }}
@foreach ($order['products'] as $product)
{{ $product['name'] }}
@if ($product['sku'])
SKU: {{ $product['sku'] }}
@endif
{{ $product['description'] }}
Quantity: {{ $product['quantity'] }}
@if ($product['unit_price'])
Unit price: {{ $product['unit_price'] }}
@endif
@if ($product['merchandise'])
Merchandise: {{ $product['merchandise'] }}
@endif
@foreach ($product['configuration'] as $label => $value)
{{ $label }}: {{ $value }}
@endforeach

@endforeach
@endif
@if ($order['files'] || $order['documents'])
Artwork & attachments
@foreach ($order['files'] as $file)
{{ $file['name'] }} · {{ $file['meta'] }}
{{ $file['description'] }}
{{ $file['url'] }}
@endforeach
Supporting documents
@foreach ($order['documents'] as $label => $document)
{{ $label }}: {{ $document['name'] }}{{ !empty($document['attached']) ? ' (attached)' : '' }}
{{ empty($document['attached']) ? $document['url'] : '' }}
@endforeach
@endif

@if ($order['event'] === 'paid')
Check before artwork preparation
@foreach ($order['checks'] as $label => $value)
{{ $label }}: {{ $value }}
@endforeach
@else
Shipping & fulfilment
@foreach ($order['shipping'] as $label => $value)
{{ $label }}: {{ $value }}
@endforeach

Payment & order value
@foreach ($order['totals'] as $label => $value)
{{ $label }}: {{ $value }}
@endforeach
@if ($order['summary']['amount'] !== null)
Order total: {{ $order['summary']['amount'] }}
@endif
@foreach ($order['payment'] as $label => $value)
{{ $label }}: {{ $value }}
@endforeach
@endif

Required team actions
@foreach ($order['actions'] as $label => $value)
{{ $order['event'] === 'paid' ? $loop->iteration.'. ' : '' }}{{ $label }}: {{ $value }}
@endforeach

{{ config('transactional_email.brand.name', 'NextPlay Sportswear') }}
Internal order notification · Do not forward to customers.
