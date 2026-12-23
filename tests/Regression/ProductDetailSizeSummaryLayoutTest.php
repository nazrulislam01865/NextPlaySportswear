<?php

$root = dirname(__DIR__, 2);
$blade = (string) file_get_contents($root.'/resources/views/components/storefront/product/builder.blade.php');
$css = (string) file_get_contents($root.'/resources/css/storefront.css');
$icon = (string) file_get_contents($root.'/resources/views/components/storefront/product/ui-icon.blade.php');

$start = strpos($blade, '{{-- STEP 2: SIZES & QUANTITIES --}}');
$end = strpos($blade, '{{-- PLAYER NAMES & NUMBERS', $start);
$section = substr($blade, $start, $end - $start);
$checks = [
    'The redundant summary strip is absent from Size & Quantity.' => !str_contains($section, 'np-proto-size-summary-layout') && !str_contains($section, 'np-proto-size-summary-row'),
    'The centralized size guide remains.' => str_contains($section, 'openSizeChart(') && str_contains($section, 'size_guide_label'),
    'Quantity cards and totals remain.' => str_contains($section, 'customizer.quantity-card') && str_contains($section, 'totalQuantity()'),
    'Other product summary components remain.' => str_contains($blade, 'customizer.review-price-summary') && str_contains($blade, '$sizeRangeLabel'),
];

$errors = array_keys(array_filter($checks, static fn (bool $passed): bool => ! $passed));
if ($errors !== []) {
    fwrite(STDERR, "Product detail size-summary layout regression failed:\n - ".implode("\n - ", $errors)."\n");
    exit(1);
}

echo "Product detail size-summary layout regression passed.\n";
