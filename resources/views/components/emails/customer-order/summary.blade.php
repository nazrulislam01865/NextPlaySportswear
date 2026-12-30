@props(['summary'])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;table-layout:fixed;margin:17px 0 0;border:1px solid {{ config('transactional_email.design.divider') }};background:{{ config('transactional_email.design.soft') }};font-size:13px;">
    <tr>
        <td class="np-order-mail-summary-cell" width="54%" valign="top" style="padding:15px;overflow-wrap:anywhere;">
            <div style="color:#41536C;font-size:12px;">Order number</div>
            <div style="font-size:17px;font-weight:700;line-height:1.35;">{{ $summary['number'] }}</div>
            @if ($summary['subline'])
                <div style="color:#41536C;font-size:12px;">{{ $summary['subline'] }}</div>
            @endif
        </td>
        <td class="np-order-mail-summary-cell np-order-mail-summary-right" width="46%" align="right" valign="top" style="padding:15px;overflow-wrap:anywhere;">
            @if ($summary['amount'] !== null)
                <div style="color:#41536C;font-size:12px;">{{ $summary['amount_label'] }}</div>
                <div style="font-size:22px;font-weight:700;line-height:1.3;">{{ $summary['amount'] }}</div>
            @endif
            <x-emails.customer-order.badge :label="$summary['status']" :tone="$summary['tone']" />
        </td>
    </tr>
</table>
