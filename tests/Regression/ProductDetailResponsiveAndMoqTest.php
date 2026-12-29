<?php

$root = dirname(__DIR__, 2);
$js = file_get_contents($root.'/resources/js/storefront.js');
$builder = file_get_contents($root.'/resources/views/components/storefront/product/builder.blade.php');
$orderSummary = file_get_contents($root.'/resources/views/components/storefront/product/customizer/order-actions.blade.php');
$cartService = file_get_contents($root.'/app/Services/Cart/CartService.php');
$css = file_get_contents($root.'/resources/css/storefront.css');

$failures = [];
$expect = static function (bool $condition, string $message) use (&$failures): void {
    if (! $condition) $failures[] = $message;
};

$expect(str_contains($js, 'orderQuantity: 0') && ! str_contains($js, 'this.orderQuantity = this.minimumQuantity()'), 'Fresh unsized products remain at zero until the shopper changes quantity.');
$expect(str_contains($js, 'stepQuantity(') && str_contains($js, 'const minimum = this.minimumQuantity()'), 'The shopper can increment from zero using the actual product minimum.');
$expect(str_contains($js, 'Minimum order quantity is'), 'Add-to-cart validation explains the minimum order quantity.');
$expect(str_contains($builder, '$reviewStep = $showRosterStep ? 6 : 5;') && str_contains($builder, '@submit="if(!validate()) $event.preventDefault()"') && str_contains($js, 'return this.validationIssue() === null'), 'Both configurations retain the same validation regardless of open step.');
$expect(str_contains($builder, "\$ui['minimum_order_label']") && str_contains($orderSummary, 'validationIssue()?.message'), 'MOQ is visible in the product and validation reasons are exposed next to the Price Summary action.');
$expect(str_contains($cartService, 'ProductOrderQuantity::issue($quantity, $product)'), 'Server rejects quantities below MOQ instead of silently increasing them.');
$expect(str_contains($css, 'NEXTPLAY_PRODUCT_DETAIL_RESPONSIVE_AND_MOQ'), 'Responsive/MOQ CSS refinement marker exists.');
$expect(preg_match('~</form>\s*(?:\{\{--.*?--\}\}\s*)?<x-storefront\.product\.customizer\.review-price-summary~s', $builder), 'Price Summary follows the customizer in document order.');
$expect(str_contains($css, '.np-proto-step-navigation { grid-template-columns: 1fr;'), 'Small-screen customizer navigation stacks instead of squeezing two buttons.');
$expect(str_contains($css, '.np-product-detail-tabs {'), 'Responsive product-information tab treatment exists.');
$expect(str_contains($css, 'display: flex;'), 'Responsive product-information tabs use a scrollable flex row.');
$expect(str_contains($css, '.np-proto-size-summary-row { grid-template-columns: 1fr;'), 'Size summary stacks on narrow screens.');
$expect(str_contains($css, '.np-proto-artwork-tabs { grid-template-columns: 1fr;'), 'Artwork mode choices stack on narrow screens.');
$expect(str_contains($css, '.np-proto-choice-grid { grid-template-columns: 1fr;'), 'Production/shipping choices stack on narrow screens.');

if ($failures !== []) {
    fwrite(STDERR, "Product detail responsive/MOQ regression failed:\n");
    foreach ($failures as $failure) fwrite(STDERR, " - {$failure}\n");
    exit(1);
}

echo "Product detail responsive/MOQ regression passed.\n";
