@props(['message'])
@php
    $theme = config('transactional_email.design');
    $brand = config('transactional_email.brand.name', 'NextPlay Sportswear');
    $site = rtrim((string) config('app.url'), '/');
    $siteLabel = preg_replace('/^www\./i', '', (string) parse_url($site, PHP_URL_HOST));
    $logo = \App\Support\TransactionalMailBrand::headerLogoUrl();
    if (! \App\Support\StorefrontBranding::hasCustomLogo() && str_ends_with((string) parse_url($logo, PHP_URL_PATH), '/images/logo.png')) {
        $logo = $site.'/images/checkout-wordmark.png';
    }
    $logo = app(\App\Services\Email\CustomerOrderEmailData::class)->httpsImage($logo);
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $message->subject }}</title>
    <style>
        @media screen and (max-width: 440px) {
            .np-order-mail-outer { padding:12px 6px !important; }
            .np-order-mail-inset { padding-left:12px !important; padding-right:12px !important; }
            .np-order-mail-summary-cell, .np-order-mail-address { display:block !important; width:auto !important; text-align:left !important; }
            .np-order-mail-summary-cell, .np-order-mail-panel { padding:11px !important; }
            .np-order-mail-summary-right { padding-top:0 !important; }
            .np-order-mail-section { padding-top:18px !important; }
            .np-order-mail-heading { font-size:22px !important; }
            .np-order-mail-address + .np-order-mail-address { border-left:0 !important; border-top:1px solid #DCE5EF !important; }
            .np-order-mail-metric { display:block !important; width:auto !important; text-align:left !important; padding:4px 0 !important; }
            .np-order-mail-metric-label { display:inline !important; padding-right:6px !important; }
            .np-order-mail-proof-image { width:76px !important; }
            .np-order-mail-thumbnail { width:68px !important; }
            .np-order-mail-product-image { height:66px !important; }
            .np-order-mail-product-image img { max-height:66px !important; }
        }
    </style>
</head>
<body style="margin:0;padding:0;background:#EDF1F4;color:{{ $theme['text'] }};font-family:{{ $theme['font'] }};font-size:14px;line-height:1.55;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;background:#EDF1F4;">
    <tr><td class="np-order-mail-outer" align="center" style="padding:18px 12px;">
        <!--[if mso]><table role="presentation" width="640" align="center" cellpadding="0" cellspacing="0"><tr><td><![endif]-->
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;max-width:640px;table-layout:fixed;background:#FFFFFF;border:1px solid {{ $theme['divider'] }};border-top:3px solid #C44D24;border-radius:7px;border-spacing:0;">
            <tr><td class="np-order-mail-inset" align="left" style="padding:15px 26px 14px;border-bottom:1px solid {{ $theme['divider'] }};font-size:24px;font-weight:700;color:{{ $theme['navy'] }};">
                @if ($logo)
                    <img src="{{ $logo }}" alt="{{ $brand }}" width="166" style="display:block;width:166px;max-width:100%;max-height:34px;height:auto;object-fit:contain;object-position:left;border:0;">
                @else
                    {{ $brand }}
                @endif
            </td></tr>
            <tr><td class="np-order-mail-inset" align="left" style="padding:22px 26px 24px;font-family:{{ $theme['font'] }};font-size:14px;line-height:1.55;color:{{ $theme['navy'] }};overflow-wrap:anywhere;">
                <h1 class="np-order-mail-heading" style="margin:0;font-size:25px;line-height:1.2;color:{{ $theme['navy'] }};font-weight:700;">{{ $message->heading }}</h1>
                @foreach ($message->introLines as $line)
                    <p style="margin:8px 0 0;color:#41536C;">{{ $line }}</p>
                @endforeach
                {{ $slot }}
            </td></tr>
            <tr><td class="np-order-mail-inset" align="left" style="padding:18px 26px 19px;background:{{ $theme['soft'] }};border-top:1px solid {{ $theme['divider'] }};border-radius:0 0 7px 7px;font-family:{{ $theme['font'] }};font-size:13px;line-height:1.65;color:#41536C;">
                <strong style="color:{{ $theme['navy'] }};">{{ $brand }}</strong>
                <div style="margin-top:4px;">Need help? Reply to this email or visit <a href="{{ $site }}" style="font-weight:600;color:{{ $theme['navy'] }};text-decoration:underline;">{{ $siteLabel }}</a>.</div>
            </td></tr>
        </table>
        <!--[if mso]></td></tr></table><![endif]-->
    </td></tr>
</table>
</body>
</html>
