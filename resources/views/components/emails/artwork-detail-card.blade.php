@props(['details'])
@php
    $theme = config('transactional_email.design');
    $orderNumber = $details['Order number'] ?? $details['Order Number'] ?? null;
    $version = $details['Artwork version'] ?? $details['Proof Version'] ?? null;
    $product = $details['Product'] ?? null;
    $sku = $details['SKU'] ?? null;
    $artwork = $details['Design'] ?? null;
@endphp
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;table-layout:fixed;border-collapse:separate;border-spacing:0;border:1px solid {{ $theme['divider'] }};border-radius:9px;background-color:{{ $theme['soft'] }};font-family:{{ $theme['font'] }};font-size:17px;line-height:1.5;color:{{ $theme['text'] }};word-wrap:break-word;">
    <tr>
        @foreach (['Order number' => $orderNumber, 'Artwork version' => $version] as $label => $value)
        <td width="50%" valign="top" class="np-mail-detail-cell" style="width:50%;padding:18px;font-size:17px;word-wrap:break-word;overflow-wrap:anywhere;">
            <span style="color:{{ $theme['muted'] }};">{{ $label }}</span><br><strong>{{ $value ?? '—' }}</strong>
        </td>
        @endforeach
    </tr>
    @if (filled($product) || filled($artwork) || filled($sku))
    <tr>
        <td colspan="2" class="np-mail-detail-cell" style="padding:18px;border-top:1px solid {{ $theme['divider'] }};font-size:17px;word-wrap:break-word;overflow-wrap:anywhere;">
            @if(filled($product) || filled($artwork))
            <span style="color:{{ $theme['muted'] }};">{{ filled($product) ? 'Product' : 'Artwork' }}</span><br>
            <strong>{{ $product ?? $artwork }}</strong>
            @endif
            @if(filled($sku))
            <br><span style="color:{{ $theme['muted'] }};">{{ $sku }}</span>
            @endif
        </td>
    </tr>
    @endif
</table>
