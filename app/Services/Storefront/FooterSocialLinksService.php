<?php

namespace App\Services\Storefront;

use App\Models\StorefrontPageSetting;
use Illuminate\Support\Facades\Cache;

final class FooterSocialLinksService
{
    public const PAGE_KEY = 'footer-social';
    private const CACHE_KEY = 'storefront.footer.social-links.v1';

    public const NETWORKS = [
        'facebook' => 'Facebook',
        'linkedin' => 'LinkedIn',
        'instagram' => 'Instagram',
    ];

    /** @return array<string, string> */
    public function settings(): array
    {
        $saved = Cache::remember(self::CACHE_KEY, 3600, function (): array {
            $record = StorefrontPageSetting::query()->where('page_key', self::PAGE_KEY)->first();

            return is_array($record?->content) ? $record->content : [];
        });

        // Use the existing configured social profiles until the footer has its
        // own saved setting. An explicitly empty setting never falls back.
        $links = [];
        foreach (self::NETWORKS as $network => $label) {
            $value = array_key_exists($network, $saved)
                ? $saved[$network]
                : config('storefront.social.'.$network, '');
            $links[$network] = self::allowsUrl($network, $value) ? trim($value) : '';
        }

        return $links;
    }

    /** @return array<string, string> */
    public function activeLinks(): array
    {
        return array_filter($this->settings(), static fn (string $url): bool => $url !== '');
    }

    /** @param array<string, mixed> $validated */
    public function update(array $validated, ?int $adminId): void
    {
        $links = $this->settings();
        foreach (self::NETWORKS as $network => $label) {
            $key = 'footer_'.$network.'_url';
            if (array_key_exists($key, $validated)) {
                $value = $validated[$key];
                $links[$network] = self::allowsUrl($network, $value) ? trim($value) : '';
            }
        }

        StorefrontPageSetting::query()->updateOrCreate(
            ['page_key' => self::PAGE_KEY],
            ['title' => 'Footer Social Links', 'content' => $links, 'updated_by' => $adminId],
        );

        Cache::forget(self::CACHE_KEY);
    }

    public static function allowsUrl(string $network, mixed $value): bool
    {
        if (! is_string($value) || ! isset(self::NETWORKS[$network])) {
            return false;
        }

        $url = trim($value);
        if (strlen($url) > 500 || preg_match('/[\x00-\x20\x7F\\\\]/', $url)
            || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $parts = parse_url($url);
        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user']) || isset($parts['pass'])
            || (isset($parts['port']) && $parts['port'] !== 443)) {
            return false;
        }

        $host = strtolower($parts['host'] ?? '');

        return match ($network) {
            'facebook' => in_array($host, ['facebook.com', 'www.facebook.com', 'm.facebook.com', 'web.facebook.com', 'fb.com', 'www.fb.com'], true),
            'linkedin' => $host === 'linkedin.com' || $host === 'www.linkedin.com' || preg_match('/^[a-z]{2}\.linkedin\.com$/', $host) === 1,
            'instagram' => in_array($host, ['instagram.com', 'www.instagram.com', 'm.instagram.com'], true),
            default => false,
        };
    }
}
