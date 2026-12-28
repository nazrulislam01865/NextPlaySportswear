@props(['logoUrl', 'branded' => false])

@if ($branded)
@php
    // The storefront navigation already uses this wordmark when the
    // administrator has not configured a full custom header logo.
    $brandedLogoUrl = !\App\Support\StorefrontBranding::hasCustomLogo() && str_ends_with((string) parse_url($logoUrl, PHP_URL_PATH), '/images/logo.png')
        ? rtrim((string) config('app.url'), '/').'/images/checkout-wordmark.png'
        : $logoUrl;
@endphp
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;border-collapse:separate;border-spacing:0;">
    <tr>
        <td align="left" bgcolor="{{ config('transactional_email.design.navy') }}" style="padding:18px 30px;background-color:{{ config('transactional_email.design.navy') }};border-bottom:3px solid {{ config('transactional_email.design.orange') }};border-radius:14px 14px 0 0;">
            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="border-collapse:separate;"><tr><td bgcolor="#ffffff" style="padding:8px;background-color:#ffffff;">
                <img src="{{ $brandedLogoUrl }}" alt="{{ config('transactional_email.brand.name', 'NextPlay Sportswear') }}" width="185" style="display:block;width:auto;max-width:185px;max-height:44px;height:auto;border:0;outline:none;text-decoration:none;object-fit:contain;object-position:left center;" />
            </td></tr></table>
        </td>
    </tr>
</table>
@else
<table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="width:100%;border-collapse:collapse;table-layout:fixed;">
    <tr>
        <td align="left" style="padding:0 0 28px;">
            <img src="{{ $logoUrl }}" alt="{{ config('transactional_email.brand.name', 'NextPlay Sportswear') }}" width="320" style="display:block;width:auto;max-width:100%;max-height:52px;height:auto;border:0;outline:none;text-decoration:none;object-fit:contain;object-position:left center;" />
        </td>
    </tr>
    <tr>
        <td height="1" style="height:1px;line-height:1px;font-size:1px;border-top:1px solid {{ config('transactional_email.design.divider') }};">&nbsp;</td>
    </tr>
</table>

@endif
