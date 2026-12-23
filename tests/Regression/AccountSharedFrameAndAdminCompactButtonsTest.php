<?php

// Source-level guard for the shared account frame and compact admin action sizing.
$root = dirname(__DIR__, 2);
$read = static function (string $file) use ($root): string {
    $contents = file_get_contents($root.'/'.$file);
    if ($contents === false) {
        throw new RuntimeException('Missing file: '.$file);
    }
    return $contents;
};

$frame = $read('resources/views/components/storefront/account/frame.blade.php');
$page = $read('resources/views/components/storefront/account/page.blade.php');
$shell = $read('resources/views/components/storefront/account/shell.blade.php');
$rewards = $read('resources/views/components/storefront/account/rewards/page.blade.php');
$orders = $read('resources/views/components/storefront/account/orders/page.blade.php');
$adminCss = $read('resources/css/admin.css');
$storefrontCss = $read('resources/css/storefront.css');

$assert = static function (bool $valid, string $message): void {
    if (! $valid) throw new RuntimeException($message);
};

$assert(str_contains($frame, 'acct-page-head'), 'Shared frame must render a compact account heading in the content column.');
$assert(str_contains($frame, 'acct-frame'), 'Shared frame must render the consistent account grid.');
$assert(substr_count($frame, '<x-storefront.account.sidebar') === 1, 'Shared frame must have one sidebar.');
$assert(str_contains($frame, 'acct-content'), 'All account content uses the shared prototype content column.');
$assert(str_contains($page, '<x-storefront.account.frame'), 'Dashboard and order history use the frame.');
$assert(str_contains($shell, '<x-storefront.account.frame'), 'Profile, addresses, payments and order subpages use the frame.');
$assert(str_contains($rewards, '<x-storefront.account.frame'), 'Rewards and referrals use the same frame.');
$assert(! str_contains($orders, '<h2 class="mt-2'), 'Order subpages do not duplicate the main hero title.');
$assert(! str_contains($orders, '$errors->any()'), 'Order subpages do not duplicate the shared error summary.');
$assert(str_contains($adminCss, 'NEXTPLAY_ADMIN_COMPACT_ACTIONS'), 'Admin buttons have a scoped centralized compact style.');
$theme = $read('resources/css/storefront-theme.css');
$assert(str_contains($adminCss, 'height: var(--np-button-height-compact) !important'), 'Admin full-size buttons must use the shared compact height.');
$assert((bool) preg_match('/--np-button-height-compact:\s*calc\(var\(--np-button-unit\)\s*\*\s*2\.25\)/', $theme), 'At the default 16px unit the compact height must still resolve to 36px.');
$assert(str_contains($adminCss, '.product-add-button') && str_contains($adminCss, '.admin-modern-button'), 'Compact styling includes legacy and reusable buttons.');
$assert(str_contains($storefrontCss, '@import "./account-prototype-frame.css"'), 'Storefront must load the shared account theme.');
$assert(str_contains($orders, '<x-slot:actions>'), 'Order actions should use the shared page heading slot.');

echo "Shared account layout and compact admin button regression passed.\n";
