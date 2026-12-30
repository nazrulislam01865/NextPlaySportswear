@props(['soft' => false, 'warning' => false, 'padding' => '15px'])
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;table-layout:fixed;border:1px solid {{ $warning ? '#F0D4B1' : config('transactional_email.design.divider') }};background:{{ $warning ? '#FCF6EB' : ($soft ? '#F3F5F8' : '#FFFFFF') }};font-size:13px;line-height:1.55;">
    <tr><td class="np-order-mail-panel" style="padding:{{ $padding }};overflow-wrap:anywhere;">{{ $slot }}</td></tr>
</table>
