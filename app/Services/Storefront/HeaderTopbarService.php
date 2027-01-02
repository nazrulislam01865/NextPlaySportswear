<?php

namespace App\Services\Storefront;

use App\Models\StorefrontPageSetting;
use Illuminate\Support\Facades\Cache;

/** Centralized header utility-bar settings. The existing .env values remain the defaults. */
class HeaderTopbarService
{
    public const PAGE_KEY = 'header-topbar';
    public const CACHE_KEY = 'storefront.header-topbar.settings';
    public const DEFAULT_MARQUEE_SPEED = 45;
    public const MIN_MARQUEE_SPEED = 15;
    public const MAX_MARQUEE_SPEED = 150;
    public const DEFAULT_LEGAL_LINKS = [
        ['label' => 'Privacy', 'url' => '/privacy-policy', 'enabled' => true],
        ['label' => 'Terms', 'url' => '/terms-conditions', 'enabled' => true],
        ['label' => 'Cookies', 'url' => '/cookie-policy', 'enabled' => true],
        ['label' => 'Accessibility', 'url' => '/accessibility', 'enabled' => true],
    ];
    public const LEGAL_LINK_SLOTS = 6;
    /** Built-in account dropdown and mobile drawer links: key => [admin group, default label]. */
    public const ACCOUNT_LINKS = [
        'acct_orders' => ['Account dropdown', 'My Orders'],
        'acct_track' => ['Account dropdown', 'Track Order'],
        'acct_quotes' => ['Account dropdown', 'Saved Quotes'],
        'drawer_wishlist' => ['Mobile menu', 'Wishlist'],
        'drawer_help' => ['Mobile menu', 'Help & Support'],
        'drawer_cart' => ['Mobile menu', 'Cart'],
        'drawer_contact' => ['Mobile menu', 'Contact Us'],
        'drawer_register' => ['Mobile menu', 'Create an account'],
    ];

    /** @return array<string, mixed> */
    public function defaults(): array
    {
        return [
            'bar_enabled' => true,
            'announcement_enabled' => true,
            'announcement_text' => 'Custom Sportswear & Teamwear',
            'announcement_marquee_enabled' => true,
            // Marquee scroll speed in pixels per second.
            'announcement_marquee_speed' => self::DEFAULT_MARQUEE_SPEED,
            'track_order_enabled' => true,
            'track_order_label' => 'Track Order',
            'whatsapp_enabled' => true,
            'whatsapp_label' => 'WhatsApp Us',
            'whatsapp_number' => (string) config('storefront.whatsapp', ''),
            'whatsapp_url' => (string) config('storefront.whatsapp_url', ''),
            'follow_label' => 'Follow us',
            'instagram_enabled' => true,
            'instagram_url' => (string) config('storefront.social.instagram', ''),
            'facebook_enabled' => true,
            'facebook_url' => (string) config('storefront.social.facebook', ''),
            'tiktok_enabled' => true,
            'tiktok_url' => (string) config('storefront.social.tiktok', ''),
            'youtube_enabled' => true,
            'youtube_url' => (string) config('storefront.social.youtube', ''),
            // Empty appearance values preserve the original CSS/theme completely.
            'background_color' => '',
            'text_color' => '',
            'links_gap_px' => null,
            // Header search boxes.
            'header_search_placeholder' => 'Search products, sports or product codes…',
            'drawer_search_placeholder' => 'Search products or sports…',
            // Footer copy, column headings and built-in links.
            'footer_description' => 'Custom sportswear, apparel, accessories, and promotional products for teams, schools, businesses, and events.',
            'footer_copyright' => 'All rights reserved.',
            'footer_title_shop' => 'Shop',
            'footer_title_sports' => 'Sports',
            'footer_title_support' => 'Support',
            'footer_title_company' => 'Company',
            'footer_track_quote_enabled' => true,
            'footer_track_quote_label' => 'Track Bulk Quote',
            'footer_payment_link_enabled' => true,
            'footer_payment_link_label' => 'Make a payment',
            'footer_artwork_guidelines_enabled' => true,
            'footer_artwork_guidelines_label' => 'Artwork Guidelines',
            'footer_legal_links' => self::DEFAULT_LEGAL_LINKS,
        ] + $this->accountLinkDefaults();
    }

    /** @return array<string, mixed> */
    private function accountLinkDefaults(): array
    {
        $defaults = [];
        foreach (self::ACCOUNT_LINKS as $key => [, $label]) {
            $defaults[$key.'_enabled'] = true;
            $defaults[$key.'_label'] = $label;
        }

        return $defaults;
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        // Cache only what was saved; defaults are merged on every read so keys added in a
        // later release resolve immediately instead of waiting for a stale cache to expire.
        $saved = Cache::remember(self::CACHE_KEY.'.saved', 3600, function (): array {
            $record = StorefrontPageSetting::query()->where('page_key', self::PAGE_KEY)->first();

            return is_array($record?->content) ? $record->content : [];
        });

        // Only known keys are allowed to reach the storefront view.
        return array_replace($this->defaults(), array_intersect_key($saved, $this->defaults()));
    }

    /** @param array<string, mixed> $validated */
    public function update(array $validated, ?int $adminId): StorefrontPageSetting
    {
        $defaults = $this->defaults();
        $settings = array_replace($defaults, array_intersect_key($validated, $defaults));

        // An unchecked checkbox is false, never a previously saved value.
        foreach ($settings as $key => $value) {
            if (str_ends_with($key, '_enabled')) {
                $settings[$key] = (bool) ($validated[$key] ?? false);
            }
        }

        foreach (['whatsapp_url', 'instagram_url', 'facebook_url', 'tiktok_url', 'youtube_url', 'background_color', 'text_color'] as $key) {
            $settings[$key] = trim((string) ($settings[$key] ?? ''));
        }

        foreach (['header_search_placeholder', 'drawer_search_placeholder', 'footer_description', 'footer_copyright',
            'footer_title_shop', 'footer_title_sports', 'footer_title_support', 'footer_title_company',
            'footer_track_quote_label', 'footer_payment_link_label', 'footer_artwork_guidelines_label'] as $key) {
            $settings[$key] = trim((string) ($validated[$key] ?? '')) !== '' ? trim((string) $validated[$key]) : $defaults[$key];
        }

        foreach (array_keys(self::ACCOUNT_LINKS) as $key) {
            $label = trim((string) ($validated[$key.'_label'] ?? ''));
            $settings[$key.'_label'] = $label !== '' ? $label : $defaults[$key.'_label'];
        }

        $settings['footer_legal_links'] = $this->normalizeLegalLinks($validated['footer_legal_links'] ?? []);

        $settings['announcement_marquee_speed'] = $this->marqueeSpeed($settings);
        $settings['links_gap_px'] = filled($settings['links_gap_px']) ? (int) $settings['links_gap_px'] : null;

        $record = StorefrontPageSetting::query()->updateOrCreate(
            ['page_key' => self::PAGE_KEY],
            [
                'title' => 'Header & Top Bar',
                'content' => $settings,
                'updated_by' => $adminId,
            ]
        );

        Cache::forget(self::CACHE_KEY);
        Cache::forget(self::CACHE_KEY.'.saved');

        return $record;
    }

    /**
     * Rows without both a label and a URL are dropped, so an admin clears a link by emptying it.
     *
     * @return list<array{label: string, url: string, enabled: bool}>
     */
    public function normalizeLegalLinks(mixed $rows): array
    {
        $links = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $label = trim((string) ($row['label'] ?? ''));
            $url = trim((string) ($row['url'] ?? ''));
            if ($label !== '' && $url !== '') {
                $links[] = ['label' => $label, 'url' => $url, 'enabled' => (bool) ($row['enabled'] ?? false)];
            }
        }

        return array_slice($links, 0, self::LEGAL_LINK_SLOTS);
    }

    /** Clamp the stored speed so a bad saved value can never freeze or blur the ticker. */
    public function marqueeSpeed(array $settings): int
    {
        $speed = $settings['announcement_marquee_speed'] ?? null;

        return is_numeric($speed)
            ? max(self::MIN_MARQUEE_SPEED, min(self::MAX_MARQUEE_SPEED, (int) $speed))
            : self::DEFAULT_MARQUEE_SPEED;
    }

    /** @return array<string, string> */
    public function activeSocialLinks(array $settings): array
    {
        $links = [];
        foreach (['instagram', 'facebook', 'tiktok', 'youtube'] as $network) {
            $url = trim((string) ($settings[$network.'_url'] ?? ''));
            if (! empty($settings[$network.'_enabled']) && $url !== '' && $url !== '#') {
                $links[$network] = $url;
            }
        }
        return $links;
    }

    public function whatsappUrl(array $settings): string
    {
        $explicit = trim((string) ($settings['whatsapp_url'] ?? ''));
        if ($explicit !== '' && $explicit !== '#') {
            return $explicit;
        }

        $digits = preg_replace('/\D+/', '', (string) ($settings['whatsapp_number'] ?? ''));
        return $digits !== '' ? 'https://wa.me/'.$digits : '#';
    }
}
