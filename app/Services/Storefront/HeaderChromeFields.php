<?php

namespace App\Services\Storefront;

use App\Rules\SafePublicUrl;

/** Editable presentation only. Prices, market availability, identity, links to protected routes
 * and checkout decisions always remain with their existing domain services. */
final class HeaderChromeFields
{
    public static function sections(): array
    {
        $group = static fn (string $title, string $hint, array $fields): array => compact('title', 'hint', 'fields');
        $field = static fn (string $label, string $type, mixed $default, array $rules): array => compact('label', 'type', 'default', 'rules');
        $switch = static fn (string $name): array => $field($name, 'toggle', true, ['required', 'boolean']);
        $copy = static fn (string $name, string $default, int $max = 80): array => $field($name, 'text', $default, ['required', 'string', 'max:'.$max]);
        $url = static fn (string $name, string $default = ''): array => $field($name, 'url', $default, ['nullable', 'string', 'max:500', new SafePublicUrl]);
        $mobile = [];
        $accountLinks = [];
        foreach (HeaderTopbarService::ACCOUNT_LINKS as $key => [$area, $label]) {
            $pair = [$key.'_enabled' => $switch('Show '.$label), $key.'_label' => $copy($label.' link text', $label, 40)];
            if ($area === 'Mobile menu') {
                $mobile += $pair;
            } else {
                $accountLinks += $pair;
            }
        }
        $social = [
            'whatsapp_enabled' => $switch('Show WhatsApp'),
            'whatsapp_label' => $copy('WhatsApp link text', 'WhatsApp Us', 50),
            'whatsapp_number' => $field('WhatsApp phone number', 'tel', (string) config('storefront.whatsapp'), ['nullable', 'string', 'max:60', 'regex:/^[0-9+().\\s-]*$/']),
            'whatsapp_url' => $url('WhatsApp link (overrides phone number)', (string) config('storefront.whatsapp_url')),
        ];
        foreach (['instagram', 'facebook', 'tiktok', 'youtube'] as $network) {
            $social[$network.'_enabled'] = $switch('Show '.ucfirst($network));
            $social[$network.'_url'] = $url(ucfirst($network).' URL', (string) config('storefront.social.'.$network));
        }

        return [
            'topbar' => $group('Top header and announcement', 'The utility bar sits above the main header. Blank style overrides use the existing theme.', [
                'bar_enabled' => $switch('Show top header bar'),
                'announcement_enabled' => $switch('Show announcement'),
                'announcement_text' => $copy('Announcement text', 'Custom Sportswear & Teamwear', 180),
                'announcement_marquee_enabled' => $switch('Animate announcement'),
                'announcement_marquee_speed' => $field('Marquee speed (pixels per second)', 'integer', HeaderTopbarService::DEFAULT_MARQUEE_SPEED, ['required', 'integer', 'between:'.HeaderTopbarService::MIN_MARQUEE_SPEED.','.HeaderTopbarService::MAX_MARQUEE_SPEED]),
                'background_color' => $field('Background color (optional hex)', 'color', '', ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/']),
                'text_color' => $field('Text color (optional hex)', 'color', '', ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/']),
                'links_gap_px' => $field('Quick-link spacing (optional pixels)', 'integer', null, ['nullable', 'integer', 'between:4,40']),
            ]),
            'utility' => $group('Utility links and region selector', 'Shipping uses the shipping action from the primary menu. Market names, flags, currency and availability stay in the market settings.', [
                'track_order_enabled' => $switch('Show Track Order'),
                'track_order_label' => $copy('Track Order link text', 'Track Order', 50),
                'utility_shipping_enabled' => $switch('Show configured shipping link'),
                'utility_shipping_label' => $field('Shipping link text override (blank uses menu)', 'text', '', ['nullable', 'string', 'max:50']),
                'utility_help_enabled' => $switch('Show Help & Support'),
                'utility_help_label' => $copy('Help link text', 'Help & Support'),
                'region_enabled' => $switch('Show shopping region selector'),
                'region_title' => $copy('Region selector heading', 'Shopping region'),
                'region_current_label' => $copy('Current market caption', 'Current region'),
                'region_unavailable_label' => $copy('Unavailable market caption', 'Unavailable'),
                'region_note' => $copy('Region selector note', 'Your cart is saved separately for each region.', 180),
            ]),
            'main' => $group('Main header and search', 'The header and drawer use the storefront brand logo. Market and product search rules are unchanged.', [
                'header_logo_enabled' => $switch('Show brand logo'),
                'header_search_enabled' => $switch('Show header search'),
                'header_mobile_search_placeholder' => $copy('Narrow header search placeholder', 'Search products or sports…'),
                'header_search_placeholder' => $copy('Wide header search placeholder', 'Search products, sports or product codes…'),
                'header_search_label' => $copy('Search button text', 'Search'),
            ]),
            'navigation' => $group('Navigation and mega menus', 'Edit ordinary menu items, URLs and order in Menus. Sports and category links follow their existing admin selections.', [
                'nav_enabled' => $switch('Show primary menu links'),
                'nav_sports_enabled' => $switch('Show the generated sports group'),
                'nav_sports_label' => $copy('Sports group label', 'Shop by Sport'),
                'nav_sale_enabled' => $switch('Show Sale link in header menu'),
                'nav_sale_label' => $field('Sale link text override (blank uses menu)', 'text', '', ['nullable', 'string', 'max:50']),
                'nav_index_label' => $field('All Categories link text override (blank uses menu)', 'text', '', ['nullable', 'string', 'max:50']),
                'nav_viewall_label' => $copy('Link prefix before category name', 'View All'),
                'nav_all_label' => $field('Sport panel catalogue link override (blank uses menu)', 'text', '', ['nullable', 'string', 'max:50']),
                'nav_browse_label' => $copy('Bottom catalogue link text', 'Browse All Products'),
                'nav_back_label' => $copy('Mobile menu back button', 'Back'),
            ]),
            'account' => $group('Account menu', 'The shopper’s sign-in state determines the available account actions.', [
                'account_action_enabled' => $switch('Show header account button'),
                'account_title' => $copy('Account button and menu title', 'My Account'),
                'account_signin_label' => $copy('Sign-in text', 'Sign in'),
                'account_register_label' => $copy('Register text', 'Register'),
                'account_signout_label' => $copy('Sign-out text', 'Sign out'),
            ] + $accountLinks),
            'wishlist' => $group('Wishlist preview', 'These settings affect the header preview, not saved wishlists or product buttons.', [
                'wishlist_action_enabled' => $switch('Show header wishlist button'),
                'wishlist_title' => $copy('Wishlist title', 'Wishlist'),
                'wishlist_empty_text' => $copy('Empty wishlist message', 'Your wishlist is empty.', 160),
                'wishlist_saved_label' => $copy('Saved item caption', 'Saved for later'),
                'wishlist_view_label' => $copy('View wishlist link', 'View Wishlist'),
                'wishlist_keep_label' => $copy('Continue shopping link', 'Keep Shopping'),
                'wishlist_explore_label' => $copy('Empty wishlist link', 'Explore Products'),
            ]),
            'cart' => $group('Shopping cart preview', 'Totals and checkout availability come from the cart and the selected market.', [
                'cart_action_enabled' => $switch('Show header cart button'),
                'cart_title' => $copy('Cart title', 'Shopping Cart'),
                'cart_accessible_label' => $copy('Cart button accessible name', 'Shopping cart'),
                'cart_empty_text' => $copy('Empty cart message', 'Your cart is empty.', 160),
                'cart_start_label' => $copy('Empty cart link', 'Start Shopping'),
                'cart_view_label' => $copy('View cart link', 'View Cart'),
                'cart_checkout_label' => $copy('Checkout link', 'Checkout'),
                'cart_subtotal_label' => $copy('Subtotal label', 'Cart subtotal'),
                'cart_checkout_total_label' => $copy('Checkout total label', 'Checkout total'),
                'cart_qty_label' => $copy('Quantity caption', 'Qty'),
                'cart_each_label' => $copy('Per-item price caption', 'each'),
                'cart_shipping_label' => $copy('Shipping caption', 'Configured shipping:'),
                'cart_sale_label' => $copy('Sale caption', 'Sale applied to product price'),
            ]),
            'drawer' => $group('Mobile drawer', 'Utility links are not repeated if their destination is already in the primary menu.', [
                'drawer_search_enabled' => $switch('Show mobile drawer search'),
                'drawer_search_placeholder' => $copy('Drawer search placeholder', 'Search products or sports…'),
                'drawer_account_enabled' => $switch('Show account link'),
            ] + $mobile),
            'drawer_social' => $group('Mobile drawer contact and socials', 'These links belong in the mobile drawer, not the desktop top header. A blank network URL hides its link.', $social),
        ];
    }

    public static function defaults(): array
    {
        $defaults = [];
        foreach (self::sections() as $group) {
            $defaults += array_map(static fn (array $field) => $field['default'], $group['fields']);
        }
        return $defaults;
    }

    public static function rules(?string $section = null): array
    {
        $rules = [];
        foreach (self::sections() as $id => $group) {
            if ($section === null || $id === $section) {
                $rules += array_map(static fn (array $field): array => $field['rules'], $group['fields']);
            }
        }
        return $rules;
    }
}
