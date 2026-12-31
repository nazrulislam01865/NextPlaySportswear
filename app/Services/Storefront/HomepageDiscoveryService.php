<?php

namespace App\Services\Storefront;

use App\Models\Category;
use App\Support\HomepageSectionRegistry;
use App\Support\PublicMedia;
use App\Support\PublicUrl;
use Illuminate\Support\Collection;

/** Resolves editorial slots only to real, reachable categories from the current store. */
final class HomepageDiscoveryService
{
    private const CARD_BATCH = 48;
    private const MOSAIC = ['sports-uniforms', 'performance-apparel', 'headwear', 'accessories', 'bags', 'drinkware', 'fan-event-gear'];
    private const KIT = ['performance-apparel', 'accessories', 'bags', 'drinkware', 'headwear'];
    // Established catalog imports and the bundled stock taxonomy use different slugs
    // for these same editorial slots. Never substitute an unrelated category.
    private const ALIASES = [
        'sports-uniforms'=>['team-uniforms'], 'performance-apparel'=>['apparel'], 'headwear'=>['caps-headwear'],
        'bags'=>['sports-bags'], 'fan-event-gear'=>['fan-gear'],
        ...ShopBySportService::HOMEPAGE_SPORT_ALIASES,
    ];
    private const ART = [
        'soccer-uniforms'=>'c8ed04f5cfbb', 'basketball-uniforms'=>'49b2c3c4dd02', 'baseball-uniforms'=>'d7e7a30e2def',
        'sports-uniforms'=>'591dfcfbdcc6', 'performance-apparel'=>'2f556f815877', 'headwear'=>'ad6826306c99',
        'accessories'=>'db2717a6ba94', 'bags'=>'eec8756a73d0', 'drinkware'=>'ef8dcc6d1afb', 'fan-event-gear'=>'4fb3672aa013',
    ];

    public function __construct(private readonly CategoryCatalogService $catalog, private readonly ShopBySportService $shopBySport) {}

    public function sections(array $byKey): array
    {
        $mosaic = $byKey['categories'] ?? null;
        $kit = $byKey['best_selling_gear'] ?? null;
        $campaign = $byKey['season_campaign'] ?? null;
        $mosaicManual = $this->isManual($mosaic);
        $kitManual = $this->isManual($kit);
        $mosaicLimit = HomepageSectionRegistry::DISCOVERY_LIMITS['categories'];
        $mosaicRows = $mosaicManual ? $this->selectedRows($mosaic, $mosaicLimit) : collect();
        $kitRows = $kitManual ? $this->selectedRows($kit, HomepageSectionRegistry::DISCOVERY_LIMITS['best_selling_gear']) : collect();
        $campaignSlots = ['drinkware' => 'drinkware', 'bags' => 'bags', 'compression' => 'performance-apparel'];
        $campaignRows = $campaign ? array_slice($campaign['items'] ?? [], 0, 3) : [];
        $requested = $mosaicRows->concat($kitRows)->concat($campaignRows)
            ->pluck('category_id')->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique()->values()->all();
        $slots = array_merge($mosaic && ! $mosaicManual ? self::MOSAIC : [], $kit && ! $kitManual ? self::KIT : []);
        if ($campaign) {
            foreach (array_values($campaignSlots) as $index => $slug) {
                if (empty($campaignRows[$index]['category_id'])) $slots[] = $slug;
            }
        }
        $slugs = $this->withAliases($slots);
        $records = collect();
        if ($slugs || $requested) {
            $ids = Category::query()->storefrontReachable()->where(function ($query) use ($slugs, $requested) {
                $query->whereIn('slug', $slugs)->orWhereIn('id', $requested);
            })->pluck('id')->all();
            $records = collect($this->catalog->homepageCards($ids, 48));
        }
        $byId = $records->keyBy('id');
        $bySlug = $records->keyBy('slug');
        $forSlot = function (string $slug) use ($bySlug): ?array {
            foreach ([$slug, ...(self::ALIASES[$slug] ?? [])] as $candidate) {
                if ($row = $bySlug->get($candidate)) return $row;
            }
            return null;
        };
        $forSection = function (?array $section, bool $manual, Collection $rows, array $defaults) use ($byId, $forSlot): array {
            if (! $section) return [];
            if ($manual) {
                return $rows->map(function ($selection) use ($byId) {
                    $record = $byId->get((int) $selection['category_id']);
                    return $record ? $this->present($record, $selection) : null;
                })->filter()->values()->all();
            }
            return collect($defaults)->map($forSlot)->filter()->unique('id')
                ->map(fn ($record) => $this->present($record))->values()->all();
        };
        $categoryCards = $forSection($mosaic, $mosaicManual, $mosaicRows, self::MOSAIC);
        // Keep the prototype's seven editorial slots in their established order;
        // allow real additional featured root categories through the same nine-tile
        // limit. Never "top up" a merchant's manual selection or invent empty cards.
        if ($mosaic && ! $mosaicManual && count($categoryCards) < $mosaicLimit) {
            $remaining = $mosaicLimit - count($categoryCards);
            $featured = Category::query()->storefrontReachable()->whereNull('parent_id')
                ->where('is_featured', true)->where('category_type', '!=', 'sport')
                ->whereNotIn('id', array_column($categoryCards, 'id'))->ordered()->orderBy('id')
                ->limit($remaining)->pluck('id')->all();
            foreach ($this->catalog->homepageCards($featured, $remaining) as $record) {
                $categoryCards[] = $this->present($record, []);
            }
        }
        $campaignCards = [];
        if ($campaign) {
            foreach (array_keys($campaignSlots) as $index => $key) {
                $id = (int) ($campaignRows[$index]['category_id'] ?? 0);
                $record = $id > 0 ? $byId->get($id) : $forSlot($campaignSlots[$key]);
                $campaignCards[$key] = $record ? $this->present($record, $id > 0 ? [] : null) : null;
            }
        }
        return [
            'sports' => isset($byKey['shop_by_sport']) ? $this->sports($byKey['shop_by_sport']) : [],
            'categories' => $categoryCards,
            'kitCategories' => $forSection($kit, $kitManual, $kitRows, self::KIT),
            'campaignCards' => $campaignCards,
        ];
    }

    private function isManual(?array $section): bool
    {
        if (! $section) return false;
        return match ($section['settings']['selection_mode'] ?? null) {
            'manual' => true,
            'automatic' => false,
            default => $this->selectedRows($section, 1)->isNotEmpty(),
        };
    }

    private function selectedRows(?array $section, ?int $limit): Collection
    {
        // Copy that mirrors the category (its name, description, alt text) comes
        // from the live category unless this section lets the merchant edit it.
        // Older saves kept such hidden copies, which froze renamed categories.
        $exposed = $section['item_fields'] ?? HomepageSectionRegistry::definition((string) ($section['key'] ?? ''))['item_fields'] ?? [];
        $stale = array_diff(['title', 'description', 'image_alt'], $exposed);
        $rows = collect($section['items'] ?? [])->filter(fn ($row) => is_array($row) && (int) ($row['category_id'] ?? 0) > 0)
            ->unique(fn ($row) => (int) $row['category_id'])
            ->map(fn (array $row) => array_diff_key($row, array_flip($stale)));
        return ($limit === null ? $rows : $rows->take($limit))->values();
    }

    /**
     * The optional selection is significant: automatic editorial tiles use the
     * prototype artwork; explicit picks use the selected category's own image
     * (or its corresponding editorial fallback only if no catalog media exists).
     */
    private function present(array $record, ?array $selection = null): array
    {
        $slot = $this->canonical($record['slug']);
        $placeholder = asset('images/category-placeholder.svg');
        $art = isset(self::ART[$slot]) ? asset('images/storefront/home/studio/'.self::ART[$slot].'.webp') : null;
        $image = $record['image'] ?? null;
        $isRealMedia = static fn ($url) => filled($url) && parse_url((string) $url, PHP_URL_PATH) !== parse_url($placeholder, PHP_URL_PATH);
        if (! $isRealMedia($image) && $isRealMedia($record['banner'] ?? null)) $image = $record['banner'];
        $chosen = PublicMedia::url($selection['image_path'] ?? null, $selection['image_url'] ?? $selection['image'] ?? null);
        $record['presentation_image'] = $chosen && PublicUrl::isAllowed($chosen) ? $chosen
            : (($selection !== null && $isRealMedia($image)) ? $image : ($art ?: ($image ?: $placeholder)));
        foreach (['title' => 'display_title', 'description' => 'description', 'image_alt' => 'alt', 'label' => 'link_label'] as $source => $dest) {
            if (filled($selection[$source] ?? null)) $record[$dest] = $selection[$source];
        }
        // Distinguish an explicit homepage label (even "View Category") from
        // the category catalog's generic default, so the UI can use its Explore
        // wording unless a merchant has actually configured a different label.
        if (filled($selection['label'] ?? null)) $record['editor_label'] = $selection['label'];
        $record['preview_url'] = route('home.category-preview', ['slug' => $record['slug']]);
        if (PublicUrl::isAllowed($selection['url'] ?? null)) {
            $record['url'] = $selection['url'];
            $record['preview_url'] = null;
        }
        return $record;
    }

    private function withAliases(array $slots): array
    {
        return collect($slots)->flatMap(fn ($slot) => [$slot, ...(self::ALIASES[$slot] ?? [])])->unique()->values()->all();
    }

    private function canonical(string $slug): string
    {
        foreach (self::ALIASES as $key => $aliases) {
            if (in_array($slug, $aliases, true)) return $key;
        }
        return $slug;
    }

    private function sports(array $section): array
    {
        $uk = $this->shopBySport->isUkMarket();
        $manual = $this->isManual($section);
        $selections = $manual ? $this->selectedRows($section, HomepageSectionRegistry::DISCOVERY_LIMITS['shop_by_sport'])->keyBy('category_id') : collect();
        $ids = $this->shopBySport->homepageIds($section);
        // The shared ID resolver has already verified actual reachability and
        // chosen order. Card metadata/counts remain in bounded cached batches.
        $ordered = collect();
        foreach (array_chunk($ids, self::CARD_BATCH) as $batch) {
            $ordered = $ordered->concat($this->catalog->homepageCards($batch, self::CARD_BATCH));
        }
        return $ordered->map(function ($record) use ($uk, $manual, $selections) {
            $record = $this->present($record, $manual ? $selections->get($record['id'], []) : null);
            $record['display_title'] ??= $manual ? ($record['short_title'] ?: $record['title']) : match ($this->canonical($record['slug'])) {
                'soccer-uniforms','soccer' => $uk ? 'Football' : 'Soccer',
                'basketball-uniforms' => 'Basketball', 'baseball-uniforms' => 'Baseball',
                default => $record['short_title'] ?: $record['title'],
            };
            // Child collections are fetched only when the shopper opens a
            // sport's chooser. An explicit merchant href is still a direct link.
            $record['sport_preview_url'] = $record['preview_url']
                ? route('home.category-preview', ['slug' => $record['slug'], 'view' => 'sport']) : null;
            return $record;
        })->all();
    }
}
