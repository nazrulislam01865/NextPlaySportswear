<?php

namespace App\Services\Storefront;

use App\Models\Category;
use App\Models\HomepageSection;
use App\Support\HomepageSectionRegistry;
use App\Support\MarketContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;
use Throwable;

class ShopBySportService
{
    public const HOMEPAGE_SPORT_ALIASES = [
        'soccer-uniforms' => ['soccer', 'soccer-kits'],
        'basketball-uniforms' => ['basketball', 'basketball-jerseys'],
        'baseball-uniforms' => ['baseball'],
    ];

    /** @var array<int, array<string, mixed>>|null */
    private ?array $runtimeCategories = null;

    public function __construct(
        private readonly CategoryCatalogService $catalog,
        private readonly HomepageSectionService $homepageSections,
    ) {
    }

    /** @return array<int, array<string, mixed>> */
    public function categories(): array
    {
        if ($this->runtimeCategories !== null) {
            return $this->runtimeCategories;
        }

        $categoryIds = $this->configuredCategoryIds();

        if ($categoryIds !== []) {
            $categories = $this->catalog->categoriesByIds($categoryIds, count($categoryIds));

            if ($categories !== []) {
                return $this->runtimeCategories = $categories;
            }
        }

        return $this->runtimeCategories = $this->catalog->sports();
    }

    /**
     * The real ordered Find Your Game IDs, without loading card metadata or
     * products. Homepage rendering and the Browse Categories fallback use the
     * very same selection, visibility and market-order rules.
     *
     * @return list<int>
     */
    public function homepageIds(array $section): array
    {
        $configured = $this->itemIds($section['items'] ?? []);
        $manual = match ($section['settings']['selection_mode'] ?? null) {
            'manual' => true, 'automatic' => false, default => $configured !== [],
        };
        if ($manual) {
            $visible = [];
            foreach (array_chunk($configured, 200) as $batch) {
                foreach (Category::query()->storefrontReachable()->whereIn('id', $batch)->pluck('id') as $id) {
                    $visible[(int) $id] = true;
                }
            }
            return array_values(array_filter($configured, fn ($id) => isset($visible[$id])));
        }

        $preferred = $this->isUkMarket()
            ? ['soccer-uniforms','basketball-uniforms','baseball-uniforms']
            : ['basketball-uniforms','baseball-uniforms','soccer-uniforms'];
        $editorialSlugs = collect($preferred)->flatMap(fn ($slot) => [$slot, ...self::HOMEPAGE_SPORT_ALIASES[$slot]])->all();
        $specific = Category::query()->storefrontReachable()->whereIn('slug', $editorialSlugs)
            ->ordered()->orderBy('id')->get(['id','slug']);
        $bySlug = $specific->keyBy('slug');
        $ranked = collect($preferred)->map(function ($slot) use ($bySlug) {
            foreach ([$slot, ...self::HOMEPAGE_SPORT_ALIASES[$slot]] as $slug) {
                if ($category = $bySlug->get($slug)) return (int) $category->id;
            }
            return null;
        })->filter();
        $more = Category::query()->storefrontSportRoots()->ordered()->orderBy('id')->pluck('id');
        return $ranked->concat($specific->pluck('id'))->concat($more)->map(fn ($id) => (int) $id)
            ->unique()->values()->all();
    }

    public function isUkMarket(): bool
    {
        $region = strtoupper(MarketContext::configuredMarkets()[MarketContext::current()]['region'] ?? '');
        return in_array($region, ['UK','GB'], true);
    }

    /** Independent manual roots override; an enabled empty slot inherits Find Your Game. */
    public function explorerCategories(bool $withCardMedia): array
    {
        try {
            $saved = HomepageSection::query()->where('key', HomepageSectionRegistry::CATEGORY_EXPLORER_SPORTS)
                ->first(['key','items','settings','is_active']);
        } catch (QueryException $exception) {
            if (Schema::hasTable('homepage_sections')) throw $exception;
            $saved = null;
        }
        if ($saved && ! $saved->is_active) return [];

        $ids = $this->itemIds($saved?->items ?? []);
        $manual = match ($saved?->settings['selection_mode'] ?? null) {
            'manual' => true, 'automatic' => false, default => $ids !== [],
        };
        if ($manual && $ids) {
            $selected = $this->catalog->explorerSports($ids, $withCardMedia, true);
            if ($selected) return $selected;
        }

        $home = collect($this->homepageSections->sections())->firstWhere('key', 'shop_by_sport');
        if (! is_array($home)) return [];
        return $this->catalog->explorerSports($this->homepageIds($home), $withCardMedia, true, rootsOnly: false);
    }

    /** @return list<int> */
    private function itemIds(array $items): array
    {
        return collect($items)->pluck('category_id')->map(fn ($id): int => (int) $id)
            ->filter(fn ($id): bool => $id > 0)->unique()->values()->all();
    }

    /** @return array<int, int> */
    private function configuredCategoryIds(): array
    {
        try {
            $section = collect($this->homepageSections->sections())
                ->firstWhere('key', 'shop_by_sport');
        } catch (Throwable $exception) {
            report($exception);

            return [];
        }

        if (! is_array($section) || ! is_array($section['items'] ?? null)) {
            return [];
        }

        return collect($section['items'])
            ->pluck('category_id')
            ->map(fn ($id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();
    }
}
