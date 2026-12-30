@props(['title'])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;table-layout:fixed;">
    <tr><td class="np-order-mail-section" style="padding-top:22px;">
        <h2 style="margin:0 0 10px;font-size:17px;line-height:1.3;font-weight:700;color:{{ config('transactional_email.design.navy') }};">{{ $title }}</h2>
        {{ $slot }}
    </td></tr>
</table>
