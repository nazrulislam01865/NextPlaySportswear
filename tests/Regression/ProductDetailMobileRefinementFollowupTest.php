<?php

$root = dirname(__DIR__, 2);
$builder = file_get_contents($root.'/resources/views/components/storefront/product/builder.blade.php');
$orderSummary = file_get_contents($root.'/resources/views/components/storefront/product/customizer/review-price-summary.blade.php');
$css = file_get_contents($root.'/resources/css/storefront.css');

$actions = file_get_contents($root.'/resources/views/components/storefront/product/customizer/order-actions.blade.php');
$priceCss = file_get_contents($root.'/resources/css/product-review-prototype.css');
$failures = [];
$expect = static function (bool $condition, string $message) use (&$failures): void {
    if (! $condition) $failures[] = $message;
};

$expect(str_contains($builder, 'this.openCustomizerSteps[current] = false;'), 'Next navigation collapses the step the customer just completed.');
$expect(str_contains($actions, 'href="#np-product-review-price"') && str_contains($orderSummary, 'id="np-product-review-price"'), 'Mobile dock links to its own full breakdown.');
$expect(str_contains($actions, 'form="np-product-config-form"') && substr_count($orderSummary, 'customizer.order-actions') === 1, 'There is one authoritative add/update action on mobile.');
$expect(str_contains($css, 'NEXTPLAY_PRODUCT_DETAIL_MOBILE_USABILITY_REFINEMENT'), 'Mobile follow-up responsive refinement marker exists.');
$expect(str_contains($css, '@media (max-width: 1023px)') && str_contains($css, '.np-proto-roster-table thead { display: none; }'), 'Player roster becomes a responsive card layout on tablet and mobile.');
$expect(str_contains($priceCss, '.np-review-price__submit-wrap .btn') && str_contains($actions, 'form="np-product-config-form"'), 'Review Add to Cart is visible on mobile.');
$expect(preg_match('/\.np-review-price__submit-wrap\s+\.btn\s*\{[^}]*display:\s*none/s', $priceCss) !== 1, 'Expanded mobile summary keeps its Add to Cart action visible.');
$surfaceCss = file_get_contents($root.'/resources/css/storefront-surfaces.css');
$expect(str_contains($css, 'storefront-surfaces.css') && str_contains($surfaceCss, '.np-product-information-card') && str_contains($surfaceCss, 'border-radius: var(--np-card-radius)'), 'Product information cards use the shared prototype radius.');
$expect(str_contains($css, '.np-product-page .product-gallery-frame') && str_contains($css, 'border: 0 !important;') && str_contains($css, 'box-shadow: none !important;'), 'Main product image frame has no decorative border or shadow.');
$expect(str_contains($css, '.np-product-page .np-product-gallery-image') && str_contains($css, 'padding: 0 !important;') && str_contains($css, 'margin: 0 !important;'), 'Main product image renders without padding or margin.');

if ($failures !== []) {
    fwrite(STDERR, "Product detail mobile follow-up regression failed:\n");
    foreach ($failures as $failure) fwrite(STDERR, " - {$failure}\n");
    exit(1);
}

echo "Product detail mobile follow-up regression passed.\n";
