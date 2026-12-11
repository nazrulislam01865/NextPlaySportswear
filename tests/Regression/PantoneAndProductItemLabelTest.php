<?php

require_once dirname(__DIR__, 2).'/app/Support/ProductRoster.php';

use App\Support\ProductRoster;

$cases = [
    [['title' => 'Custom Men’s & Youth Soccer Shorts with 150G Interlock', 'product_profile' => 'jersey'], 'Shorts'],
    [['title' => '230GSM Polar Fleece Skull Cap', 'product_profile' => 'jersey'], 'Skull Cap'],
    [['title' => 'Custom Beanie', 'product_profile' => 'jersey'], 'Beanie'],
    [['title' => 'Personalized Sports Duffel Bag', 'product_profile' => 'jersey'], 'Bag'],
    [['title' => 'Custom Embroidered Cap', 'product_profile' => 'headwear'], 'Cap'],
    [['title' => 'Custom Headwear', 'product_profile' => 'jersey'], 'Headwear'],
    [['title' => 'Custom Pro Team Jersey', 'product_profile' => 'standard'], 'Jersey'],
    [['title' => 'Custom T-Shirt', 'product_profile' => 'jersey'], 'T-Shirt'],
    [['title' => 'Custom headband', 'product_profile' => 'headwear'], 'Headband'],
    [['title' => 'Custom product', 'product_type' => 'Duffel Bag'], 'Bag'],
    [['title' => 'Custom Jersey and Shorts Set', 'product_profile' => 'jersey'], 'Item'],
    [['title' => 'Custom accessory', 'product_profile' => 'jersey'], 'Item'],
];
foreach ($cases as [$product, $expected]) {
    $actual = ProductRoster::itemLabel($product);
    if ($actual !== $expected) {
        throw new RuntimeException(json_encode($product).": expected $expected, got $actual");
    }
}
$root = dirname(__DIR__, 2);
$builder = file_get_contents($root.'/resources/views/components/storefront/product/builder.blade.php');
$personal = file_get_contents($root.'/resources/views/components/storefront/product/customizer/personalization-field.blade.php');
$artwork = file_get_contents($root.'/resources/views/components/storefront/product/customizer/artwork-field.blade.php');
$css = file_get_contents($root.'/public/assets/item-personalization-20261027.css');
foreach ([[$builder, 'ProductRoster::itemLabel($product)'], [$builder, '?v=17'], [$builder, 'color.code || color.hex_color'], [$personal, "\$option['code']"], [$artwork, "\$color['code']"], [$personal, 'np-pantone-code'], [$artwork, 'np-pantone-code'], [$css, 'overflow-wrap: anywhere'], [$css, '.np-pantone-choice.is-selected::before']] as [$source, $needle]) {
    if (!str_contains($source, $needle)) throw new RuntimeException('Missing contract: '.$needle);
}
if (substr_count($builder, 'class="np-pantone-code"') !== 3) throw new RuntimeException('Missing legacy or artwork-help code label');
echo 'Product-aware headings (12 cases), all five Pantone palette paths and stylesheet contract passed.'.PHP_EOL;
