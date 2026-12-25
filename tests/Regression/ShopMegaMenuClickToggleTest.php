<?php

// NPS-NAV-01 uses native disclosure, hover intent and ordinary destination links.
$root = dirname(__DIR__, 2);
$item = file_get_contents($root.'/resources/views/components/storefront/menu/desktop-item.blade.php');
$js = file_get_contents($root.'/resources/js/nav-desktop.js');
$checks = [
    'keyboard-operable disclosure when JavaScript is absent' => str_contains($item, '<details') && str_contains($item, '<summary'),
    'click toggles the same disclosure' => str_contains($js, "trigger.addEventListener('click'") && str_contains($js, 'if (menu.open) dismiss(); else show(menu);'),
    'hover intent delay uses mouse pointers only' => str_contains($js, "event.pointerType !== 'mouse'") && str_contains($js, 'openTimer = setTimeout(') && str_contains($js, '}, 350);'),
    'ArrowDown enters and Escape returns to the trigger' => str_contains($js, "'ArrowDown'") && str_contains($js, "'Escape'") && str_contains($js, "active.querySelector('summary')?.focus"),
    'only one header surface can be open' => str_contains($js, 'closeOthers(menu)') && str_contains($js, "'np:header-surface'"),
    'disclosure is associated with its labelled panel' => str_contains($item, 'aria-controls="{{ $panelId }}"') && str_contains($item, 'id="{{ $panelId }}"'),
];
foreach ($checks as $name => $pass) {
    fwrite($pass ? STDOUT : STDERR, ($pass ? 'PASS: ' : 'FAIL: ').$name."\n");
}
exit(in_array(false, $checks, true) ? 1 : 0);
