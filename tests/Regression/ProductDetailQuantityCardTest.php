<?php

$root = dirname(__DIR__, 2);
$builder = file_get_contents($root.'/resources/views/components/storefront/product/builder.blade.php');
$card = file_get_contents($root.'/resources/views/components/storefront/product/customizer/quantity-card.blade.php');
$css = file_get_contents($root.'/resources/css/storefront.css');
$start = strpos($builder, '{{-- STEP 2: SIZES & QUANTITIES --}}');
$end = strpos($builder, '{{-- PLAYER NAMES & NUMBERS', $start);
$section = substr($builder, $start, $end - $start);
$manifest = json_decode(file_get_contents($root.'/public/build/manifest.json'), true);
$built = file_get_contents($root.'/public/build/'.$manifest['resources/css/storefront.css']['file']);
$checks = [
    'Title uses prototype wording' => str_contains($builder, "'Width & Quantity' : 'Size & Quantity'"),
    'Existing header and size guide retained' => str_contains($section, 'customizer.step-header') && str_contains($section, 'openSizeChart(@js($firstChartGroup[\'id\']))'),
    'Groups and labels come from existing product configuration' => str_contains($section, '@foreach($sizeGroups as $group)') && str_contains($section, '@foreach($group[\'sizes\'] as $size)') && str_contains($section, ':label="$size[\'label\']"'),
    'Independent group-size identity' => str_contains($section, ':quantity-key="$group[\'id\'].\':\'.$size[\'code\']"'),
    'One reusable quantity card for grouped and ungrouped products' => substr_count($section, '<x-storefront.product.customizer.quantity-card') === 2,
    'No repeated sample image or quantity table' => !str_contains($section, 'Sample Image') && !str_contains($section, 'np-proto-size-table'),
    'Existing surcharge and sample option retained' => str_contains($section, 'size-charge-label') && str_contains($section, 'sample-option'),
    'Existing state and quantity methods reused' => str_contains($card, 'changeQuantity(@js($quantityKey)') && str_contains($card, 'setOrderQuantity($event.target.value)') && str_contains($card, 'quantities[@js($quantityKey)]'),
    'Selected state and total derive from actual quantities' => str_contains($card, "? 'is-selected' : ''") && str_contains($section, "totalQuantity() + ' item(s) selected'"),
    'Numeric input uses existing limit and accessible name' => str_contains($card, 'type="number"') && str_contains($card, 'min="0"') && str_contains($card, 'step="1"') && str_contains($card, ':max="maximumQuantity()"') && str_contains($card, 'aria-label='),
    'Centralized theme and responsive layout' => str_contains($css, '.np-quantity-card.is-selected') && str_contains($css, 'var(--np-color-secondary)') && str_contains($css, 'var(--np-font-body)') && str_contains($css, 'flex-wrap: wrap;'),
    'Shipped CSS contains quantity card styles' => str_contains($built, '.np-quantity-card.is-selected') && str_contains($built, '.np-quantity-selection__cards'),
    'Native increment and decrement controls are retained in source and shipped CSS' => (bool) preg_match('/\.np-quantity-card__input\s*\{[^}]*appearance:\s*auto[;}]/s', $css) && (bool) preg_match('/\.np-quantity-card__input\s*\{[^}]*appearance:\s*auto[;}]/s', $built) && (bool) preg_match('/\.np-quantity-card__input::-webkit-outer-spin-button\s*\{[^}]*-webkit-appearance:\s*auto;[^}]*opacity:\s*1[;}]/s', $css) && (bool) preg_match('/\.np-quantity-card__input::-webkit-outer-spin-button\s*\{[^}]*-webkit-appearance:\s*auto;[^}]*opacity:\s*1[;}]/s', $built),
    'Cart still submits existing authoritative fields' => str_contains($builder, 'name="configuration_json" :value="configurationJson"') && str_contains($builder, 'name="quantity" :value="totalQuantity()"'),
];
$failed = array_keys(array_filter($checks, fn ($pass) => !$pass));
if ($failed) { fwrite(STDERR, implode("\n", $failed)."\n"); exit(1); }
echo "Quantity card layout, shared state, dynamic groups, theme, size chart and cart contract passed.\n";
