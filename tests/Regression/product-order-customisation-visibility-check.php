<?php

$root = dirname(__DIR__, 2);
require $root.'/app/Support/ArtworkFieldSettings.php';
require $root.'/app/Support/ProductStorefrontUi.php';
use App\Support\ProductStorefrontUi;
$normalize = new ReflectionMethod(ProductStorefrontUi::class, 'normalize');
$old = $normalize->invoke(null, ['artwork_upload_tab_title' => 'Upload New Artwork', 'artwork_existing_tab_description' => 'Choose from your previously uploaded designs.']);
$custom = $normalize->invoke(null, ['artwork_upload_tab_title' => 'Send files', 'artwork_existing_tab_description' => 'Our curated designs']);
$read = fn ($path) => file_get_contents($root.'/'.$path);
$builder = $read('resources/views/components/storefront/product/builder.blade.php');
$cart = $read('app/Services/Cart/CartService.php');
$checkout = $read('app/Services/Checkout/CheckoutService.php');
$snapshot = $read('app/Services/Order/OrderProductSnapshotFactory.php');
$experience = $read('app/Services/Order/OrderExperienceService.php');
$admin = $read('resources/views/components/admin/orders/item-details.blade.php');
$account = $read('resources/views/components/storefront/account/orders/item-row.blade.php');
$legacy = $read('resources/views/storefront/orders/details.blade.php');
$files = $read('app/Http/Controllers/Storefront/Account/OrderCenterController.php');
$checks = [
    'Old global defaults upgraded' => $old['artwork_upload_tab_title'] === 'Upload Your Design' && $old['artwork_existing_tab_description'] === 'Choose one of our available designs and make it yours.',
    'Custom global labels preserved' => $custom['artwork_upload_tab_title'] === 'Send files' && $custom['artwork_existing_tab_description'] === 'Our curated designs',
    'Builder uses central labels and no size summary strip' => str_contains($builder, "\$ui['artwork_upload_tab_title']") && str_contains($builder, "\$ui['artwork_existing_tab_description']") && !str_contains($builder, 'np-proto-size-summary-layout'),
    'Cart preserves shared and individual data' => str_contains($cart, "\$configuration['shared_artwork']") && str_contains($cart, "'personalization_files' => \$personalizationFiles") && str_contains($cart, "'roster_fields' => \$rosterFields"),
    'Checkout persists full configuration and historical snapshot' => str_contains($checkout, "'customization' => \$customization") && str_contains($checkout, "'resolved_customization' =>"),
    'Snapshot retains both file groups' => str_contains($snapshot, "\$customization['personalization_files']") && str_contains($snapshot, 'configuration.shared_artwork') && str_contains($snapshot, "\$customization['artwork_files']"),
    'Admin retains artwork, roster and legacy shared attachments' => str_contains($admin, 'x-shared.artwork-field-values') && str_contains($admin, 'admin.orders.personalization.show') && str_contains($admin, "get('-1:") && str_contains($admin, 'gallery_design_id'),
    'Account and verified customer pages reuse details' => str_contains($account, 'x-shared.order-personalisation') && str_contains($account, 'x-shared.order-artwork-details') && str_contains($legacy, 'x-shared.order-personalisation') && str_contains($legacy, 'x-shared.order-artwork-details'),
    'Verified snapshot keeps roster and shared artwork metadata' => str_contains($experience, 'configuration.roster') && str_contains($experience, 'configuration.shared_artwork') && str_contains($experience, "'personalization_files' =>") && str_contains($experience, "'gallery_design_id' =>"),
    'Downloads require owner authorization, matching order item and private prefix' => str_contains($files, "\$this->authorize('view', \$order)") && str_contains($files, '$orderItem->order_id === (int) $order->id') && str_contains($files, "'customer-artwork/'") && str_contains($files, "'customer-personalization/'"),
];
foreach ($checks as $label => $ok) { if (!$ok) { fwrite(STDERR, "Failed: $label\n"); exit(1); } }
echo "Central labels, summary removal, order persistence/display and private download source contracts passed.\n";
