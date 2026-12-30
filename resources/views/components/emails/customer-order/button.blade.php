@props(['url', 'label'])
@if (filled($url))
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:14px 0 0;max-width:100%;">
    <tr><td align="center" bgcolor="#C44D24" style="border-radius:4px;mso-padding-alt:10px 18px;">
        <a href="{{ $url }}" style="display:inline-block;padding:10px 18px;background:#C44D24;border-radius:4px;color:#FFFFFF;font-size:13px;font-weight:700;line-height:1.55;text-decoration:none;mso-padding-alt:0;">{{ $label }}</a>
    </td></tr>
</table>
@endif
