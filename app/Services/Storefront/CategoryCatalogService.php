<?php

namespace App\Services\Storefront;

use App\Models\CatalogAttribute;
use App\Models\Category;
use App\Models\Product;
use App\Services\Catalog\CategoryTreeService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CategoryCatalogService
{
    private const EXPLORER_TREE_FIELDS = ['id','parent_id','name','short_title','slug','category_type'];
    private const CARD_MEDIA_FIELDS = ['thumbnail_path','thumbnail_url','thumbnail_alt','image_path','image_url','image_alt'];

    /** @var array<string, int> */
    private array $runtimeProductCounts = [];
    /** @var array<int, array<int>> */
    private array $runtimeListingCategoryIds = [];

    /** @var Collection<int, array{id:int,parent_id:int|null}>|null */
    private ?Collection $runtimeCategoryParentRows = null;

    /** @var array<int, list<int>> Reachable child IDs only for homepage card branches. */
    private array $runtimeHomepageChildren = [];

    private ?int $runtimeCategoryGeneration = null;
    private bool $runtimeCategoryTransaction = false;

    /** @return array{category: int, product: int} */
    private function catalogVersions(): array
    {
        $versions = app(ProductCatalogCacheService::class)->versions();
        $this->refreshCategoryGeneration($versions['category']);

        return $versions;
    }

    private function refreshCategoryGeneration(int $version): void
    {
        $transactional = ProductCatalogCacheService::hasUncommittedChanges();
        if ($this->runtimeCategoryGeneration !== $version || $transactional || $this->runtimeCategoryTransaction) {
            $this->runtimeCategoryGeneration = $version;
            $this->runtimeListingCategoryIds = [];
            $this->runtimeCategoryParentRows = null;
            $this->runtimeHomepageChildren = [];
            $this->runtimeProductCounts = [];
        }
        $this->runtimeCategoryTransaction = $transactional;
    }

    public function __construct(
        private readonly ProductCatalogService $productCatalogService,
        private readonly CategoryTreeService $treeService,
    ) {
    }

    public function findBySlug(string $slug, bool $withPageDetails = true): ?Category
    {
        $query = Category::query()->storefrontReachable()->where('slug', $slug);
        if (! $withPageDetails) {
            return $query->first();
        }

        $category = $query->with([
                'parent:id,name,slug,parent_id',
                'children' => fn ($query) => $query->storefrontReachable()->select(array_merge(
                    self::EXPLORER_TREE_FIELDS, self::CARD_MEDIA_FIELDS,
                    ['status','is_active','description','short_description'],
                )),
                'filters.values',
                'contentBlocks',
                'faqs',
            ])->first();

        if ($category) {
            $this->attachProductCounts(collect([$category]));
            $this->attachProductCounts($category->children);
        }

        return $category;
    }

    public function collections(): array
    {
        $categories = $this->topLevelQuery()
            ->where('category_type', '!=', 'sport')
            ->get();

        $this->attachProductCounts($categories);

        return $categories->map(fn (Category $category) => $this->categoryData($category))->all();
    }

    /**
     * Return every storefront-reachable product category in hierarchy order.
     *
     * Sport roots and their descendants are intentionally omitted because the
     * category landing page renders those separately in the Shop by Sport area.
     * This keeps the product category grid complete without duplicating sport
     * navigation cards.
     *
     * @return array<int, array<string, mixed>>
     */
    public function allProductCategories(): array
    {
        $categories = Category::query()
            ->storefrontReachable()
            ->with('parent:id,name,slug,parent_id')
            ->get();

        $childrenByParent = $categories
            ->groupBy(fn (Category $category): int => (int) ($category->parent_id ?? 0));

        $ordered = collect();

        $walk = function (int $parentId) use (&$walk, $childrenByParent, $ordered): void {
            $siblings = $childrenByParent->get($parentId, collect())
                ->sort(function (Category $left, Category $right): int {
                    $sortComparison = ((int) $left->sort_order) <=> ((int) $right->sort_order);

                    return $sortComparison !== 0
                        ? $sortComparison
                        : strcasecmp((string) $left->name, (string) $right->name);
                });

            foreach ($siblings as $category) {
                $ordered->push($category);
                $walk((int) $category->id);
            }
        };

        $productRoots = $childrenByParent->get(0, collect())
            ->reject(fn (Category $category): bool => $category->category_type === 'sport')
            ->sort(function (Category $left, Category $right): int {
                $sortComparison = ((int) $left->sort_order) <=> ((int) $right->sort_order);

                return $sortComparison !== 0
                    ? $sortComparison
                    : strcasecmp((string) $left->name, (string) $right->name);
            });

        foreach ($productRoots as $root) {
            $ordered->push($root);
            $walk((int) $root->id);
        }

        $this->attachProductCounts($ordered);

        return $ordered
            ->map(fn (Category $category) => $this->categoryData($category))
            ->values()
            ->all();
    }

    /**
     * Root cards summarize their visible child branches. The global alphabetical directory
     * instead lists each directly stocked reachable category exactly once, including stocked
     * parents and sport-only categories, just like the public product catalogue.
     *
     * @param  array<int, array<string, mixed>>  $sports
     * @return array{
     *     sports: list<array{id: int, title: string, url: string, image: string, alt: string, category_count: int, children: list<array{title: string, url: string}>}>,
     *     products: list<array{id: int, title: string, url: string, image: string, alt: string, category_count: int, terms: list<array{title: string, url: string}>}>,
     *     directory_count: int,
     *     selected_count: int,
     *     groups: list<array{title: ?string, url: ?string, entries: list<array{title: string, url: string, product_count: int}>}>
     * }
     */
    public function categoryExplorer(array $sports, ?Category $directory = null, string $order = 'recommended', bool $alphabetical = false): array
    {
        // Sidebar/directory only needs navigation metadata; avoid transferring descriptions,
        // SEO JSON and unused media for every descendant in the public category tree.
        $renderCards = $directory === null && ! $alphabetical;
        // Only roots have product card images. Child taxonomy is text-only even
        // on the overview; fetch media for the actual rendered root cards later.
        $categories = Category::query()->storefrontReachable()->ordered()->get(self::EXPLORER_TREE_FIELDS);
        $childrenByParent = $categories->groupBy(fn (Category $category): int => (int) $category->parent_id);
        $counts = $this->directProductCountsForCategoryIds($categories->modelKeys());
        $productCounts = $counts['branches'];
        $directoryCounts = $counts['directory'];
        $branches = [];
        $directoryCount = 0;
        $directoryEntries = [];

        $walk = function (Category $category) use (&$walk, &$branches, &$directoryCount, &$directoryEntries, $alphabetical, $childrenByParent, $productCounts, $directoryCounts): void {
            $id = (int) $category->id;
            // Walk from the actual visible parent tree. A stale closure table must not
            // leak a category under an inactive, hidden or unpublished intermediate parent.
            if ($directoryCounts->get($id, 0) > 0) {
                $directoryCount++;
                if ($alphabetical) $directoryEntries[] = $category;
            }
            $children = $childrenByParent->get($id, collect());
            $visibleChildren = [];
            $entries = [];

            foreach ($children as $child) {
                $walk($child);

                if (isset($branches[$child->id])) {
                    $visibleChildren[] = $child;
                    foreach ($branches[$child->id]['entries'] as $entry) {
                        $entries[] = $entry;
                    }
                }
            }

            if ($entries !== [] || $productCounts->get($id, 0) > 0) {
                $branches[$id] = [
                    'children' => $visibleChildren,
                    'entries' => $entries ?: [$category],
                ];
            }
        };

        $roots = $childrenByParent->get(0, collect());
        $products = [];
        foreach ($roots as $root) $walk($root);
        $productRoots = $roots->filter(fn (Category $root) =>
            $root->category_type !== 'sport' && isset($branches[$root->id]));
        $productMedia = collect();
        if ($renderCards && $productRoots->isNotEmpty()) {
            $productMedia = Category::query()->storefrontReachable()
                ->whereIntegerInRaw('id', $productRoots->pluck('id')->all())
                ->get(array_merge(['id', 'name'], self::CARD_MEDIA_FIELDS))->keyBy('id');
        }
        foreach ($productRoots as $root) {
            $branch = $branches[$root->id];

            $entry = [
                'id' => (int) $root->id,
                'title' => $root->name,
                'url' => route('categories.directory', $root->slug),
                'category_count' => count($branch['entries']),
            ];

            if ($renderCards) {
                $media = $productMedia->get($root->id);
                $entry += [
                    'image' => $media?->thumbnailUrl() ?: asset('images/category-placeholder.svg'),
                    'alt' => $media?->thumbnail_alt ?: $media?->image_alt ?: $root->name,
                    'terms' => array_map(fn (Category $child): array => [
                        'title' => $child->name,
                        'url' => route($branches[$child->id]['children'] ? 'categories.directory' : 'categories.show', $child->slug),
                    ], $branch['children']),
                ];
            }
            $products[] = $entry;
        }

        $sportCards = [];

        foreach ($sports as $sport) {
            $branch = $branches[$sport['id']] ?? null;

            // A selected category may legitimately have no visible products yet.
            if ($branch === null && ! ($sport['allow_empty'] ?? false)) {
                continue;
            }
            $branch ??= ['children' => [], 'entries' => []];

            $entry = [
                'id' => (int) $sport['id'],
                'title' => $sport['title'],
                'url' => route('categories.directory', $sport['slug']),
                'category_count' => count($branch['entries']),
            ];
            if ($renderCards) {
                $entry += [
                    'image' => $sport['image'],
                    'alt' => $sport['alt'],
                    'children' => array_map(fn (Category $child): array => [
                        'title' => $child->name,
                        'url' => route('categories.show', $child->slug),
                    ], $branch['children'] === [] ? [] : $branch['entries']),
                ];
            }
            $sportCards[] = $entry;
        }

        return [
            'sports' => $sportCards,
            'products' => $products,
            'directory_count' => $directoryCount,
            'selected_count' => $alphabetical ? $directoryCount : ($directory ? count($branches[$directory->id]['entries'] ?? []) : 0),
            'groups' => $alphabetical ? $this->alphabeticalGroups($directoryEntries, $directoryCounts)
                : ($directory ? $this->explorerGroups($directory, $branches, $productCounts, $order) : []),
        ];
    }

    /** Text-only full catalogue directory. Numeric initial letters precede A–Z, with other names grouped last. */
    private function alphabeticalGroups(array $entries, Collection $productCounts): array
    {
        $initial = static function (Category $entry): string {
            $name = Str::upper(Str::ascii(trim((string)$entry->name)));
            $first = substr($name,0,1);
            return preg_match('/^[0-9A-Z]$/D',$first) ? $first : '#';
        };

        $ordered = collect($entries)->sort(static function (Category $left, Category $right): int {
            $a=Str::ascii(trim((string)$left->name));
            $b=Str::ascii(trim((string)$right->name));
            return strnatcasecmp($a,$b) ?: strcasecmp((string)$left->name,(string)$right->name) ?: ((int)$left->id <=> (int)$right->id);
        });

        return $ordered->groupBy($initial)
            ->sortKeysUsing(static fn ($a,$b) => ($a==='#' ? 1 : 0) <=> ($b==='#' ? 1 : 0) ?: strcmp((string)$a,(string)$b))
            ->map(static fn (Collection $group,$letter): array => [
                'title'=>(string)$letter, 'url'=>null,
                'entries'=>$group->map(static fn(Category $entry): array=>[
                    'title'=>$entry->name,'url'=>route('categories.show',$entry->slug),'product_count'=>(int)$productCounts->get((int)$entry->id,0),
                ])->values()->all(),
            ])->values()->all();
    }

    /**
     * @param array<int, array{children: list<Category>, entries: list<Category>}> $branches
     * @param Collection<int, int> $productCounts
     * @return list<array{title: ?string, url: ?string, entries: list<array{title: string, url: string, product_count: int}>}>
     */
    private function explorerGroups(Category $directory, array $branches, Collection $productCounts, string $order): array
    {
        $branch = $branches[$directory->id] ?? null;

        if ($branch === null) {
            return [];
        }

        if ($order !== 'recommended') {
            $entries = collect($branch['entries'])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE, $order === 'name-desc');
            $groups = [['title' => null, 'entries' => $entries->values()->all()]];
        } elseif ($branch['children'] === []) {
            $groups = [['title' => null, 'entries' => $branch['entries']]];
        } else {
            $groups = [];

            foreach ($branch['children'] as $child) {
                $childBranch = $branches[$child->id];

                if ($childBranch['children'] === []) {
                    $groups[0] ??= ['title' => null, 'entries' => []];
                    $groups[0]['entries'][] = $child;
                } else {
                    $groups[$child->id] = [
                        'title' => $child->name,
                        'url' => route('categories.directory', $child->slug),
                        'entries' => $childBranch['entries'],
                    ];
                }
            }
        }

        return collect($groups)->values()->map(fn (array $group): array => [
            'title' => $group['title'],
            'url' => $group['url'] ?? null,
            'entries' => array_map(fn (Category $entry): array => [
                'title' => $entry->name,
                'url' => route('categories.show', $entry->slug),
                'product_count' => $productCounts->get($entry->id, 0),
            ], $group['entries']),
        ])->all();
    }

    /** Resolve the exact ordered category picks, regardless of depth or type. Do not expand or auto-fill the list. */
    public function explorerSports(array $configuredIds, bool $withCardMedia): array
    {
        $fields = $withCardMedia
            ? array_merge(self::EXPLORER_TREE_FIELDS, self::CARD_MEDIA_FIELDS)
            : self::EXPLORER_TREE_FIELDS;
        $ids = collect($configuredIds)->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique()->values()->all();
        $byId = collect();
        foreach (array_chunk($ids, 200) as $batch) {
            $byId = $byId->union(Category::query()->storefrontReachable()
                ->whereIn('id', $batch)->get($fields)->keyBy('id'));
        }
        $categories = collect($ids)->map(fn ($id) => $byId->get($id))->filter()->values();

        return $categories->map(function (Category $category) use ($withCardMedia): array {
            $item = ['id' => (int) $category->id, 'title' => $category->name, 'slug' => $category->slug, 'allow_empty' => true];
            if ($withCardMedia) {
                $item += ['image' => $category->thumbnailUrl(), 'alt' => $category->thumbnail_alt ?: $category->image_alt ?: $category->name];
            }
            return $item;
        })->values()->all();
    }

    public function sports(): array
    {
        $categories = $this->topLevelQuery()
            ->where('category_type', 'sport')
            ->get();

        $this->attachProductCounts($categories);

        return $categories
            ->filter(fn (Category $category): bool => (int) ($category->products_count ?? 0) > 0)
            ->map(fn (Category $category) => $this->categoryData($category))
            ->values()
            ->all();
    }

    /** @param array<int, int|string> $ids */
    public function categoriesByIds(array $ids, int $limit = 12): array
    {
        $orderedIds = collect($ids)
            ->map(fn ($id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->take(max(1, $limit))
            ->values();

        if ($orderedIds->isEmpty()) {
            return [];
        }

        $categories = Category::query()
            ->storefrontReachable()
            ->whereIn('id', $orderedIds->all())
            ->get()
            ->keyBy('id');

        $ordered = $orderedIds
            ->map(fn (int $id) => $categories->get($id))
            ->filter();

        $this->attachProductCounts($ordered);

        return $ordered->map(fn (Category $category) => $this->categoryData($category))->values()->all();
    }

    /**
     * Bounded homepage card set. Count distinct published products across their
     * reachable descendants (pivot & legacy FK) in batches rather than per card.
     * Cache identities track the existing catalog facets/product/market revisions.
     */
    public function homepageCards(array $ids, int $limit): array
    {
        $ids = array_values(array_slice(array_unique(array_filter(array_map('intval', $ids))), 0, min(48, $limit)));
        if (! $ids) return [];
        $versions = $this->catalogVersions();
        $key = 'catalog.home-studio.cards.v2.'.\App\Support\MarketContext::current().'.'.$versions['category'].'.'.$versions['product'].'.'.sha1(implode(',', $ids));
        return ProductCatalogCacheService::remember($key, 60, function () use ($ids): array {
            $byId = Category::query()->storefrontReachable()->whereIn('id', $ids)->with('parent:id,name,slug')->get()->keyBy('id');
            $publicTree = $this->homepageChildrenByParent($byId->keys()->map(fn ($id) => (int) $id)->all());
            foreach ($byId->values()->chunk(12) as $batch) {
                $all = [];
                $columns = [];
                foreach ($batch as $category) {
                    $todo = [(int) $category->id];
                    $branch = [];
                    while ($todo) {
                        $id = array_pop($todo);
                        if (isset($branch[$id])) continue;
                        $branch[$id] = true;
                        foreach ($publicTree[$id] ?? [] as $childId) $todo[] = $childId;
                    }
                    // Integer IDs come only from the DB tree; aliases are internal integer IDs.
                    $in = implode(',', array_keys($branch));
                    $columns[] = "COUNT(DISTINCT CASE WHEN a.category_id IN ({$in}) THEN a.product_id END) AS c".(int) $category->id;
                    $all += $branch;
                }
                $scope = array_keys($all);
                $assignments = DB::table('category_product')->whereIntegerInRaw('category_id', $scope)->select('category_id','product_id')
                    ->unionAll(DB::table('products')->whereIntegerInRaw('category_id', $scope)->select('category_id','id AS product_id'))
                    ->unionAll(DB::table('products')->whereIntegerInRaw('subcategory_id', $scope)->select('subcategory_id AS category_id','id AS product_id'));
                $counts = DB::query()->fromSub($assignments, 'a')
                    ->whereIn('a.product_id', $this->productCatalogService->marketQuery()->published()->select('products.id'))
                    ->selectRaw(implode(', ', $columns))->first();
                foreach ($batch as $category) $category->setAttribute('products_count', (int) ($counts->{'c'.$category->id} ?? 0));
            }
            return collect($ids)->map(fn ($id) => $byId->get($id))->filter()
                ->map(fn (Category $category) => $this->categoryData($category))->values()->all();
        });
    }

    /**
     * Walk only actual reachable descendants of the requested homepage cards,
     * not a global taxonomy export. Parent-ID batches avoid query parameter
     * limits and memoize branches already visited by another homepage section.
     *
     * @param list<int> $rootIds
     * @return array<int, list<int>>
     */
    private function homepageChildrenByParent(array $rootIds): array
    {
        $frontier = $rootIds;
        $seen = [];
        $result = [];
        while ($frontier !== []) {
            $unknown = array_values(array_filter($frontier, fn ($id) => !array_key_exists($id, $this->runtimeHomepageChildren)));
            foreach (array_chunk($unknown, 200) as $parents) {
                foreach ($parents as $id) $this->runtimeHomepageChildren[$id] = [];
                $rows = Category::query()->storefrontReachable()->whereIn('parent_id', $parents)->get(['id', 'parent_id']);
                foreach ($rows as $row) {
                    $this->runtimeHomepageChildren[(int) $row->parent_id][] = (int) $row->id;
                }
            }
            $next = [];
            foreach ($frontier as $id) {
                if (isset($seen[$id])) continue;
                $seen[$id] = true;
                $result[$id] = $this->runtimeHomepageChildren[$id] ?? [];
                foreach ($result[$id] as $child) {
                    if (!isset($seen[$child])) $next[$child] = $child;
                }
            }
            $frontier = array_values($next);
        }
        return $result;
    }

    /**
     * Sport chooser metadata is loaded on demand. The full collection link
     * always provides access to all remaining categories and products.
     *
     * @return list<array{title:string,url:string,image:string,product_count:int}>
     */
    public function homepageSportPreview(Category $category): array
    {
        $ids = Category::query()->storefrontReachable()->where('parent_id', $category->id)
            ->ordered()->orderBy('id')->limit(48)->pluck('id')->all();
        return collect($this->homepageCards($ids, 48))->filter(fn ($child) => $child['product_count'] > 0)
            ->map(fn ($child) => array_intersect_key($child, array_flip(['title', 'url', 'image', 'product_count'])))
            ->values()->all();
    }

    /** Cheap collection preview using the exact visibility/subtree and market projection of its live page. */
    public function homepagePreview(Category $category): array
    {
        $query = $this->applyCategoryProductFilter($this->productCatalogService->marketQuery()->published(), $this->categoryIdsForListing($category));
        return $query->with($this->productCatalogService->listingRelations())->orderByDesc('products.is_featured')
            ->orderBy('products.sort_order')->orderBy('products.name')->orderBy('products.id')->limit(8)->get()
            ->map(function (Product $product): array {
                $item = $this->productCatalogService->applySaleCampaignPricing($this->productCatalogService->fromListingModel($product));
                return [
                    'title' => $item['title'],
                    'id' => $item['id'], 'slug' => $item['slug'], 'currency' => $item['currency'],
                    'unit_price' => $item['market_unpriced'] || $item['market_price_incomplete'] ? null : $item['display_unit_price'],
                    'wishlist_url' => route('wishlist.products.update', ['product'=>$item['id']]),
                    'url' => route('products.show', $item['slug']),
                    'image' => $item['image'],
                    'sku' => $item['sku'],
                    'description' => $item['summary'],
                    'price_label' => $item['market_unpriced'] || $item['market_price_incomplete'] ? null : $item['price'],
                ];
            })->all();
    }

    public function filterTags(): array
    {
        return [
            ['slug' => 'sport', 'name' => 'Sports'],
            ['slug' => 'collection', 'name' => 'Collections'],
            ['slug' => 'apparel', 'name' => 'Apparel'],
            ['slug' => 'accessory', 'name' => 'Accessories'],
            ['slug' => 'promotional', 'name' => 'Promotional'],
        ];
    }

    public function categoryData(Category $category): array
    {
        $count = $category->products_count ?? $this->productCount($category);

        return [
            'id' => $category->id,
            'slug' => $category->slug,
            'group' => $category->category_type,
            'parent_name' => $category->parent?->name,
            'parent_slug' => $category->parent?->slug,
            'depth' => (int) ($category->depth ?? ($category->parent_id ? 1 : 0)),
            'is_subcategory' => $category->parent_id !== null,
            'tags' => array_values(array_unique(array_filter([$category->category_type, $category->display_type]))),
            'eyebrow' => $category->eyebrow ?: 'Custom sportswear',
            'title' => $category->name,
            'short_title' => $category->name,
            'description' => $category->short_description ?: $category->description,
            'description_html' => $category->description_html,
            'best_for' => $category->best_for,
            'meta_title' => $category->meta_title,
            'meta_description' => $category->meta_description ?: $category->short_description ?: $category->description,
            'image' => $category->thumbnailUrl(),
            'icon' => $category->iconUrl(),
            'banner' => $category->bannerUrl(),
            'mobile_banner' => $category->bannerUrl(true),
            'alt' => $category->thumbnail_alt ?: $category->image_alt ?: $category->name,
            'banner_alt' => $category->banner_alt ?: $category->name,
            'highlights' => $category->highlights ?? [],
            'link_label' => $category->cta_label ?: 'View Category',
            'product_count' => $count,
            'is_featured' => (bool) $category->is_featured,
            'url' => route('categories.show', $category->slug),
        ];
    }

    public function productsFor(Category $category, array $filters): LengthAwarePaginator
    {
        $versions = empty($filters['attributes']) ? null : $this->catalogVersions();
        $categoryIds = $this->categoryIdsForListing($category, $versions['category'] ?? null);

        $query = $this->applyCategoryProductFilter($this->productCatalogService->marketQuery()->published(), $categoryIds)
            ->select('products.*')
            ->selectSub($this->categoryFeaturedSelect($categoryIds), 'category_featured')
            ->selectSub($this->categorySortSelect($categoryIds), 'category_sort')
            ->with($this->productCatalogService->listingRelations());

        if ($filters['q'] !== '') {
            $needle = $filters['q'];
            $query->where(function (Builder $builder) use ($needle): void {
                $builder->where('products.name', 'like', "%{$needle}%")
                    ->orWhere('products.sku', 'like', "%{$needle}%")
                    ->orWhere('products.brand', 'like', "%{$needle}%")
                    ->orWhere('products.product_type', 'like', "%{$needle}%");
            });
        }

        if ($filters['subcategory'] !== []) {
            // A crafted query string must not be able to use categories outside
            // the current category subtree to change the listing semantics.
            $selected = Category::query()
                ->storefrontReachable()
                ->whereIn('id', array_intersect($filters['subcategory'], $categoryIds))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if ($selected !== []) {
                $this->applyCategoryProductFilter($query, $selected);
            }
        }

        if (($filters['sports'] ?? []) !== []) {
            $this->productCatalogService->applyCategorySelection($query, $filters['sports']);
        }

        $allowedAttributeSlugs = empty($filters['attributes']) ? [] : $this->filterableAttributeSlugsForListing($category, $categoryIds, $versions);
        $this->productCatalogService->applyCommonCatalogFilters($query, $filters, $allowedAttributeSlugs);

        match ($filters['sort']) {
            'price-low' => $this->productCatalogService->applyListingPriceSort($query, 'asc'),
            'price-high' => $this->productCatalogService->applyListingPriceSort($query, 'desc'),
            'name-asc' => $query->orderBy('products.name')->orderByDesc('products.id'),
            'newest' => $query->orderByDesc('products.published_at')->orderByDesc('products.id'),
            'rating-high' => $query->orderByDesc('products.rating_average')->orderByDesc('products.reviews_count')->orderBy('products.name'),
            'best-selling' => $query->orderByDesc('products.recent_orders_count')->orderByDesc('products.is_featured')->orderBy('products.name'),
            default => $query
                ->orderByDesc('category_featured')
                ->orderByRaw('COALESCE(category_sort, products.sort_order, 999999) ASC')
                ->orderByDesc('products.is_featured')
                ->orderBy('products.sort_order')
                ->orderBy('products.name'),
        };

        $perPage = max(1, min((int) config('catalog.category_page_size', 24), 60));
        $paginator = $query->paginate($perPage)->withQueryString();
        $paginator->through(fn (Product $product): array => $this->productCatalogService->applySaleCampaignPricing($this->productCatalogService->fromListingModel($product)));

        return $paginator;
    }

    public function filterOptions(Category $category): array
    {
        $versions = $this->catalogVersions();
        $categoryIds = $this->categoryIdsForListing($category, $versions['category']);
        $cacheVersion = $versions['category'];
        // Product and personalization-template updates bump the product cache version.
        // Include it so field labels/counts refresh immediately after admin changes.
        $productCacheVersion = $versions['product'];
        $cacheKey = 'catalog.category-facets.master-color-visible-v2.'.\App\Support\MarketContext::current().'.'.$category->id.'.'.$cacheVersion.'.'.$productCacheVersion;

        return ProductCatalogCacheService::remember($cacheKey, config('catalog.facets_cache_seconds', 300), function () use ($category, $categoryIds): array {
            $this->attachProductCounts($category->children);
            $childCategories = $category->children->map(fn (Category $child) => [
                'id' => $child->id,
                'label' => $child->name,
                'slug' => $child->slug,
                'count' => (int) ($child->products_count ?? 0),
            ])->filter(fn (array $child) => $child['count'] > 0)->values()->all();

            $listing = $this->productListingSubquery($categoryIds);

            $valueCounts = DB::table('attribute_value_product as avp')
                ->joinSub($listing, 'category_listing', fn ($join) => $join->on('category_listing.product_id', '=', 'avp.product_id'))
                ->join('attribute_values as av', 'av.id', '=', 'avp.attribute_value_id')
                ->join('products as p', 'p.id', '=', 'avp.product_id')
                ->whereNull('p.deleted_at')
                ->where('p.status', 'active')
                ->where('p.is_active', true)
                ->where(function ($query): void {
                    $query->whereNull('p.published_at')->orWhere('p.published_at', '<=', now());
                })
                ->where('av.is_active', true)
                ->selectRaw('avp.attribute_value_id, COUNT(DISTINCT p.id) AS aggregate')
                ->groupBy('avp.attribute_value_id')
                ->pluck('aggregate', 'avp.attribute_value_id');

            $configuredAttributes = $category->filters
                ->filter(fn (CatalogAttribute $attribute) => $attribute->is_active && $attribute->is_filterable)
                ->reject(function (CatalogAttribute $attribute): bool {
                    $slug = (string) $attribute->slug;
                    $label = Str::lower($attribute->name.' '.$slug);

                    return in_array($slug, ['production-time', 'shipping-time', 'free-shipping', 'free-setup', 'brand', 'color', 'size'], true)
                        || Str::contains($label, ['color', 'colour', 'fabric', 'material', 'metarial', 'meterial']);
                })
                ->values();

            $configuredAttributeIds = $configuredAttributes
                ->pluck('id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $attributeValueIds = $valueCounts->keys()
                ->map(fn ($id): int => (int) $id)
                ->filter(fn (int $id): bool => $id > 0)
                ->all();

            $attributeIdsWithProducts = $attributeValueIds === []
                ? collect()
                : DB::table('attribute_values as av')
                    ->join('attributes as a', 'a.id', '=', 'av.attribute_id')
                    ->whereIn('av.id', $attributeValueIds)
                    ->where('a.is_active', true)
                    ->where('a.is_filterable', true)
                    ->whereNull('a.deleted_at')
                    ->orderBy('a.sort_order')
                    ->orderBy('a.name')
                    ->pluck('av.attribute_id')
                    ->map(fn ($id): int => (int) $id)
                    ->unique()
                    ->values();

            $autoAttributes = CatalogAttribute::query()
                ->whereIn('id', $attributeIdsWithProducts->diff($configuredAttributeIds)->all())
                ->where('is_active', true)
                ->where('is_filterable', true)
                ->with('values')
                ->ordered()
                ->get();

            $attributes = $configuredAttributes
                ->concat($autoAttributes)
                ->unique('id')
                ->map(function (CatalogAttribute $attribute) use ($valueCounts): array {
                    $values = $attribute->values
                        ->where('is_active', true)
                        ->map(function ($value) use ($valueCounts): array {
                            return [
                                'id' => $value->id,
                                'label' => $value->label,
                                'slug' => $value->slug,
                                'color_hex' => $value->color_hex,
                                'image' => $value->publicImageUrl(),
                                'count' => (int) ($valueCounts[$value->id] ?? 0),
                            ];
                        })
                        ->filter(fn (array $value) => $value['count'] > 0)
                        ->values()
                        ->all();

                    return [
                        'id' => $attribute->id,
                        'name' => $attribute->pivot?->label ?: $attribute->name,
                        'slug' => $attribute->slug,
                        'display_type' => $attribute->display_type,
                        'is_expanded' => (bool) ($attribute->pivot?->is_expanded ?? true),
                        'values' => $values,
                    ];
                })
                ->filter(fn (array $attribute) => $attribute['values'] !== [])
                ->values()
                ->all();

            $baseQuery = $this->applyCategoryProductFilter($this->productCatalogService->marketQuery()->published(), $categoryIds);
            $shared = $this->productCatalogService->commonFilterOptions(clone $baseQuery);

            if ($category->filter_product_types !== null) {
                $enabledProductTypes = collect($category->filter_product_types)
                    ->map(fn ($value): string => trim((string) $value))
                    ->filter()
                    ->unique()
                    ->values()
                    ->all();

                $shared['product_types'] = collect($shared['product_types'] ?? [])
                    ->filter(fn (array $option): bool => in_array((string) ($option['value'] ?? ''), $enabledProductTypes, true))
                    ->values()
                    ->all();
            }

            $sharedAttributes = collect($shared['attributes'] ?? [])
                ->concat($attributes)
                ->unique('slug')
                ->values()
                ->all();

            $sports = $category->category_type === 'sport'
                ? []
                : $this->productCatalogService->sportFilterOptions(clone $baseQuery);

            return array_merge($shared, [
                'subcategories' => $childCategories,
                'sports' => count($sports) > 1 ? $sports : [],
                'attributes' => $sharedAttributes,
            ]);
        });
    }

    public function relatedCategories(Category $category, int $limit = 6): array
    {
        $query = Category::query()
            ->storefrontReachable()
            ->where('id', '!=', $category->id)
            ->withCount('products');

        if ($category->parent_id) {
            $query->where('parent_id', $category->parent_id);
        } else {
            $query->whereNull('parent_id');
        }

        $categories = $query->ordered()->limit($limit)->get();
        $this->attachProductCounts($categories);

        return $categories->map(fn (Category $item) => $this->categoryData($item))->all();
    }

    public function breadcrumbs(Category $category): Collection
    {
        return $this->treeService->breadcrumbs($category);
    }

    private function topLevelQuery(): Builder
    {
        return Category::query()
            ->storefrontReachable()
            ->whereNull('parent_id')
            ->ordered();
    }

    /** @return array<int> */
    private function categoryIdsForListing(Category $category, ?int $cacheVersion = null): array
    {
        $categoryId = (int) $category->id;
        $cacheVersion ??= app(ProductCatalogCacheService::class)->categoryVersion();
        $this->refreshCategoryGeneration($cacheVersion);
        $cacheKey = 'catalog.category-listing-ids.visible-v2.'.$categoryId.'.'.$cacheVersion;

        if (isset($this->runtimeListingCategoryIds[$categoryId])) {
            return $this->runtimeListingCategoryIds[$categoryId];
        }

        $ttl = max(60, (int) config('catalog.category_cache_seconds', 1800));

        return $this->runtimeListingCategoryIds[$categoryId] = ProductCatalogCacheService::remember($cacheKey, $ttl, function () use ($categoryId, $cacheVersion): array {
            // Walk the current public parent tree once. Access does not depend on
            // closure rows having been rebuilt after an import or reparenting;
            // a hidden parent is never a bridge to another product branch.
            return $this->descendantIdsFromParentTree($categoryId, $cacheVersion);
        });
    }

    /** Collect storefront-reachable descendants through their current parents.
     *  @return array<int>
     */
    private function descendantIdsFromParentTree(int $categoryId, int $cacheVersion): array
    {
        $byParent = $this->categoryParentRows($cacheVersion)
            ->groupBy(fn (array $category): int => (int) ($category['parent_id'] ?? 0));

        $ids = [];
        $visited = [];

        $walk = function (int $id) use (&$walk, &$ids, &$visited, $byParent): void {
            if (isset($visited[$id])) {
                return;
            }

            $visited[$id] = true;
            $ids[] = $id;

            foreach (($byParent->get($id) ?? collect()) as $child) {
                $walk((int) $child['id']);
            }
        };

        $walk($categoryId);

        return $ids;
    }

    /** @return Collection<int, array{id:int,parent_id:int|null}> */
    private function categoryParentRows(int $cacheVersion): Collection
    {
        if ($this->runtimeCategoryParentRows !== null) {
            return $this->runtimeCategoryParentRows;
        }

        $cacheKey = 'catalog.category-parent-rows.visible-v2.'.$cacheVersion;
        $ttl = max(60, (int) config('catalog.category_cache_seconds', 1800));

        $rows = ProductCatalogCacheService::remember($cacheKey, $ttl, fn (): array => Category::query()
            ->storefrontReachable()
            ->get(['id', 'parent_id'])
            ->map(fn (Category $category): array => [
                'id' => (int) $category->id,
                'parent_id' => $category->parent_id === null ? null : (int) $category->parent_id,
            ])
            ->all());

        return $this->runtimeCategoryParentRows = collect($rows);
    }


    /**
     * Count published products directly assigned to each supplied category in
     * one query. The pivot is the current source of truth; legacy category_id
     * and subcategory_id fields remain as a safe compatibility fallback.
     *
     * @param  array<int>  $categoryIds
     * @return array{branches: Collection<int,int>, directory: Collection<int,int>}
     */
    private function directProductCountsForCategoryIds(array $categoryIds): array
    {
        $categoryIds = $this->normalizeCategoryIds($categoryIds);

        if ($categoryIds === []) {
            return ['branches'=>collect(),'directory'=>collect()];
        }

        $pivotAssignments = DB::table('category_product as cp')
            ->join('products as p', 'p.id', '=', 'cp.product_id')
            ->whereIn('cp.product_id', $this->productCatalogService->marketQuery()->select('products.id'))
            ->whereIntegerInRaw('cp.category_id', $categoryIds)
            ->whereNull('p.deleted_at')
            ->where('p.status', 'active')
            ->where('p.is_active', true)
            ->where(function ($query): void {
                $query->whereNull('p.published_at')->orWhere('p.published_at', '<=', now());
            })
            ->selectRaw('cp.category_id AS category_id, cp.product_id AS product_id, 1 AS actual_assignment');

        // The pivot is the real explicit assignment. A modern product's legacy category_id
        // is its compatibility root and must not manufacture a directory entry. When
        // there are no pivot rows, the legacy subcategory (or category) is authoritative.
        // Keep the original union count for overview and scoped directory branch semantics.
        $noPivot = 'NOT EXISTS (SELECT 1 FROM category_product AS directory_assignment WHERE directory_assignment.product_id = p.id)';
        $legacyCategoryAssignments = DB::table('products as p')
            ->whereIn('p.id', $this->productCatalogService->marketQuery()->select('products.id'))
            ->whereIntegerInRaw('p.category_id', $categoryIds)
            ->whereNull('p.deleted_at')
            ->where('p.status', 'active')
            ->where('p.is_active', true)
            ->where(function ($query): void {
                $query->whereNull('p.published_at')->orWhere('p.published_at', '<=', now());
            })
            ->selectRaw('p.category_id AS category_id, p.id AS product_id, CASE WHEN p.subcategory_id IS NULL AND '.$noPivot.' THEN 1 ELSE 0 END AS actual_assignment');

        $legacySubcategoryAssignments = DB::table('products as p')
            ->whereIn('p.id', $this->productCatalogService->marketQuery()->select('products.id'))
            ->whereIntegerInRaw('p.subcategory_id', $categoryIds)
            ->whereNull('p.deleted_at')
            ->where('p.status', 'active')
            ->where('p.is_active', true)
            ->where(function ($query): void {
                $query->whereNull('p.published_at')->orWhere('p.published_at', '<=', now());
            })
            ->selectRaw('p.subcategory_id AS category_id, p.id AS product_id, CASE WHEN '.$noPivot.' THEN 1 ELSE 0 END AS actual_assignment');

        $assignments = $pivotAssignments
            ->unionAll($legacyCategoryAssignments)
            ->unionAll($legacySubcategoryAssignments);

        $counts=DB::query()
            ->fromSub($assignments, 'category_product_assignments')
            ->selectRaw('category_id, COUNT(DISTINCT product_id) AS aggregate, COUNT(DISTINCT CASE WHEN actual_assignment = 1 THEN product_id ELSE NULL END) AS directory_aggregate')
            ->groupBy('category_id')->get();

        return [
            'branches'=>$counts->mapWithKeys(fn ($row): array=>[(int)$row->category_id=>(int)$row->aggregate]),
            'directory'=>$counts->mapWithKeys(fn ($row): array=>[(int)$row->category_id=>(int)$row->directory_aggregate]),
        ];
    }

    private function productCount(Category $category): int
    {
        $versions = $this->catalogVersions();
        $cacheVersion = $versions['category'];
        $productVersion = $versions['product'];
        $cacheKey = 'catalog.category-product-count.visible-v2.'.\App\Support\MarketContext::current().'.'.$category->id.'.'.$cacheVersion.'.'.$productVersion;
        $ttl = max(60, (int) config('catalog.category_cache_seconds', 1800));

        return $this->runtimeProductCounts[$cacheKey] ??= (int) ProductCatalogCacheService::remember($cacheKey, $ttl, fn (): int => $this->applyCategoryProductFilter(
            $this->productCatalogService->marketQuery()->published(),
            $this->categoryIdsForListing($category)
        )->count());
    }

    /** @param Collection<int, Category> $categories */
    private function attachProductCounts(Collection $categories): void
    {
        foreach ($categories as $category) {
            $category->setAttribute('products_count', $this->productCount($category));
        }
    }

    /** @param array<int> $categoryIds */
    private function filterableAttributeSlugsForListing(Category $category, array $categoryIds, array $versions): array
    {
        $cacheKey = 'catalog.category-filterable-slugs.visible-v2.'.\App\Support\MarketContext::current().'.'.$category->id.'.'.$versions['category'].'.'.$versions['product'];
        $ttl = max(60, (int) config('catalog.facets_cache_seconds', 300));

        return ProductCatalogCacheService::remember($cacheKey, $ttl, function () use ($category, $categoryIds): array {
            $configured = $category->filters
                ->filter(fn (CatalogAttribute $attribute): bool => $attribute->is_active && $attribute->is_filterable)
                ->pluck('slug');

            $listing = $this->productListingSubquery($categoryIds);

            $dynamic = DB::table('attributes as a')
                ->join('attribute_values as av', 'av.attribute_id', '=', 'a.id')
                ->join('attribute_value_product as avp', 'avp.attribute_value_id', '=', 'av.id')
                ->joinSub($listing, 'category_listing', fn ($join) => $join->on('category_listing.product_id', '=', 'avp.product_id'))
                ->join('products as p', 'p.id', '=', 'avp.product_id')
                ->whereNull('p.deleted_at')
                ->where('p.status', 'active')
                ->where('p.is_active', true)
                ->where(function ($query): void {
                    $query->whereNull('p.published_at')->orWhere('p.published_at', '<=', now());
                })
                ->where('a.is_active', true)
                ->where('a.is_filterable', true)
                ->whereNull('a.deleted_at')
                ->where('av.is_active', true)
                ->pluck('a.slug');

            return $configured
                ->merge($dynamic)
                ->map(fn ($slug): string => (string) $slug)
                ->filter()
                ->unique()
                ->values()
                ->all();
        });
    }

    /** @param array<int> $categoryIds */
    private function productListingSubquery(array $categoryIds)
    {
        $categoryIds = collect($categoryIds)
            ->map(fn ($id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        $pivotListing = DB::table('category_product')
            ->selectRaw('product_id, MAX(CASE WHEN is_featured THEN 1 ELSE 0 END) AS category_featured, MIN(sort_order) AS category_sort')
            ->whereIn('category_id', $categoryIds)
            ->groupBy('product_id');

        $legacyListing = DB::table('products')
            ->selectRaw('id AS product_id, 0 AS category_featured, COALESCE(sort_order, 999999) AS category_sort')
            ->where(function ($query) use ($categoryIds): void {
                $query->whereIn('category_id', $categoryIds)
                    ->orWhereIn('subcategory_id', $categoryIds);
            });

        return DB::query()
            ->fromSub($pivotListing->unionAll($legacyListing), 'category_listing_source')
            ->whereIn('product_id', $this->productCatalogService->marketQuery()->select('products.id'))
            ->selectRaw('product_id, MAX(category_featured) AS category_featured, MIN(category_sort) AS category_sort')
            ->groupBy('product_id');
    }

    /** @param array<int> $categoryIds */
    private function categoryFeaturedSelect(array $categoryIds)
    {
        $categoryIds = $this->normalizeCategoryIds($categoryIds);

        return DB::table('category_product')
            ->selectRaw('COALESCE(MAX(CASE WHEN is_featured THEN 1 ELSE 0 END), 0)')
            ->whereColumn('category_product.product_id', 'products.id')
            ->whereIn('category_product.category_id', $categoryIds);
    }

    /** @param array<int> $categoryIds */
    private function categorySortSelect(array $categoryIds)
    {
        $categoryIds = $this->normalizeCategoryIds($categoryIds);

        return DB::table('category_product')
            ->selectRaw('MIN(category_product.sort_order)')
            ->whereColumn('category_product.product_id', 'products.id')
            ->whereIn('category_product.category_id', $categoryIds);
    }

    /** @param array<int> $categoryIds */
    private function applyCategoryProductFilter(Builder $query, array $categoryIds): Builder
    {
        $categoryIds = $this->normalizeCategoryIds($categoryIds);

        if ($categoryIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $builder) use ($categoryIds): void {
            $builder->whereHas('categories', fn (Builder $categoryQuery) => $categoryQuery->whereIn('categories.id', $categoryIds))
                ->orWhereIn('products.category_id', $categoryIds)
                ->orWhereIn('products.subcategory_id', $categoryIds);
        });
    }

    /**
     * @param  array<int>  $categoryIds
     * @return array<int>
     */
    private function normalizeCategoryIds(array $categoryIds): array
    {
        return collect($categoryIds)
            ->map(fn ($id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();
    }
}
