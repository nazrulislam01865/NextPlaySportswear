@props(['rows', 'align' => 'left', 'total' => null, 'spacious' => false])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;table-layout:fixed;font-size:13px;line-height:1.5;">
    @foreach ($rows as $label => $value)
        <tr>
            <td valign="top" width="43%" style="padding:{{ $spacious ? '6px' : '5px' }} 8px {{ $spacious ? '6px' : '5px' }} 0;color:#41536C;overflow-wrap:anywhere;">{{ $label }}</td>
            <td valign="top" align="{{ $align }}" style="padding:{{ $spacious ? '6px' : '5px' }} 0;overflow-wrap:anywhere;">{{ $value }}</td>
        </tr>
    @endforeach
    @if ($total !== null)
        <tr>
            <td style="padding:8px 0 0;border-top:1px solid {{ config('transactional_email.design.divider') }};font-weight:700;">Order total</td>
            <td align="right" style="padding:8px 0 0;border-top:1px solid {{ config('transactional_email.design.divider') }};font-size:20px;font-weight:700;overflow-wrap:anywhere;">{{ $total }}</td>
        </tr>
    @endif
</table>
