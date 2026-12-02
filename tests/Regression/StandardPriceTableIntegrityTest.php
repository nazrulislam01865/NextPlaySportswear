<?php

require_once dirname(__DIR__, 2).'/app/Support/PriceTableUnitPrice.php';
require_once dirname(__DIR__, 2).'/app/Support/DerivedFabricPriceTable.php';
require_once dirname(__DIR__, 2).'/app/Support/PriceTableShipping.php';

use App\Support\DerivedFabricPriceTable;
use App\Support\PriceTableShipping;
use App\Support\PriceTableUnitPrice;

$fixture = json_decode(file_get_contents(dirname(__DIR__).'/Fixtures/standard-price-table-birdseye.json'), true, flags: JSON_THROW_ON_ERROR);
$table = $fixture['table'];
$fabric = $fixture['fabric'];
$assert = static function (bool $condition, string $message): void {
    if (! $condition) {
        throw new RuntimeException($message);
    }
};

$assert(DerivedFabricPriceTable::forValue($table, $fabric) === null, 'Standard table must never be split using numeric duty or shipping cells.');
foreach ($table['rows'] as $row) {
    [$minimum, $maximum] = array_map('intval', explode('-', $row[0]));
    foreach ([$minimum, $maximum] as $quantity) {
        $active = DerivedFabricPriceTable::forValue($table, $fabric) ?? $table;
        $assert($active === $table, 'All standard rows and headers must be preserved.');
        $assert(PriceTableUnitPrice::forQuantity($active, $quantity) === (float) $row[1], 'Incorrect unit price for '.$quantity);
        $assert(PriceTableShipping::perUnitRate($active['headers'], $active['rows'], [], $quantity, 'Normal shipment') === (float) $row[2], 'Incorrect standard shipping for '.$quantity);
        $assert(PriceTableShipping::perUnitRate($active['headers'], $active['rows'], [], $quantity, 'Urgent shipment') === (float) $row[3], 'Incorrect urgent shipping for '.$quantity);
        $assert(PriceTableShipping::remoteSurcharge($active['headers'], $active['rows'], [], $quantity) === (float) $row[5], 'Incorrect remote surcharge for '.$quantity);
    }
}
$assert(PriceTableUnitPrice::startingPrice($table) === 3.16, 'From price must use the last bracket.');

// Updating the existing table must not change its source or lose new columns.
$updated = $table;
$updated['headers'][] = 'Setup Fee';
foreach ($updated['rows'] as &$row) { $row[] = '1'; }
unset($row);
$updated['rows'][0][1] = '4.99';
$assert(DerivedFabricPriceTable::forValue($updated, $fabric) === null, 'Updated standard table must remain complete.');
$assert(PriceTableUnitPrice::forQuantity($updated, 1) === 4.99, 'Updated price must be used.');

$legacy = [
    'headers' => ['Quantity', 'Fabric name', 'Product Price', 'Duty', 'Normal shipment'],
    'highlight_column' => 2,
    'rows' => [
        ['1-4', '160 GSM Birdseye Mesh', '4.17', '1', '7.95'],
        ['1-4', '160 GSM Birdseye Mesh Premium', '9.00', '1', '8.95'],
        ['5-11', '160g birdseye mesh', '3.76', '1', '3.36'],
        ['5-11', '130g birdseye mesh', '3.00', '1', '3.00'],
    ],
];
$derived = DerivedFabricPriceTable::forValue($legacy, $fabric);
$assert($derived !== null && $derived['headers'] === ['Quantity', 'Product Price', 'Duty', 'Normal shipment'], 'Remove only the actual fabric column.');
$assert(count($derived['rows']) === 2 && PriceTableUnitPrice::forQuantity($derived, 5) === 3.76, 'Legacy combined table must still resolve the exact fabric.');
$assert(DerivedFabricPriceTable::forValue($legacy, ['label' => 'Birdseye Mesh']) === null, 'Do not mix partial fabric names.');
$assert(DerivedFabricPriceTable::forValue(['headers' => ['Quantity', 'Fabric surcharge', 'Product price'], 'rows' => [['1-4', '160g birdseye mesh', '4.17']]], $fabric) === null, 'Do not interpret a charge column as fabric identity.');

echo "Standard pricing integrity: all 10 tiers, 6 columns, 20 quantity boundaries, shipping, updates and legacy fabric checks passed.\n";
