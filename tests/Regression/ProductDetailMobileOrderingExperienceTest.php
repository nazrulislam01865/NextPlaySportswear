<?php

$root = dirname(__DIR__, 2);
$builder = file_get_contents($root.'/resources/views/components/storefront/product/builder.blade.php');
$stepHeader = file_get_contents($root.'/resources/views/components/storefront/product/customizer/step-header.blade.php');
$orderSummary = file_get_contents($root.'/resources/views/components/storefront/product/customizer/review-price-summary.blade.php');
$css = file_get_contents($root.'/resources/css/storefront.css');

$actions = file_get_contents($root.'/resources/views/components/storefront/product/customizer/order-actions.blade.php');
$priceCss = file_get_contents($root.'/resources/css/product-review-prototype.css');
$failures = [];
$expect = static function (bool $condition, string $message) use (&$failures): void {
    if (! $condition) $failures[] = $message;
};

$expect(str_contains($builder, 'length: Number(config.customizer_step_count || 6)') && str_contains($builder, '(_, index) => [index + 1, true]'), 'All six customizer steps start expanded.');
$expect(substr_count($builder, 'x-show="isCustomizerStepOpen(') >= 6, 'Each step panel uses independent open-state visibility.');
$expect(str_contains($stepHeader, '@click="toggleCustomizerStep({{ $number }})"'), 'Step headers independently toggle without forcing another step closed.');
$expect(str_contains($actions, 'href="#np-product-review-price"') && str_contains($orderSummary, 'id="np-product-review-price"'), 'Compact total opens the full live Price Summary.');
$expect(str_contains($actions, 'money(estimatedOrderTotal())') && str_contains($orderSummary, 'money(estimatedOrderTotal())'), 'The mobile dock and card use exactly the same total.');
$expect(substr_count($actions, 'form="np-product-config-form"') === 1 && substr_count($orderSummary, 'customizer.order-actions') === 1, 'Just one actual submit action, bound to the real form.');
$expect(str_contains($actions, 'aria-label="View full Price Summary"'), 'Full price breakdown remains keyboard accessible.');
$expect(str_contains($css, 'NEXTPLAY_PRODUCT_DETAIL_MOBILE_ORDERING_EXPERIENCE'), 'Mobile ordering refinement CSS marker exists.');
$surfaceCss = file_get_contents($root.'/resources/css/storefront-surfaces.css');
$expect(str_contains($css, 'storefront-surfaces.css') && str_contains($surfaceCss, '.np-proto-step-card') && str_contains($surfaceCss, 'border-radius: var(--np-card-radius)'), 'Configurator outer cards use the shared prototype radius.');
$expect(str_contains($priceCss, '.np-review-price__submit-wrap') && str_contains($priceCss, 'position: fixed;') && str_contains($priceCss, 'safe-area-inset-bottom'), 'Mobile price and action dock is fixed respecting safe area.');
$expect(str_contains($priceCss, 'min-height: 44px;') && str_contains($priceCss, 'align-items: center;'), 'Mobile controls keep usable touch targets.');
$expect(str_contains($css, '.np-quantity-selection__cards') && str_contains($css, 'flex-wrap: wrap;'), 'Mobile quantity cards wrap instead of using a horizontal table.');
$expect(str_contains($css, '.np-proto-roster-table thead') && str_contains($css, 'display: none;'), 'Mobile roster table becomes a card layout instead of horizontal scroll.');
$expect(str_contains($css, '.np-product-information .np-product-detail-tabs') && str_contains($css, 'grid-template-columns: repeat(2, minmax(0, 1fr));'), 'Product information tabs wrap on mobile without horizontal scrolling.');
$expect(str_contains($priceCss, '.np-review-price__submit-wrap .btn') && str_contains($actions, 'form="np-product-config-form"'), 'Review Add to Cart remains visible on mobile.');
$expect(str_contains($builder, 'name="configuration_json" :value="configurationJson"'), 'Cart submission still posts the centralized configuration JSON.');
$expect(str_contains($builder, 'name="quantity" :value="totalQuantity()"'), 'Cart submission still posts the calculated total quantity.');

if ($failures !== []) {
    fwrite(STDERR, "Product detail mobile ordering experience regression failed:\n");
    foreach ($failures as $failure) fwrite(STDERR, " - {$failure}\n");
    exit(1);
}

echo "Product detail mobile ordering experience regression passed.\n";
