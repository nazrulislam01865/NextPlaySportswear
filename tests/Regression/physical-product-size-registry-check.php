<?php
require __DIR__.'/../../app/Enums/WorldCupCustomizationType.php';
require __DIR__.'/../../app/Support/ProductSizing.php';
require __DIR__.'/../../app/Support/SizePriceMaster.php';
use App\Support\ProductSizing;
use App\Support\SizePriceMaster;
function check(bool $ok, string $msg): void { if (!$ok) throw new RuntimeException($msg); }
foreach (ProductSizing::PHYSICAL_TYPES as $type) check(ProductSizing::physicalType($type), $type);
foreach (App\Enums\WorldCupCustomizationType::cases() as $type) check(ProductSizing::physicalType($type->value) === str_ends_with($type->value, '_size_option'), $type->value);
foreach (['bag_print_size','towel_imprint_size_option','baseball_belt_imprint_size_option','premium_scarf_imprint_size_option','polo_size_additional_charges_option','world_cup_unknown_size_option',null] as $type) check(!ProductSizing::physicalType($type), (string) $type);
foreach (ProductSizing::EXCLUDED_PRODUCT_PROFILES as $profile) check(ProductSizing::supports($profile) && !ProductSizing::supportsMasterDataSizeOptions($profile), $profile);
foreach (['Description',' Dimensions ','dimension',''] as $label) check(!ProductSizing::isSizeLabel($label), $label);
check(ProductSizing::isSizeLabel('W18*5CM') && ProductSizing::isSizeLabel('22*21.5CM, Turn-up 6.5CM'), 'valid sizes');
$entries = [['label'=>'W18*5CM, Custom','code'=>'original-code']];
check(SizePriceMaster::legacyChart(['size_entries'=>$entries])['sizes'] === $entries,'Exact size identities');
check(ProductSizing::physicalGroupCode('beanie_size_option') === 'physical-beanie-size-option','Stable group code');
echo "Physical size registry, header rejection, all World Cup types and exact size identities passed.\n";
