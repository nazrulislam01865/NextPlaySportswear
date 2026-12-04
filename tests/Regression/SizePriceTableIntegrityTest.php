<?php

require_once dirname(__DIR__, 2).'/app/Support/SizePriceTable.php';
require_once dirname(__DIR__, 2).'/app/Support/PriceTableUnitPrice.php';
require_once dirname(__DIR__, 2).'/app/Support/PriceTableShipping.php';

use App\Support\SizePriceTable;
use App\Support\PriceTableUnitPrice;
use App\Support\PriceTableShipping;

$assert = static function (bool $condition, string $message): void {
    if (! $condition) { throw new RuntimeException($message); }
};
$table = static fn ($key, $group, $code, $price, $shipping) => [
    'key' => $key, 'group_id' => $group, 'size_code' => $code, 'label' => $key,
    'headers' => ['Quantity', 'Product price', 'Normal shipping'],
    'rows' => [['1-9', (string) $price, (string) $shipping], ['10+', (string) ($price - 1), (string) $shipping]],
    'highlight_column' => 1,
    'price_tiers' => [['min' => 1, 'max' => 9, 'unit' => $price], ['min' => 10, 'max' => null, 'unit' => $price - 1]],
];
$men = $table('group:1', 1, null, 8, 3);
$small = $table('size:1:s', 1, 's', 6, 2);
$women = $table('group:2', 2, null, 9, 4);
$zero = $table('size:1:0', 1, '0', 5, 2);
$product = ['size_price_tables' => [$men, $small, $women, $zero]];
$assert(SizePriceTable::table([], ['size_price_key' => 'group:1']) === null, 'Legacy products remain unchanged.');
$assert(SizePriceTable::table($product, []) === null, 'No selection uses existing price.');
$assert(SizePriceTable::table($product, ['size_price_key' => 'group:999']) === null, 'Unknown selection uses existing price.');
$selected = SizePriceTable::table($product, ['size_price_key' => 'group:2']);
$assert($selected === $women && PriceTableUnitPrice::forQuantity($selected, 10) === 8.0, 'Manual category selection sets quantity price.');
$assert(PriceTableShipping::perUnitRate($selected['headers'], $selected['rows'], $selected['price_tiers'], 10, 'Normal shipping') === 4.0, 'Selected table controls shipping.');
$product['size_groups'] = [
    ['id' => 'men', 'master_group_id' => 1, 'sizes' => [['code' => 's'], ['code' => 'm'], ['code' => 'l'], ['code' => '0']]],
    ['id' => 'women', 'master_group_id' => 2, 'sizes' => [['code' => 'm']]],
    ['id' => 'kids', 'master_group_id' => 3, 'sizes' => [['code' => 's']]],
];
$assert(SizePriceTable::table($product, ['quantities' => ['men:s' => 10], 'size_price_key' => 'group:2']) === $small, 'Individual size overrides category and crafted tab.');
$assert(SizePriceTable::table($product, ['quantities' => ['men:m' => 5, 'men:l' => 5]]) === $men, 'Same-category sizes share a tier based on total quantity.');
$assert(SizePriceTable::table($product, ['quantities' => ['men:0' => 2]]) === $zero, 'Numeric zero size remains an individual size.');
$assert(SizePriceTable::selection($product, ['men:s' => 1, 'men:m' => 2])['mixed'], 'Mixed specific and category prices must split.');
$assert(SizePriceTable::selection($product, ['men:m' => 1, 'women:m' => 2])['mixed'], 'Mixed categories must split.');
$assert(SizePriceTable::table($product, ['quantities' => ['kids:s' => 3], 'size_price_key' => 'group:1']) === null, 'Unmapped size falls back even with a crafted tab.');
$assert(SizePriceTable::selection($product, ['men:m' => 1, 'kids:s' => 2])['mixed'], 'Mixed default and alternate price requires separate lines.');
$assert(SizePriceTable::table($product, ['quantities' => ['women:m' => 2, 'men:s' => 0]]) === $women, 'Zero quantities do not influence selection.');
$assert(SizePriceTable::selection([], [])['missing_size'] === false, 'Legacy products do not acquire new size requirements.');
$assert(SizePriceTable::selection($product, [], 'group:1')['missing_size'], 'Scoped physical sizes cannot bypass quantity selection.');
$assert(SizePriceTable::table($product, ['size_price_key' => 'group:1']) === null, 'A preview tab does not apply to an unselected physical size.');
$assert(SizePriceTable::selection($product, ['men:unknown' => 10], 'group:1')['missing_size'], 'Unknown physical sizes cannot activate a table.');
$unrelated = ['size_price_tables' => [$men], 'size_groups' => [$product['size_groups'][2]]];
$assert(SizePriceTable::table($unrelated, ['quantities' => ['kids:s' => 10], 'size_price_key' => 'group:1']) === null, 'An unrelated category cannot be manually applied to a sized product.');
$assert(!SizePriceTable::selection($unrelated, [])['missing_size'], 'Unrelated tables do not change legacy quantity validation.');
$individualOnly = ['size_price_tables' => [$small], 'size_groups' => [$product['size_groups'][0]]];
$assert(SizePriceTable::table($individualOnly, ['quantities' => ['men:m' => 10], 'size_price_key' => 'size:1:s']) === null, 'An individual size table never applies to a different size.');
$assert(SizePriceTable::table($individualOnly, ['quantities' => ['men:s' => 10]]) === $small, 'The assigned individual size uses its own table.');
echo "Size price table integrity: 21 checks passed.\n";

// First-table assignment uses its existing rows, not a copied second table.
$mainScope = ['key' => 'group:1', 'group_id' => 1, 'size_code' => null, 'label' => 'Men'];
$main = $table('', 0, null, 11, 5);
$scopedTables = SizePriceTable::withMainTable([$women, $small], $mainScope, $main);
$assert($scopedTables[0]['key'] === 'group:1' && $scopedTables[0]['rows'] === $main['rows'], 'Main table keeps its own rows.');
$assert(SizePriceTable::withMainTable([$women], null, $main) === [$women], 'Blank assignment preserves old fallback.');
$scoped = ['main_price_scoped' => true, 'size_price_tables' => $scopedTables, 'size_groups' => $product['size_groups']];
$assert(SizePriceTable::table($scoped, ['quantities' => ['men:m' => 10]]) === $scopedTables[0], 'Main rate applies to assigned group.');
$assert(SizePriceTable::table($scoped, ['quantities' => ['men:s' => 10]]) === $small, 'Specific size takes precedence.');
$assert(SizePriceTable::table($scoped, ['quantities' => ['women:m' => 10]]) === $women, 'Another group uses its own table.');
$assert(SizePriceTable::selection($scoped, ['kids:s' => 10], 'group:1')['unavailable'], 'Unpriced size cannot use the assigned main table.');
$assert(SizePriceTable::selection($scoped, ['kids:s' => 1, 'men:m' => 1])['mixed'], 'Mixed priced and unpriced sizes cannot share a line.');
$assert(SizePriceTable::selection($scoped, [])['missing_size'], 'Physical size selection required.');
unset($scoped['size_groups']);
$assert(SizePriceTable::selection($scoped, [])['unavailable'], 'Unselected category cannot use assigned main table.');
$assert(SizePriceTable::selection($scoped, [], 'group:999')['unavailable'], 'Unknown category rejected.');
$assert(SizePriceTable::table($scoped, ['size_price_key' => 'group:1']) === $scopedTables[0], 'Category-only product uses assigned primary table.');
$assert(SizePriceTable::selection(['main_price_scoped' => true], [])['unavailable'], 'Malformed scoped data fails closed.');
echo "Primary price scope: 12 additional checks passed.\n";

require_once dirname(__DIR__, 2).'/app/Support/SizePriceMaster.php';
$gender = static fn ($id, $slug, $name, $active = true) => (object) ['id' => $id, 'slug' => $slug, 'name' => $name, 'is_active' => $active];
$value = static fn ($id, $slug, $label) => (object) ['id' => $id, 'slug' => $slug, 'label' => $label, 'is_active' => true];
$options = \App\Support\SizePriceMaster::options([$gender(1, 'men', 'Men'), $gender(2, 'women', 'Women'), $gender(3, 'inactive', 'Inactive', false)], [
    (object) ['slug' => 'size', 'is_active' => true, 'values' => [$value(4, 'xl', 'XL'), $value(5, 'women', 'Women'), $value(6, 'toddler', 'Toddler')]],
    (object) ['slug' => 'color', 'is_active' => true, 'values' => [$value(7, 'navy', 'Navy')]],
]);
$assert(array_column($options, 'label') === ['Men', 'Women', 'XL', 'Toddler'], 'Only active generic master options, without duplicate Women or unrelated color.');
$genericTables = array_map(fn ($option) => array_merge($main, $option), $options);
$generic = ['main_price_scoped' => true, 'size_price_tables' => $genericTables, 'size_groups' => [
    ['id' => 'chart-a', 'label' => 'BKB-01 ROUND NECK-MAN', 'audience' => 'male', 'master_group_id' => 31, 'sizes' => [['code' => 'm'], ['code' => 'xl']]],
    ['id' => 'chart-b', 'label' => 'BKB-01 ROUND NECK-WOMAN', 'audience' => 'female', 'master_group_id' => 32, 'sizes' => [['code' => 'm']]],
    ['id' => 'chart-c', 'label' => 'Toddler', 'audience' => 'kids', 'sizes' => [['code' => '2t']]],
    ['id' => 'chart-d', 'label' => 'Youth', 'audience' => 'youth', 'sizes' => [['code' => 'ys']]],
]];
$assert(SizePriceTable::selection($generic, ['chart-a:m' => 12], 'gender:2')['key'] === 'gender:1', 'Actual male audience wins over crafted requested category.');
$assert(SizePriceTable::selection($generic, ['chart-b:m' => 12])['key'] === 'gender:2', 'Female audience maps to Women.');
$assert(SizePriceTable::selection($generic, ['chart-a:xl' => 12])['key'] === 'catalog-size:4', 'Individual size overrides audience.');
$assert(SizePriceTable::selection($generic, ['chart-c:2t' => 12])['key'] === 'catalog-size:6', 'Explicit toddler group matches toddler scope.');
$assert(SizePriceTable::selection($generic, ['chart-d:ys' => 12], 'gender:1')['unavailable'], 'Unmatched youth cannot use scoped price.');
$assert(SizePriceTable::selection($generic, ['chart-a:m' => 1, 'chart-a:xl' => 1])['mixed'], 'Different generic prices cannot share cart line.');
unset($generic['size_groups']);
$assert(SizePriceTable::selection($generic, [], 'catalog-size:6')['key'] === 'catalog-size:6', 'No-size product can select its configured generic category.');
$assert(SizePriceTable::selection($generic, [], 'catalog-size:999')['unavailable'], 'Unknown category cannot activate assigned primary price.');
echo "Generic pricing master: 9 additional checks passed.\n";

$unisex = array_merge($table('gender:9', 0, null, 4.55, 2), ['scope_type' => 'gender', 'match_token' => 'unisex', 'label' => 'Unisex']);
$unisexProduct = ['pricing_gender' => 'unisex', 'size_price_tables' => [$unisex], 'size_groups' => [
    ['id' => 'chart', 'label' => 'Generic chart', 'audience' => 'custom', 'sizes' => [['code' => 'm']]],
    ['id' => 'adult', 'label' => 'Adult measurement chart', 'audience' => 'male', 'sizes' => [['code' => 'm']]],
    ['id' => 'kid', 'label' => 'Kids', 'audience' => 'kids', 'sizes' => [['code' => 's']]],
]];
$assert(SizePriceTable::table($unisexProduct, ['quantities' => ['chart:m' => 2]]) === $unisex, 'Product gender resolves Unisex for a generic chart.');
$assert(SizePriceTable::table($unisexProduct, ['quantities' => ['adult:m' => 2]]) === $unisex, 'Unisex product can use adult measurement chart.');
$assert(SizePriceTable::table($unisexProduct, ['quantities' => ['kid:s' => 2], 'size_price_key' => 'gender:9']) === null, 'Unisex does not override explicit kids group.');
$assert(SizePriceTable::table(array_merge($unisexProduct, ['pricing_gender' => 'men']), ['quantities' => ['chart:m' => 2], 'size_price_key' => 'gender:9']) === null, 'Unrelated product gender cannot activate Unisex price.');
$unisexProduct['size_price_tables'][] = $genericTables[0];
$assert(SizePriceTable::selection($unisexProduct, ['adult:m' => 2])['key'] === 'gender:1', 'Explicit chart audience wins over product gender fallback.');
echo "Unisex product-level fallback: 5 additional checks passed.\n";

// Production screenshot: legacy/custom chart name contains the category and
// the product gender may be unset or unrelated to the chart's own category.
$reportedUnisex = array_merge($unisex, [
    'headers' => ['Quantity', 'Product Price', 'Normal Shipping'],
    'rows' => [['1-4', '4.55', '35.56'], ['5-11', '4.55', '9.18']],
    'price_tiers' => [['min' => 1, 'max' => 4, 'unit' => 4.55], ['min' => 5, 'max' => 11, 'unit' => 4.55]],
]);
$reportedProduct = ['pricing_gender' => '', 'size_price_tables' => [$reportedUnisex], 'size_groups' => [
    ['id' => 'unisex-size-chart', 'label' => 'Unisex Size Chart', 'audience' => null, 'sizes' => [['code' => 'xs', 'label' => 'XS'], ['code' => 's', 'label' => 'S']]],
    ['id' => 'youth-size-chart', 'label' => 'Youth Size Chart', 'audience' => 'custom', 'sizes' => [['code' => '2t', 'label' => '2T']]],
]];
$actual = SizePriceTable::table($reportedProduct, ['quantities' => ['unisex-size-chart:xs' => 5]]);
$assert($actual === $reportedUnisex, 'Unisex Size Chart resolves to Unisex even without master audience or product gender.');
$assert( round(5 * PriceTableUnitPrice::forQuantity($actual, 5), 2) === 22.75, 'Five XS pieces use $4.55 each, not $4.23.');
$assert(PriceTableShipping::perUnitRate($actual['headers'], $actual['rows'], $actual['price_tiers'], 5, 'Normal shipping') === 9.18, 'Shipping is resolved from the same applicable table.');
$assert(SizePriceTable::table(array_merge($reportedProduct, ['pricing_gender' => 'men']), ['quantities' => ['unisex-size-chart:xs' => 5], 'size_price_key' => '']) === $reportedUnisex, 'Product gender cannot prevent an explicit Unisex chart match.');
$assert(SizePriceTable::table(array_merge($reportedProduct, ['pricing_gender' => 'unisex']), ['quantities' => ['youth-size-chart:2t' => 5], 'size_price_key' => 'gender:9']) === null, 'Youth Size Chart remains general even on a Unisex product.');
$assert(SizePriceTable::selection($reportedProduct, ['unisex-size-chart:xs' => 3, 'youth-size-chart:2t' => 2])['mixed'], 'Different applicable tables cannot be priced as one line.');
$reportedProduct['size_price_tables'][] = array_merge($reportedUnisex, ['key' => 'catalog-size:88', 'scope_type' => 'size', 'match_token' => 'xs']);
$assert(SizePriceTable::selection($reportedProduct, ['unisex-size-chart:xs' => 5])['key'] === 'catalog-size:88', 'Exact size override still wins.');
$assert(SizePriceTable::selection($reportedProduct, ['unisex-size-chart:s' => 5])['key'] === 'gender:9', 'Other Unisex sizes keep their category table.');
$assert(SizePriceTable::matchScore($reportedUnisex, ['label' => 'Not Unisex Size Chart', 'id' => 'other'], ['code' => 's']) === 0, 'No arbitrary substring category matching.');
$assert(SizePriceTable::matchScore($reportedUnisex, ['label' => 'Custom chart', 'id' => 'unisex-size-chart'], ['code' => 's']) === 3, 'Recognizes a canonical chart code even if its label is generic.');
echo "Chart-category linking: 10 additional checks passed.\n";
