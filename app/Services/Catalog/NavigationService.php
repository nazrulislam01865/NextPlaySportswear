<?php

namespace App\Services\Catalog;

use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Services\Storefront\ShopBySportService;
use App\Support\PublicMedia;
use App\Support\PublicUrl;
use App\ViewModels\Catalog\NavigationItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NavigationService
{
    private const REVISION_KEY = 'catalog.navigation.v14.revision';
    private const SNAPSHOT_KEY = 'catalog.navigation.v14.public-menus';

    /** Public menu data only. Cart, wishlist and account data never enter this payload. */
    private ?array $runtimeSnapshot = null;
    private bool $flushPending = false;

    /** @var array<string, Collection<int, NavigationItem>> */
    private array $runtimeItems = [];

    /** @var Collection<int, array<string, mixed>>|null */
    private ?Collection $runtimeCategoryRows = null;

    /** @var Collection<int, NavigationItem>|null */
    private ?Collection $runtimeHeaderNavigation = null;

    private const LOCATIONS = [
        'header-primary',
        'footer-shop',
        'footer-sports',
        'footer-support',
        'footer-company',
        'homepage-categories',
        'homepage-sports',
    ];

    /** @return Collection<int, NavigationItem> */
    public function items(string $location): Collection
    {
        if (isset($this->runtimeItems[$location])) {
            return $this->runtimeItems[$location];
        }

        $payload = $this->snapshot()[$location] ?? [];

        if ($location === 'header-primary') {
            $payload = $this->applyDynamicSaleNavigation($payload);
        }

        return $this->runtimeItems[$location] = collect($payload)
            ->filter(fn (mixed $item): bool => is_array($item))
            ->map(fn (array $item): NavigationItem => NavigationItem::fromArray($item))
            ->values();
    }

    /** A configured but deliberately empty or inactive footer menu must stay empty. */
    public function configuredFooterLocations(): array
    {
        return $this->snapshot()['configured-footer-locations'];
    }

    /** @return array<string, Collection<int, NavigationItem>> */
    public function storefrontMenus(): array
    {
        return [
            'header' => $this->items('header-primary'),
            'header_navigation' => $this->headerNavigation(),
            'footer_shop' => $this->items('footer-shop'),
            'footer_sports' => $this->items('footer-sports'),
            'footer_support' => $this->items('footer-support'),
            'footer_company' => $this->items('footer-company'),
        ];
    }

    /**
     * Present the merchant's category browser as first-level mega menus. Explicit
     * admin links retain their custom label, destination, target and ordering.
     * The canonical category-index slot retains its direct link alongside the
     * menus projected from publishable data. Footer menus and administration
     * remain unchanged.
     *
     * @return Collection<int, NavigationItem>
     */
    public function headerNavigation(): Collection
    {
        if ($this->runtimeHeaderNavigation !== null) {
            return $this->runtimeHeaderNavigation;
        }

        $menu = $this->items('header-primary');
        $explicitCategories = $menu->where('link_type', 'category')->pluck('category')->flip();
        $categories = $this->headerDestination($menu, 'categories.index');
        $quote = $this->headerDestination($menu, 'quote.request');

        $projected = $menu->flatMap(function (NavigationItem $item) use ($explicitCategories, $categories, $quote): array {
            // A custom URL can point to the same page as a named route. Keep
            // the configured named destination (or first exact custom link)
            // instead of duplicating the new primary navigation links.
            if (($categories !== $item && $item->isHeaderDestination('categories.index'))
                || ($quote !== $item && $item->isHeaderDestination('quote.request'))) {
                return [];
            }

            if ($item !== $categories) {
                return [$item];
            }

            [$sports, $collections] = $item->childrenRecursive
                ->reject(fn (NavigationItem $node): bool => $explicitCategories->has($node->category))
                ->partition(fn (NavigationItem $node): bool => $node->category_type === 'sport');

            $selectedSections = null;
            $picks = $this->snapshot()['header-sport-picks'];
            if ($picks !== null) {
                [$sports, $selectedSections] = $this->selectedSportGroups($item->childrenRecursive, $picks);
            }

            if ($sports->isNotEmpty()) {
                $collections->prepend(new NavigationItem(
                    label: 'Shop by Sport',
                    link_type: 'custom',
                    category: null,
                    icon_url: null,
                    route_name: null,
                    url: route('categories.index', [], false).'#sports',
                    target: $item->target,
                    css_class: '',
                    childrenRecursive: $sports->values(),
                    selectedSportSections: $selectedSections,
                ));
            }

            // Restore the category index as a normal link, rather than losing
            // it when the existing category-index slot expands into mega menus.
            // A merchant's deliberately customized caption is respected.
            $legacyLabel = in_array(str($item->label)->lower()->squish()->toString(),
                ['shop products', 'shop categories', 'categories', 'all category'], true);
            $collections->push(new NavigationItem(
                label: $legacyLabel ? 'All Categories' : $item->label,
                link_type: 'route',
                category: null,
                icon_url: $item->icon_url,
                route_name: 'categories.index',
                url: null,
                target: $item->target,
                css_class: $item->css_class,
                childrenRecursive: collect(),
            ));

            return $collections->values()->all();
        })->values();

        // Move only the direct catalog link. Category mega menus keep their
        // configured slot and order in both the desktop bar and mobile drawer.
        $index = $projected->firstWhere('route_name', 'categories.index');
        if ($index && $projected->contains('route_name', 'sale.index')) {
            $projected = $projected->reject(fn (NavigationItem $item): bool => $item === $index)->values();
            $salePosition = $projected->search(fn (NavigationItem $item): bool => $item->route_name === 'sale.index');
            $projected->splice($salePosition + 1, 0, [$index]);
        }

        return $this->runtimeHeaderNavigation = $projected;
    }

    /**
     * Project the ordered picks from the already public, menu-visible tree.
     * Keep their real descendants/links. Contiguous picks from one collection
     * retain its heading on desktop without reordering another collection's pick.
     *
     * @param  Collection<int, NavigationItem>  $roots
     * @param  list<string>  $slugs
     * @return array{Collection<int, NavigationItem>, list<array{heading: ?NavigationItem, groups: Collection<int, NavigationItem>}>}
     */
    private function selectedSportGroups(Collection $roots, array $slugs): array
    {
        if ($slugs === []) {
            return [collect(), []];
        }

        $found = [];
        $wanted = array_flip($slugs);
        $visit = function (NavigationItem $node, ?NavigationItem $heading) use (&$visit, &$found, $wanted): void {
            if (isset($wanted[$node->category])) $found[$node->category] = [$node, $heading];
            foreach ($node->childrenRecursive as $child) $visit($child, $heading ?? $node);
        };
        foreach ($roots as $root) $visit($root, null);

        $sports = collect();
        $sections = [];
        foreach ($slugs as $slug) {
            if (! isset($found[$slug])) continue;
            [$sport, $heading] = $found[$slug];
            $sports->push($sport);
            $last = array_key_last($sections);
            if ($last === null || $sections[$last]['heading'] !== $heading) {
                $sections[] = ['heading' => $heading, 'groups' => collect()];
            }
            $sections[array_key_last($sections)]['groups']->push($sport);
        }

        return [$sports, $sections];
    }

    /** @param Collection<int, NavigationItem> $menu */
    private function headerDestination(Collection $menu, string $routeName): ?NavigationItem
    {
        return $menu->first(fn (NavigationItem $item): bool => $item->link_type === 'route' && $item->route_name === $routeName)
            ?? $menu->first(fn (NavigationItem $item): bool => $item->isHeaderDestination($routeName));
    }

    public function flushCache(): void
    {
        // Coalesce a whole transactional import. A rollback must not invalidate the
        // committed snapshot; a cold builder already in flight uses the old revision.
        if ($this->flushPending) {
            return;
        }

        $this->flushPending = true;
        $clearLocal = function (): void {
            $this->runtimeItems = [];
            $this->runtimeSnapshot = null;
            $this->runtimeHeaderNavigation = null;
            $this->runtimeCategoryRows = null;
            $this->flushPending = false;
        };
        DB::afterRollBack($clearLocal);
        DB::afterCommit(function () use ($clearLocal): void {
            $clearLocal();
            Cache::forever(self::REVISION_KEY, (string) Str::uuid());
        });
    }

    /** One batched shared-cache read per request. Fixed keys keep obsolete versions bounded. */
    private function snapshot(): array
    {
        if ($this->runtimeSnapshot !== null) {
            return $this->runtimeSnapshot;
        }

        $cached = Cache::many([self::REVISION_KEY, self::SNAPSHOT_KEY]);
        $revision = $cached[self::REVISION_KEY];
        $snapshot = $cached[self::SNAPSHOT_KEY];
        if (is_string($revision) && is_array($snapshot) && ($snapshot['revision'] ?? null) === $revision
            && is_array($snapshot['menus'] ?? null) && array_key_exists('header-sport-picks', $snapshot['menus'])
            && array_key_exists('configured-footer-locations', $snapshot['menus'])) {
            return $this->runtimeSnapshot = $snapshot['menus'];
        }

        // Only publish outside a transaction: never persist uncommitted draft rows.
        $share = DB::transactionLevel() === 0;
        if ($share && ! is_string($revision)) {
            $revision = (string) Str::uuid();
            Cache::forever(self::REVISION_KEY, $revision);
        }

        $at = now();
        $menus = Menu::query()->whereIn('location', self::LOCATIONS)->orderBy('id')
            ->get(['id', 'location', 'is_active'])->groupBy('location')->map->first();
        $items = MenuItem::query()->whereIn('menu_id', $menus->where('is_active', true)->pluck('id'))
            ->where('is_active', true)->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'menu_id', 'parent_id', 'label', 'link_type', 'category_id',
                'route_name', 'url', 'target', 'css_class', 'sort_order'])->groupBy('menu_id');
        $result = [];
        foreach (self::LOCATIONS as $location) {
            $menu = $menus->get($location);
            $result[$location] = $this->buildPayload($location, $menu, $items->get($menu?->id, collect()));
        }

        $result['configured-footer-locations'] = $menus->keys()->filter(static fn (string $key): bool => str_starts_with($key, 'footer-'))
            ->map(static fn (string $key): string => str_replace('-', '_', $key))->values()->all();
        $result['header-sport-picks'] = null;
        if (collect($result['header-primary'])->contains(fn (array $item): bool => $this->isShopNavigationItem($item))) {
            $ids = ShopBySportService::selectedExplorerIds();
            if ($ids !== null) {
                $rows = $this->categoryRows();
                $result['header-sport-picks'] = collect($ids)->map(fn (int $id) => $rows->get($id)['slug'] ?? null)
                    ->filter(fn ($slug) => $slug !== null)->values()->all();
            }
        }

        if ($share) {
            // Scheduled publication changes visibility without a write. Expire at
            // the first possible boundary, not once an hour for every unchanged menu.
            $next = Category::query()->where('status', 'active')->where('is_active', true)
                ->where('is_visible_in_catalog', true)->where('is_visible_in_menu', true)
                ->where('published_at', '>', $at)->min('published_at');
            $ttl = (int) config('catalog.navigation_cache_seconds', 0);
            $until = $ttl > 0 ? $at->copy()->addSeconds($ttl) : null;
            if ($next !== null) {
                $boundary = \Illuminate\Support\Carbon::parse($next);
                $until = ! $until || $boundary->lt($until) ? $boundary : $until;
            }
            Cache::put(self::SNAPSHOT_KEY, ['revision' => $revision, 'menus' => $result], $until);
        }

        return $this->runtimeSnapshot = $result;
    }

    /** @return array<int, array<string, mixed>> */
    private function buildPayload(string $location, ?Menu $menu, Collection $items): array
    {
        if (! $menu) {
            return $location === 'header-primary' ? $this->buildDefaultHeaderPayload() : [];
        }
        if (! $menu->is_active) {
            return [];
        }

        $reachableCategories = $this->categoryRows();
        $byParent = $items->groupBy(fn (MenuItem $item): int => (int) ($item->parent_id ?? 0));
        $visited = [];

        $build = function (int $parentId, int $depth = 0) use (&$build, &$visited, $byParent, $reachableCategories): array {
            // A hard guard protects against malformed legacy data even though
            // the admin request validation already rejects cycles.
            if ($depth > 20) {
                return [];
            }

            return ($byParent->get($parentId) ?? collect())
                ->filter(function (MenuItem $item) use ($reachableCategories): bool {
                    if ($item->link_type !== 'category') {
                        return true;
                    }

                    return $item->category_id !== null
                        && $reachableCategories->has((int) $item->category_id);
                })
                ->map(function (MenuItem $item) use (&$build, &$visited, $reachableCategories, $depth): ?array {
                    $id = (int) $item->id;
                    if (isset($visited[$id])) {
                        return null;
                    }

                    $visited[$id] = true;
                    $children = $build($id, $depth + 1);
                    unset($visited[$id]);

                    return [
                        'label' => $item->link_type === 'category'
                            ? (string) ($reachableCategories->get((int) $item->category_id)['label'] ?? $item->label)
                            : (string) $item->label,
                        'link_type' => (string) $item->link_type,
                        'category_slug' => $item->category_id !== null
                            ? ($reachableCategories->get((int) $item->category_id)['slug'] ?? null)
                            : null,
                        'image_url' => $item->link_type === 'category' ? ($reachableCategories->get((int) $item->category_id)['image_url'] ?? null) : null,
                        'category_type' => $item->link_type === 'category' ? ($reachableCategories->get((int) $item->category_id)['category_type'] ?? null) : null,
                        'route_name' => $item->route_name,
                        'url' => $item->url,
                        'target' => $item->target === '_blank' ? '_blank' : '_self',
                        'css_class' => (string) ($item->css_class ?? ''),
                        'children' => $children,
                    ];
                })
                ->filter()
                ->values()
                ->all();
        };

        $payload = $build(0);

        return $location === 'header-primary'
            ? $this->normalizeHeaderPayload($payload)
            : $payload;
    }

    /**
     * Keep the configured header menu as the source of truth for top-level links.
     * Shop Products is the one deliberate exception: its mega-menu children are
     * rebuilt from the live storefront category tree so imports/category changes
     * cannot leave the customer navigation stale.
     *
     * @param  array<int, array<string, mixed>>  $payload
     * @return array<int, array<string, mixed>>
     */
    private function normalizeHeaderPayload(array $payload): array
    {
        $items = collect($payload)
            ->filter(fn (mixed $item): bool => is_array($item) && trim((string) ($item['label'] ?? '')) !== '')
            ->reject(fn (array $item): bool =>
                ($item['link_type'] ?? null) === 'route'
                && ($item['route_name'] ?? null) === 'how-to-order'
            )
            ->unique(function (array $item): string {
                $type = (string) ($item['link_type'] ?? 'custom');
                $destination = match ($type) {
                    'category' => (string) ($item['category_slug'] ?? ''),
                    'route' => trim((string) ($item['route_name'] ?? '')),
                    'custom' => trim((string) ($item['url'] ?? '')),
                    default => '',
                };

                // Styling or target changes do not make the same menu link a
                // different destination. Prefer the first configured row.
                return implode('|', [
                    str($item['label'] ?? '')->lower()->squish()->toString(),
                    $type,
                    $destination,
                ]);
            })
            ->values();

        if (! $items->contains(fn (array $item): bool => $this->isShopNavigationItem($item))) {
            return $items->all();
        }

        $categoryTree = $this->buildDynamicCategoryNavigation();

        return $items
            ->map(function (array $item) use ($categoryTree): array {
                if ($this->isShopNavigationItem($item)) {
                    $item['children'] = $categoryTree;
                }

                return $item;
            })
            ->all();
    }

    /**
     * Fetch only public menu fields, once across every header, footer and nested card.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function categoryRows(): Collection
    {
        if ($this->runtimeCategoryRows !== null) {
            return $this->runtimeCategoryRows;
        }

        $rows = Category::query()
            ->storefrontReachable(menuOnly: true)
            ->ordered()
            ->get(['id', 'parent_id', 'name', 'menu_label', 'slug', 'category_type', 'icon_path', 'icon_url',
                'thumbnail_path', 'thumbnail_url', 'image_path', 'image_url', 'banner_path', 'banner_url'])
            ->mapWithKeys(fn (Category $category): array => [(int) $category->id => [
                'id' => (int) $category->id,
                'parent_id' => $category->parent_id === null ? null : (int) $category->parent_id,
                'slug' => (string) $category->slug,
                'label' => (string) $category->name,
                'category_type' => (string) $category->category_type,
                'icon_url' => $this->publicImage($category->icon_path, $category->icon_url),
                'image_url' => $this->publicImage($category->thumbnail_path, $category->thumbnail_url)
                    ?: $this->publicImage($category->image_path, $category->image_url)
                    ?: $this->publicImage($category->banner_path, $category->banner_url),
            ]])
            ->all();

        // A just-imported category may not have all closure rows yet. Starting at
        // visible roots also prevents an explicit admin link to an orphan (or
        // an active child under a hidden parent) from exposing its image/slug.
        $byParent = collect($rows)->groupBy(fn (array $row): int => (int) ($row['parent_id'] ?? 0));
        $reachable = [];
        $walk = function (int $parentId, int $depth) use (&$walk, &$reachable, $byParent): void {
            if ($depth > 20) {
                return;
            }
            foreach (($byParent[$parentId] ?? []) as $row) {
                if (! isset($reachable[$row['id']])) {
                    $reachable[$row['id']] = $row;
                    $walk($row['id'], $depth + 1);
                }
            }
        };
        $walk(0, 0);

        return $this->runtimeCategoryRows = collect($reachable);
    }

    /**
     * Keep Sale directly after All Products at all times. Runtime promotion state
     * affects Sale page content, never whether customers can reach the Sale page.
     *
     * @param  array<int, array<string, mixed>>  $payload
     * @return array<int, array<string, mixed>>
     */
    private function applyDynamicSaleNavigation(array $payload): array
    {
        $items = collect($payload)
            ->filter(fn (mixed $item): bool => is_array($item))
            ->values();

        $namedSale = fn (array $item): bool =>
            ($item['link_type'] ?? null) === 'route' && ($item['route_name'] ?? null) === 'sale.index';
        $saleUrls = [rtrim(route('sale.index', [], false), '/'), rtrim(route('sale.index'), '/')];
        $saleDestination = fn (array $item): bool => $namedSale($item) || (
            ($item['link_type'] ?? null) === 'custom'
            && in_array(rtrim(trim((string) ($item['url'] ?? '')), '/'), $saleUrls, true)
        );
        $saleAliases = $items->filter($saleDestination);
        $existingSale = $saleAliases->first($namedSale) ?? $saleAliases->first();
        $items = $items->reject($saleDestination)->values();

        $saleItem = array_merge($existingSale ?? [
            'label' => 'Sale',
            'category_slug' => null,
            'icon_url' => null,
            'target' => '_self',
            'css_class' => '',
        ], [
            'link_type' => 'route',
            'route_name' => 'sale.index',
            'url' => null,
            // Preserve nested merchant links when multiple menu rows point to
            // the exact Sale page. A filtered, external, or other URL is not an alias.
            'children' => $saleAliases->flatMap(fn (array $row): array => $row['children'] ?? [])
                ->unique()->values()->all(),
        ]);

        $allProductsIndex = $items->search(fn (array $item): bool =>
            ($item['link_type'] ?? null) === 'route' && ($item['route_name'] ?? null) === 'products.index'
        );

        if ($allProductsIndex === false) {
            $items->push($saleItem);
        } else {
            $items->splice(((int) $allProductsIndex) + 1, 0, [$saleItem]);
        }

        return $items->values()->all();
    }

    /** @return array<int, array<string, mixed>> */
    private function buildDefaultHeaderPayload(): array
    {
        return $this->normalizeHeaderPayload([
            [
                'label' => 'Home',
                'link_type' => 'route',
                'category_slug' => null,
                'icon_url' => null,
                'route_name' => 'home',
                'url' => null,
                'target' => '_self',
                'css_class' => '',
                'children' => [],
            ],
            [
                'label' => 'All Categories',
                'link_type' => 'route',
                'category_slug' => null,
                'icon_url' => null,
                'route_name' => 'categories.index',
                'url' => null,
                'target' => '_self',
                'css_class' => '',
                'children' => [],
            ],
            [
                'label' => 'All Products',
                'link_type' => 'route',
                'category_slug' => null,
                'icon_url' => null,
                'route_name' => 'products.index',
                'url' => null,
                'target' => '_self',
                'css_class' => '',
                'children' => [],
            ],
            [
                'label' => 'Bulk Quote',
                'link_type' => 'route',
                'category_slug' => null,
                'icon_url' => null,
                'route_name' => 'quote.request',
                'url' => null,
                'target' => '_self',
                'css_class' => 'text-brand-red',
                'children' => [],
            ],
            [
                'label' => 'USA SHIPPING',
                'link_type' => 'route',
                'category_slug' => null,
                'icon_url' => null,
                'route_name' => 'shipping',
                'url' => null,
                'target' => '_self',
                'css_class' => 'np-shipping-action',
                'children' => [],
            ],
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    private function buildDynamicCategoryNavigation(): array
    {
        $byParent = $this->categoryRows()->groupBy(fn (array $category): int => (int) ($category['parent_id'] ?? 0));
        $visited = [];

        $build = function (int $parentId, int $depth = 0) use (&$build, &$visited, $byParent): array {
            if ($depth > 20) {
                return [];
            }

            return ($byParent->get($parentId) ?? collect())
                ->map(function (array $category) use (&$build, &$visited, $depth): ?array {
                    $id = (int) $category['id'];
                    if (isset($visited[$id])) {
                        return null;
                    }

                    $visited[$id] = true;
                    $children = $build($id, $depth + 1);
                    unset($visited[$id]);

                    return [
                        'label' => $category['label'],
                        'link_type' => 'category',
                        'category_slug' => $category['slug'],
                        'category_type' => $category['category_type'],
                        'image_url' => $category['image_url'],
                        'icon_url' => $depth === 0 ? $category['icon_url'] : null,
                        'route_name' => null,
                        'url' => null,
                        'target' => '_self',
                        'css_class' => '',
                        'children' => $children,
                    ];
                })
                ->filter()
                ->values()
                ->all();
        };

        return $build(0);
    }

    /** @param array<string, mixed> $item */
    private function isShopNavigationItem(array $item): bool
    {
        $label = str($item['label'] ?? '')->lower()->replace(['-', '_'], ' ')->squish()->toString();

        return (($item['link_type'] ?? null) === 'route' && ($item['route_name'] ?? null) === 'categories.index')
            || in_array($label, ['shop products', 'shop categories', 'categories'], true);
    }

    /** Menu artwork is public; don't broadcast credentials or expiring signed media links. */
    private function publicImage(?string $path, ?string $url): ?string
    {
        if (filled($path)) {
            return PublicMedia::storedPathUrl($path);
        }

        if (! PublicUrl::isAllowed($url) || str_starts_with($url, '#')
            || parse_url($url, PHP_URL_USER) !== null || parse_url($url, PHP_URL_PASS) !== null) {
            return null;
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $keys = array_map('strtolower', array_keys($query));

        if (array_intersect($keys, ['signature', 'sig', 'token', 'access_token', 'x-amz-signature', 'x-goog-signature'])) {
            return null;
        }

        // A shared URL must resolve from configuration, never the first visitor's Host.
        $stored = PublicMedia::storedPathFromUrl($url, useRequestHost: false);

        return $stored !== null ? PublicMedia::storedPathUrl($stored) : $url;
    }
}
