<?php

namespace App\Services\Storefront;

use App\Support\MarketContext;

class HomePageService
{
    public function __construct(
        private readonly HomepageDiscoveryService $discovery,
        private readonly ProductCatalogService $productCatalog,
        private readonly HomepageSliderService $homepageSlider,
        private readonly HomepageSectionService $homepageSections,
    ) {}

    public function getHomePageData(?string $requestedTab = null, int $page = 1): array
    {
        $sections = collect($this->homepageSections->sections())->keyBy('key')->all();
        $gear = $this->gearFromSections($sections, $requestedTab, $page);
        if (isset($sections['season_campaign']) && ! isset($sections['shop_by_sport']) && $sections['season_campaign']['primary_url'] === '#sports') {
            $sections['season_campaign']['primary_url'] = route('products.index');
        }
        if (isset($sections['process']) && ! $gear['tabs'] && $sections['process']['primary_url'] === '#products') {
            $sections['process']['primary_url'] = route('products.index');
        }
        if (isset($sections['process']) && ! isset($sections['categories']) && $sections['process']['primary_url'] === '#categories') {
            $sections['process']['primary_url'] = route('categories.index');
        }
        if (isset($sections['brand_value']) && ! isset($sections['process']) && $sections['brand_value']['primary_url'] === '#process') {
            $sections['brand_value']['primary_url'] = route('how-to-order');
        }
        $market = MarketContext::current();
        $region = strtoupper(MarketContext::configuredMarkets()[$market]['region'] ?? '');
        foreach ($sections['faq']['items'] ?? [] as $index => $item) {
            if (($item['title'] ?? '') === 'Do you ship across the USA?' &&
                ($item['description'] ?? '') === 'Yes, shipping options should be shown or confirmed based on the order and delivery location.') {
                if (in_array($region, ['GB','UK'], true)) {
                    $sections['faq']['items'][$index]['title'] = 'Do you ship across the UK?';
                } elseif ($region === 'US') {
                    $sections['faq']['items'][$index] = ['title'=>'How do I confirm delivery to the US?', 'description'=>'Shipping options should be confirmed based on the order and delivery location. Contact NextPlay for US delivery information.'];
                } else {
                    $sections['faq']['items'][$index]['title'] = 'How can I confirm delivery to my location?';
                }
            }
        }
        $faqs = collect($sections['faq']['items'] ?? [])->filter(fn ($item) => filled($item['title'] ?? null) && filled($item['description'] ?? null))
            ->map(fn ($item) => ['question'=>$item['title'], 'answer'=>$item['description']])->values()->all();

        return [
            'seo' => $this->seo(), 'sections'=>$sections,
            'slides' => isset($sections['slider']) ? $this->homepageSlider->slides() : [],
            'gear' => $gear, 'faqs'=>$faqs, 'marketRegion'=>$region,
            ...$this->discovery->sections($sections),
        ];
    }

    public function gear(?string $requestedTab, int $page, bool $strict = false): array
    {
        $sections = collect($this->homepageSections->sections())->keyBy('key')->all();

        return $this->gearFromSections($sections, $requestedTab, $page, $strict);
    }

    /** One CMS snapshot drives both the initial gallery and its paginated requests. */
    private function gearFromSections(array $sections, ?string $requestedTab, int $page, bool $strict = false): array
    {
        $tabs = [];
        if (isset($sections['product_gallery'])) {
            foreach (['featured' => 'featured_products', 'latest' => 'latest_products', 'best-selling' => 'best_selling_products'] as $key => $sectionKey) {
                if (isset($sections[$sectionKey])) {
                    $tabs[$key] = $sections[$sectionKey]['title'];
                }
            }
        }

        $requestedTabAvailable = $requestedTab !== null && isset($tabs[$requestedTab]);
        $active = $requestedTabAvailable ? $requestedTab : ($strict ? null : array_key_first($tabs));
        if (! $requestedTabAvailable) {
            // If an admin disabled this tab since the visitor bookmarked it,
            // the fallback collection always begins with its first batch.
            $page = 1;
        }

        return ['tabs' => $tabs, 'active' => $active] + ($active
            ? $this->productCatalog->homepageGear($active, $page)
            : ['products' => [], 'page' => 1, 'nextPage' => null]);
    }

    private function seo(): array
    {
        return [
            'title' => 'Custom Sportswear, Team Uniforms & Jerseys | ' . config('storefront.name'),
            'description' => 'Shop custom sportswear, team uniforms, jerseys, hoodies, caps, bags, and promotional products for teams and events.',
            'robots' => 'index, follow',
            'canonical' => route('home'),
            'og_title' => 'Custom Sportswear, Team Uniforms & Jerseys | ' . config('storefront.name'),
            'og_description' => 'Custom sportswear, jerseys, uniforms, hoodies, caps, bags, and promotional products for teams, schools, businesses, and events.',
            'og_image' => asset('storage/storefront/home/hero.webp'),
        ];
    }

    /**
     * Return the current Latest Products storefront payload.
     *
     * The signature lets an already-open homepage check for catalog changes
     * without reloading the whole page or replacing unchanged markup.
     *
     * @return array{products: array<int, array<string, mixed>>, section: array<string, mixed>, signature: string}
     */
    public function latestProductsFeed(): array
    {
        $products = $this->productCatalog->latest(12);
        $section = collect($this->homepageSections->sections())
            ->first(fn (array $item): bool => ($item['key'] ?? null) === 'latest_products'
                || ($item['component'] ?? null) === 'latest_products');

        return [
            'products' => $products,
            'section' => is_array($section) ? $section : [],
            'signature' => hash('sha256', serialize([\App\Support\MarketContext::current(), $products, $section])),
        ];
    }

}
