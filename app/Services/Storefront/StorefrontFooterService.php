<?php

namespace App\Services\Storefront;

use App\Support\CountryCatalog;
use Illuminate\Support\Arr;

/** The shared header/footer settings record remains the only source for layout copy.
 *  Menu rows, brand files, social profiles and gateway marks retain their existing owners.
 */
final class StorefrontFooterService
{
    public const SOURCES = [
        'footer_shop' => 'Footer · Shop', 'footer_sports' => 'Footer · Sports',
        'footer_support' => 'Footer · Support', 'footer_company' => 'Footer · Company',
    ];

    public const SUPPORT_ACTIONS = [
        'track_quote' => 'quote.guest.track', 'payment_link' => 'direct-invoices.lookup',
        'artwork_guidelines' => 'artwork-guidelines',
    ];

    public const BLOCKS = ['brand', 'columns', 'bottom'];

    public function __construct(private readonly HeaderTopbarService $header) {}

    public function settings(): array
    {
        $s = $this->header->settings();
        $support = [];
        foreach (self::SUPPORT_ACTIONS as $key => $route) {
            $support[$key] = ['label' => $s["footer_{$key}_label"], 'enabled' => $s["footer_{$key}_enabled"]];
        }

        // Starter links are editable, and apply only until an actual menu is configured.
        $starter = [
            'footer_shop' => ['Browse Categories' => 'categories.index'],
            'footer_sports' => ['Browse Categories' => 'categories.index'],
            'footer_support' => ['Help Center' => 'faq', 'Contact Us' => 'contact'],
            'footer_company' => ['About Us' => 'about', 'Sustainability' => 'sustainability', 'Privacy Policy' => 'privacy'],
        ];
        $columns = [];
        foreach ($starter as $source => $routes) {
            $links = [];
            foreach ($routes as $label => $route) {
                $links[] = ['label' => $label, 'url' => route($route, [], false)];
            }
            $columns[] = ['source' => $source, 'title' => $s['footer_title_'.substr($source, 7)], 'enabled' => true, 'links' => $links];
        }

        return [
            'brand' => $s['footer_brand_block'] ?? [
                'visible' => true, 'logo' => true, 'social' => true, 'wordmark' => config('storefront.name', 'NextPlay Sportswear'), 'description' => $s['footer_description'],
            ],
            'columns' => $s['footer_columns_block'] ?? ['items' => $columns, 'support' => $support],
            'bottom' => $s['footer_bottom_block'] ?? [
                'copyright_visible' => true, 'owner' => config('storefront.name'), 'copyright' => $s['footer_copyright'],
                'payments' => true, 'legal' => $s['footer_legal_links'], 'stripe_countries' => ['GB', 'US', 'CA', 'AU', 'DE', 'FR'],
                'stripe_more_label' => 'See more', 'stripe_more_url' => 'https://stripe.com/global',
            ],
        ];
    }

    public function update(string $block, array $data, ?int $actor): void
    {
        if (! in_array($block, self::BLOCKS, true)) {
            throw new \InvalidArgumentException('Unknown footer section.');
        }
        if ($block === 'brand') {
            $data = Arr::only($data, ['visible', 'logo', 'social', 'wordmark', 'description']);
        } elseif ($block === 'columns') {
            $items = [];
            foreach ($data['items'] ?? [] as $row) {
                $links = [];
                foreach ($row['links'] ?? [] as $link) {
                    if (filled($link['label'] ?? '') && filled($link['url'] ?? '')) {
                        $links[] = Arr::only($link, ['label', 'url']);
                    }
                }
                $items[] = ['source' => $row['source'] ?? '', 'title' => $row['title'] ?? '',
                    'enabled' => (bool) $row['enabled'], 'links' => $links];
            }
            $data = ['items' => $items, 'support' => Arr::only($data['support'] ?? [], array_keys(self::SUPPORT_ACTIONS))];
        } else {
            $data = Arr::only($data, ['copyright_visible', 'owner', 'copyright', 'payments', 'legal', 'stripe_countries', 'stripe_more_label', 'stripe_more_url']);
            $data['legal'] = array_values(array_filter($data['legal'] ?? [], static fn (array $link) => filled($link['label'] ?? '') && filled($link['url'] ?? '')));
            $data['stripe_countries'] = array_values(array_filter($data['stripe_countries'] ?? []));
        }
        $this->header->mergeSettings(["footer_{$block}_block" => $data], $actor);
    }

    public function flagNames(array $codes): array
    {
        $names = [];
        foreach ($codes as $code) {
            if ($country = CountryCatalog::find((string) $code)) {
                $names[strtolower($code)] = $country['name'];
            }
        }

        return $names;
    }
}
