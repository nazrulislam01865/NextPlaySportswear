<?php

$root = dirname(__DIR__, 2);
$builder = (string) file_get_contents($root.'/resources/views/components/storefront/product/builder.blade.php');
$summary = (string) file_get_contents($root.'/resources/views/components/storefront/product/customizer/order-actions.blade.php');
$review = file_get_contents($root.'/resources/views/components/storefront/product/customizer/review-details.blade.php');
$storefrontJs = (string) file_get_contents($root.'/resources/js/storefront.js');

$assert = static function (bool $ok, string $message): void {
    if (! $ok) {
        fwrite(STDERR, "Product Add to Cart regression failed: {$message}\n");
        exit(1);
    }
};

$assert(str_contains($builder, '$reviewStep = $showRosterStep ? 6 : 5;'), 'review step should be 5 when roster is disabled and 6 when enabled');
$assert(str_contains($storefrontJs, 'const issue = this.validationIssue();') && str_contains($builder, '@submit="if(!validate()) $event.preventDefault()"'), 'submission always validates the actual configuration, independent of step visibility');
$assert(str_contains($summary, 'form="np-product-config-form"') && str_contains($storefrontJs, 'return this.validationIssue() === null'), 'completed configurations can submit independently of accordion state');
$assert(! str_contains($builder, 'return this.activeCustomizerStep === 6;'), 'old hardcoded step-six guard must not return');
$assert(str_contains($builder, '@submit="if(!validate()) $event.preventDefault()"'), 'form keeps client-side validation');
$assert(str_contains($builder, 'customizer.review-details') && str_contains($builder, 'customizer.review-price-summary'), 'review and its persistent price panel are rendered from the authoritative builder');
$assert(str_contains($review, '@if($showRosterStep)'), 'roster review is conditional on roster availability');
$assert(str_contains($review, 'openCustomizerStep({{ $artworkStep }})'), 'artwork review navigates to the actual artwork step');
$assert(str_contains($review, 'openCustomizerStep({{ $productionStep }})'), 'production review navigates to the actual production step');
$assert(str_contains($summary, 'validationIssue()?.message'), 'incomplete configurations show a specific reason');
$assert(str_contains($storefrontJs, 'config.production_methods_enabled && !this.currentProductionOptions().length'), 'client validates quantity-based production rules consistently with the server');

echo "Product Add to Cart regression passed.\n";
