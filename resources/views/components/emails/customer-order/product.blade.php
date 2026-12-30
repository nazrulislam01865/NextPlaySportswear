@props(['product', 'full' => false])
<x-emails.customer-order.panel>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;table-layout:fixed;">
        <tr>
            @if ($product['image'])
                <td class="np-order-mail-thumbnail" width="100" valign="top" style="width:100px;padding-right:23px;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;table-layout:fixed;border:1px solid {{ config('transactional_email.design.divider') }};border-radius:4px;">
                        <tr><td class="np-order-mail-product-image" align="center" valign="middle" height="98" style="height:98px;">
                            <img src="{{ $product['image'] }}" width="98" alt="{{ $product['name'] }}" style="display:block;width:auto;max-width:100%;max-height:98px;height:auto;border:0;">
                        </td></tr>
                    </table>
                </td>
            @endif
            <td valign="top" style="overflow-wrap:anywhere;">
                <strong style="font-size:14px;line-height:1.35;">{{ $product['name'] }}</strong>
                @if ($product['sku'])
                    <div style="margin:3px 0 0;color:#41536C;">{{ $product['sku'] }}</div>
                @endif
                @if ($full ? $product['description'] : $product['short'])
                    <div style="margin:5px 0 0;color:#41536C;">{{ $full ? $product['description'] : $product['short'] }}</div>
                @endif
            </td>
        </tr>
    </table>
    @if ($full)
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;margin:14px 0 0;border-top:1px solid {{ config('transactional_email.design.divider') }};table-layout:fixed;">
            <tr>
                @foreach (array_filter(['Quantity' => $product['quantity'], 'Unit price' => $product['unit_price'], 'Merchandise' => $product['merchandise']]) as $label => $value)
                    <td class="np-order-mail-metric" align="{{ $loop->last && ! $loop->first ? 'right' : 'left' }}" valign="top" style="padding:12px 0 0;overflow-wrap:anywhere;">
                        <div class="np-order-mail-metric-label" style="font-size:12px;color:#41536C;">{{ $label }}</div><strong>{{ $value }}</strong>
                    </td>
                @endforeach
            </tr>
        </table>
        @if ($product['configuration'])
            <div style="margin:13px 0 0;padding:12px 0 3px;border-top:1px solid {{ config('transactional_email.design.divider') }};"><strong>Configuration</strong></div>
            <x-emails.customer-order.rows :rows="$product['configuration']" />
        @endif
    @endif
</x-emails.customer-order.panel>
