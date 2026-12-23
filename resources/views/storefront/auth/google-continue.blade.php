<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta http-equiv="refresh" content="0;url={{ $url }}">
    <link rel="stylesheet" href="{{ asset('css/storefront-typography.css') }}?v=b55bc13115">
    <title>Continuing to Google | NextPlay Sportswear</title>
</head>
<body style="margin:0;padding:48px 16px;font-family:var(--np-font-body);font-size:var(--nps-body);text-align:center;color:#0b2545">
    <p role="status">Taking you to Google…</p>
    <p><a href="{{ $url }}" style="color:inherit">Continue to Google</a> if nothing happens.</p>
</body>
</html>
