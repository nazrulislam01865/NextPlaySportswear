<?php

namespace App\Services\Storefront;

use App\Models\StorefrontPageSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Centralized header utility-bar settings. The existing .env values remain the defaults. */
class HeaderTopbarService
{
    public const PAGE_KEY = 'header-topbar';
    public const CACHE_KEY = 'storefront.header-topbar.settings';
    public const GENERATION_KEY = self::CACHE_KEY.'.generation.v1';
    private const GENERATION_TTL = 86400;
    private const PAYLOAD_TTL = 3600;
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
        return HeaderChromeFields::defaults() + [
            // Historical setting; no active storefront element uses this caption.
            'follow_label' => 'Follow us',
            // A null block means the existing footer settings still define its content.
            'footer_brand_block' => null,
            'footer_columns_block' => null,
            'footer_bottom_block' => null,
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
        ];
    }

    /** @return array<string, mixed> */
    public function settings(): array
    {
        // Cache only what was saved; defaults are merged on every read so keys added in a
        // later release resolve immediately instead of waiting for a stale cache to expire.
        $read = static function (): array {
            $record = StorefrontPageSetting::query()->where('page_key', self::PAGE_KEY)->first(['content']);
            return is_array($record?->content) ? $record->content : [];
        };

        // Never publish an uncommitted settings row into a shared cache.
        if (DB::transactionLevel() > 0) {
            $saved = $read();
        } else {
            $generation = $this->generation();
            // A delayed reader only publishes into its captured generation.
            $saved = $generation === null ? $read()
                : Cache::memo()->remember(self::CACHE_KEY.'.saved.'.$generation, self::PAYLOAD_TTL, $read);
        }
        $defaults = $this->defaults();

        return array_replace($defaults, array_intersect_key($saved, $defaults));
    }

    private function generation(): ?string
    {
        $generation = Cache::memo()->get(self::GENERATION_KEY);
        if (! is_string($generation)) {
            // Cache::add is atomic. A concurrent writer can win this initialisation
            // without being overwritten; an evicted namespace is never reused.
            Cache::add(self::GENERATION_KEY, bin2hex(random_bytes(16)), self::GENERATION_TTL);
            $generation = Cache::get(self::GENERATION_KEY);
        }

        return is_string($generation) && preg_match('/^[a-f0-9]{32}$/D', $generation) === 1
            ? $generation : null;
    }

    /** Existing full-form clients still use this method. Unsent fields remain intact. */
    public function update(array $validated, ?int $adminId): StorefrontPageSetting
    {
        return $this->mergeSettings($validated, $adminId);
    }

    /** Merge only submitted, validated keys on the current row, never a cached snapshot. */
    public function mergeSettings(array $validated, ?int $adminId): StorefrontPageSetting
    {
        $defaults = $this->defaults();
        $patch = array_intersect_key($validated, $defaults);
        foreach ($patch as $key => $value) {
            if (str_ends_with($key, '_enabled')) {
                $value = (bool) $value;
            } elseif ($key === 'footer_legal_links') {
                $value = $this->normalizeLegalLinks($value);
            } elseif ($key === 'announcement_marquee_speed') {
                $value = $this->marqueeSpeed($patch);
            } elseif ($key === 'links_gap_px') {
                $value = filled($value) ? (int) $value : null;
            } elseif (is_string($defaults[$key])) {
                $value = trim((string) $value);
                // Legacy editors use empty text to restore the original copy.
                if ($value === '' && ! str_ends_with($key, '_url') && $key !== 'whatsapp_number') {
                    $value = $defaults[$key];
                }
            }
            $patch[$key] = $value;
        }

        return DB::transaction(static function () use ($patch, $adminId): StorefrontPageSetting {
            $query = StorefrontPageSetting::query()->where('page_key', self::PAGE_KEY);
            $record = (clone $query)->lockForUpdate()->first();
            if (! $record) {
                // Concurrent first saves share the unique page_key, without replacing existing data.
                $now = now();
                DB::table('storefront_page_settings')->upsert([[
                    'page_key' => self::PAGE_KEY, 'title' => 'Header & Top Bar', 'content' => '{}',
                    'created_at' => $now, 'updated_at' => $now,
                ]], ['page_key'], ['page_key']);
                $record = $query->lockForUpdate()->firstOrFail();
            }
            $record->content = array_replace(is_array($record->content) ? $record->content : [], $patch);
            if ($record->isDirty('content')) {
                $record->updated_by = $adminId;
                $record->save();
            }
            DB::afterCommit(static function (): void {
                // Unlike incrementing an uninitialised pointer, an independent
                // unique token is safe under eviction and out-of-order callbacks.
                if (! Cache::memo()->put(self::GENERATION_KEY, bin2hex(random_bytes(16)), self::GENERATION_TTL)) {
                    throw new \RuntimeException('Could not publish the header settings cache generation.');
                }
                Cache::forget(self::CACHE_KEY);
                Cache::forget(self::CACHE_KEY.'.saved');
            });
            return $record;
        }, 3);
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
