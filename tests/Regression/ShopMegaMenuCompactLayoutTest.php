<?php

// Contract markers for the NPS-NAV-01 grid, replacing the retired four-column masonry.
$root = dirname(__DIR__, 2);
$css = file_get_contents($root.'/resources/css/nav-desktop.css');
$item = file_get_contents($root.'/resources/views/components/storefront/menu/desktop-item.blade.php');
$grid = file_get_contents($root.'/resources/views/components/storefront/menu/desktop-group-grid.blade.php');
$photo = file_get_contents($root.'/resources/views/components/storefront/menu/category-media.blade.php');

$checks = [
    'grid uses the number of real category groups' => str_contains($item, 'menu.desktop-group-grid') && str_contains($grid, 'min(4, max(1, $children->count()))')
        && str_contains($css, 'repeat(var(--nph-columns, 3), minmax(0, var(--nph-group-width)))'),
    'all real groups and nested links are rendered, without a truncation limit' => str_contains($grid, '@foreach($children as $group)') && str_contains($grid, 'menu.desktop-links'),
    'shared category component displays the configured photo or fallback' => str_contains($grid, '<x-storefront.menu.category-media') && str_contains($photo, '$item->image_url'),
    'category images fit without cropping' => str_contains($css, 'object-fit: contain;'),
    'desktop panel stays inside available viewport and scrolls without moving body' => str_contains($css, '100dvh - var(--nph-menu-top') && str_contains($css, 'overscroll-behavior: contain;'),
];
foreach ($checks as $name => $pass) {
    fwrite($pass ? STDOUT : STDERR, ($pass ? 'PASS: ' : 'FAIL: ').$name."\n");
}
exit(in_array(false, $checks, true) ? 1 : 0);
