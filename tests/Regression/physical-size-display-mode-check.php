<?php

// The standalone runner does not require Laravel or Composer. Production PHP
// uses mbstring (or Composer's polyfill); use iconv for the isolated test host.
if (! function_exists('mb_strlen')) {
    function mb_strlen(string $value): int { return iconv_strlen($value, 'UTF-8'); }
}
require __DIR__.'/../../app/Enums/WorldCupCustomizationType.php';
require __DIR__.'/../../app/Support/ProductSizing.php';
use App\Support\ProductSizing;

function verify(bool $ok, string $message): void {
    if (! $ok) throw new RuntimeException($message);
}
$group = [
    'name' => 'Beanie Size Option', 'type' => 'buttons', 'jersey_customization_type' => 'beanie_size_option', 'display_mode' => 'quantity',
    'values' => [
        ['label'=>'22*21.5CM, Turn-up 6.5CM','code'=>'beanie-small','price_adjustment'=>'2.50','charge_type'=>'per_unit'],
        ['label'=>'27*28CM','code'=>'beanie-large','price_adjustment'=>'10','charge_type'=>'included'],
        ['label'=>'Inactive','code'=>'inactive','is_active'=>false],
    ],
];
verify(ProductSizing::featureSizeError($group) === null, 'valid sizes');
$projection = ProductSizing::featureSizeGroup($group);
verify($projection['code'] === 'feature-size-beanie-size-option', 'stable linked identity');
verify($projection['size_entries'] === [['label'=>'22*21.5CM, Turn-up 6.5CM','code'=>'beanie-small'],['label'=>'27*28CM','code'=>'beanie-large']], 'exact labels and inactive exclusion');
verify($projection['size_price_adjustments'] === ['beanie-small'=>2.5,'beanie-large'=>0], 'per-piece charge and included zero');
verify($projection['chart_enabled'] === false, 'no synthetic measurement chart');
foreach (['fixed_order', 'stock', 'header', 'duplicate', 'bad_code', 'long_label', 'empty', 'imprint', 'checkbox'] as $case) {
    $bad = $group;
    switch ($case) {
        case 'fixed_order': $bad['values'][0]['charge_type'] = 'fixed_order'; break;
        case 'stock': $bad['values'][0]['stock_quantity'] = 0; break;
        case 'header': $bad['values'][0]['label'] = 'Dimensions'; break;
        case 'duplicate': $bad['values'][1]['code'] = $bad['values'][0]['code']; break;
        case 'bad_code': $bad['values'][0]['code'] = 'bad:code'; break;
        case 'long_label': $bad['values'][0]['label'] = str_repeat('a', 81); break;
        case 'empty': $bad['values'] = []; break;
        case 'imprint': $bad['jersey_customization_type'] = 'beanie_imprint_method_option'; break;
        case 'checkbox': $bad['type'] = 'checkbox'; break;
    }
    verify(ProductSizing::featureSizeError($bad) !== null, 'rejected '.$case);
}
$zero = $group;
$zero['values'][0]['charge_type'] = 'fixed_order';
$zero['values'][0]['price_adjustment'] = '0';
verify(ProductSizing::featureSizeError($zero) === null, 'zero order surcharge safe');
verify(ProductSizing::featureSizeGroup($zero)['size_price_adjustments']['beanie-small'] === 0, 'zero order surcharge not copied as per piece');
echo "Physical size modes: stable projection, exact labels, active values, per-piece charges, and unsafe configurations passed.\n";
