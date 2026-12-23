<?php
$root=dirname(__DIR__,2);
$read=static fn(string $path): string => (string) file_get_contents($root.'/resources/views/components/storefront/product/'.$path.'.blade.php');
$builder=$read('builder');
$options=$read('customizer/review-options-sizes');
$details=$read('customizer/review-details');
$price=$read('customizer/review-price-summary');
$stepHeader=$read('customizer/step-header');
$actions=$read('customizer/order-actions');
$checks=[
    'one dynamic final review section' => substr_count($builder,'id="review-add-to-cart"')===1 && str_contains($builder,'$reviewStep = $showRosterStep ? 6 : 5'),
    'real shared review partials' => str_contains($builder,'customizer.review-options-sizes') && str_contains($builder,'customizer.review-details'),
    'real option/size bindings' => str_contains($options,'selections') && str_contains($options,'multiSelections') && str_contains($options,'quantities') && str_contains($options,'totalQuantity()'),
    'real personalization/artwork/production state' => str_contains($details,'rosterRows') && str_contains($details,'currentArtworkFiles()') && str_contains($details,'productionDaysOnlyLabel()') && str_contains($details,'shippingDaysOnlyLabel'),
    'one price card after the shared form, outside collapsible panels' => substr_count($builder, '<x-storefront.product.customizer.review-price-summary') === 1
        && preg_match('~</form>\s*(?:\{\{--.*?--\}\}\s*)?<x-storefront\.product\.customizer\.review-price-summary~s', $builder)
        && !str_contains($builder, 'showReviewPriceSummary') && !str_contains($builder, 'customizer.order-summary'),
    'review panel and common accessible disclosure use the same step' => str_contains($builder, ':number="$reviewStep"')
        && str_contains($builder, 'x-show="isCustomizerStepOpen({{ $reviewStep }})"')
        && str_contains($builder, 'id="np-product-step-panel-{{ $reviewStep }}"')
        && str_contains($stepHeader, '@click="toggleCustomizerStep({{ $number }})"') && str_contains($stepHeader, ':aria-expanded='),
    'authoritative pricing components' => str_contains($price,'tierPrice()') && str_contains($price,'reviewProductChargeLines()') && str_contains($price,'tierPrice() * totalQuantity()') && str_contains($price,'shippingEstimatedAmount()') && str_contains($price,'estimatedOrderTotal()'),
    'existing add/cart edit form still validates' => str_contains($builder,'@submit="if(!validate()) $event.preventDefault()"') && str_contains($actions,'form="np-product-config-form"') && str_contains($actions,'Update Cart Item'),
    'shared quote and wishlist actions' => str_contains($price,'customizer.order-actions') && str_contains($actions,"route('quote.request'") && str_contains($actions,'toggleWishlist()'),
    'single live total and mobile jump target' => substr_count($price, 'data-review-amount="total"') === 1
        && str_contains($actions, 'href="#np-product-review-price"') && str_contains($price, 'id="np-product-review-price"'),
];
$failed=false;foreach($checks as $label=>$ok){echo ($ok?'PASS: ':'FAIL: ').$label.PHP_EOL;if(!$ok)$failed=true;}
exit($failed?1:0);
