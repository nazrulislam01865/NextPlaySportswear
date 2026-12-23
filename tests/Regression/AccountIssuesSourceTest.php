<?php

// Static source checks for the five My Account issue fixes (runs without Composer):
// php tests/Regression/AccountIssuesSourceTest.php
// These are source contracts only; they are not a substitute for browser checks.

$root = dirname(__DIR__, 2);
$read = static function (string $path) use ($root): string {
    $value = @file_get_contents($root.'/'.$path);
    if ($value === false) {
        fwrite(STDERR, "Missing source: {$path}\n");
        exit(1);
    }

    return $value;
};
$failures = [];
$expect = static function (bool $condition, string $message) use (&$failures): void {
    if (! $condition) {
        $failures[] = $message;
    }
};

$css = $read('resources/css/storefront.css');
$typography = $read('resources/css/storefront-typography.css');
$selectCss = $read('public/css/nextplay-select-ui.css');
$artworkIndex = $read('resources/views/storefront/account/artwork/index.blade.php');
$metricCard = $read('resources/views/components/storefront/account/metric-card.blade.php');
$artworkDetails = $read('resources/views/components/shared/order-artwork-details.blade.php');
$controller = $read('app/Http/Controllers/Storefront/Account/OrderCenterController.php');
$routes = $read('routes/web.php');
$profile = $read('resources/views/storefront/account/profile.blade.php');
$passwordInput = $read('resources/views/components/storefront/auth/password-input.blade.php');

// Issue 1: order artwork preview stays private and download-first.
$expect(str_contains($routes, "name('orders.configuration-file.preview')"), 'Preview route is registered in the authenticated account group.');
$expect(str_contains($routes, "name('orders.configuration-file')"), 'Existing download route is preserved.');
$expect(str_contains($controller, "'Content-Type' => 'application/octet-stream'"), 'Download still forces an attachment octet-stream.');
$expect(str_contains($controller, 'PrivateFileType::detect($disk, $path)') && str_contains($read('app/Support/PrivateFileType.php'), 'new \finfo(FILEINFO_MIME_TYPE)'), 'Preview MIME is detected from stored content.');
$expect(str_contains($read('app/Support/OrderArtworkPreview.php'), "['image/png', 'image/jpeg', 'image/webp']"), 'Preview allow-list is raster only.');
$expect(! preg_match('/image\/svg|text\/html/', $read('app/Support/OrderArtworkPreview.php')), 'SVG/HTML are never preview-allowed.');
$expect(str_contains($artworkDetails, 'x-on:error="previewFailed = true"'), 'Failed previews fall back to the file card.');
$expect(substr_count($artworkDetails, "route('account.orders.configuration-file', [\$order, \$item, 'artwork', \$index])") === 1, 'Every account file keeps a download link.');
$expect(! str_contains($artworkDetails, "Storage::url") && ! str_contains($artworkDetails, "['path']"), 'Artwork view never exposes storage paths.');

// Issue 2: profile password fields reuse the shared toggle component.
$expect(substr_count($profile, '<x-storefront.auth.password-input') === 4, 'All profile password fields, including the email-change confirmation, use the reusable toggle.');
$expect(substr_count($profile, 'variant="account"') === 4, 'Profile uses the account variant of the password input.');
$expect(! str_contains($profile, 'type="password"'), 'No profile password field bypasses the toggle component.');
$expect(str_contains($passwordInput, 'type="button"') && str_contains($passwordInput, 'aria-controls="{{ $name }}"'), 'Toggle is a non-submit button bound to its input.');

// Issue 3: one shared metric card for all six groups.
// The prototype keeps the shared metric component for order and artwork counts,
// but intentionally omits metric groups from addresses, payment and bulk quotes.
foreach ([
    'resources/views/storefront/account/orders/index.blade.php' => 1, // four through a loop
    'resources/views/storefront/account/artwork/index.blade.php' => 3,
] as $view => $count) {
    $body = $read($view);
    $expect(substr_count($body, '<x-storefront.account.metric-card') === $count, $view.' uses the shared metric card.');
    $expect(str_contains($body, 'np-account-metric-grid np-account-metric-grid--'), $view.' uses the shared metric grid.');
    $expect(! preg_match('/np-rq-stat\b|np-artwork-stat\b|x-storefront\.account\.(?:dashboard-stat|stat-card)\b/', $body), $view.' has no legacy metric markup.');
    $expect(! preg_match('/->count\(|::query\(|DB::/', $body), $view.' does not calculate metrics in Blade.');
}
$expect(! file_exists($root.'/resources/views/components/storefront/account/dashboard-stat.blade.php'), 'Legacy dashboard-stat component removed.');
$expect(! file_exists($root.'/resources/views/components/storefront/account/stat-card.blade.php'), 'Legacy stat-card component removed.');
$expect(str_contains($metricCard, '<a href="{{ $href }}"') && str_contains($metricCard, '<div {{ $attributes'), 'Metric card renders anchors only for destinations.');
$expect(str_contains($css, '.storefront-clean-ui .np-account-metric-card {'), 'Metric card CSS is storefront-scoped.');
$expect(str_contains($typography, '.np-account-metric-card__value'), 'Metric card uses the Bulk Quotes typography roles.');

// Issue 4: stable, one-line Artwork Approvals status filter, scoped to that page only.
$expect(str_contains($artworkIndex, 'class="nps-form np-artwork-status-filter"'), 'Artwork status form carries the scoped filter class.');
$expect(str_contains($artworkIndex, 'name="status"') && str_contains($artworkIndex, 'onchange="this.form.submit()"'), 'Status filter still submits the status query.');
foreach (['All Statuses', 'Pending Review', 'Approved', 'Needs Revision', 'Rejected'] as $status) {
    $expect(str_contains($artworkIndex, '>'.$status.'</option>'), 'Status option kept: '.$status);
}
$expect((bool) preg_match('/\.np-artwork-section-heading \.np-artwork-status-filter \{[^}]*flex: 0 0 190px;[^}]*width: 190px;/s', $css), 'Filter has a fixed width.');
$expect((bool) preg_match('/\.np-artwork-status-filter \.bulk-quote-select-trigger \{[^}]*height:\s*var\(--np-button-height-sm\);[^}]*white-space:\s*nowrap;/s', $css), 'Trigger has a fixed height and does not wrap.');
$expect((bool) preg_match('/--np-button-height-sm:\s*calc\(var\(--np-button-unit\) \* 2\.5\)/', $read('resources/css/storefront-theme.css')), 'The shared small control remains 40px at the default scale.');
$expect((bool) preg_match('/\.np-artwork-status-filter \.bulk-quote-select-option \{[^}]*white-space: nowrap;/s', $css), 'Menu options stay on one line.');
$expect(! str_contains($selectCss, 'np-artwork-status-filter'), 'Shared select UI CSS is not changed for this page-specific fix.');

if ($failures) {
    fwrite(STDERR, "Account issue source checks failed:\n- ".implode("\n- ", $failures)."\n");
    exit(1);
}
echo "Account issue source checks passed.\n";
