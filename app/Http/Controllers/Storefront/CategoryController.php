<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\CategoryFilterRequest;
use App\Models\UrlRedirect;
use App\Services\Catalog\CategoryContentService;
use App\Services\Promotions\SaleBannerService;
use App\Services\Promotions\SaleCampaignService;
use App\Services\Storefront\CategoryCatalogService;
use App\Services\Storefront\ShopBySportService;
use App\Support\PromotionBannerPlacement;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function __construct(
        private readonly CategoryCatalogService $catalog,
        private readonly CategoryContentService $content,
        private readonly SaleBannerService $saleBanners,
        private readonly SaleCampaignService $saleCampaigns,
        private readonly ShopBySportService $shopBySport,
    ) {}

    public function index(Request $request): View
    {
        // Dedicated text-only mode on the existing categories path, not a product-grid anchor
        // or a reserved slug that could collide with a merchant's real category.
        if ($request->query('view') === 'directory') {
            $url=route('categories.index',['view'=>'directory']);
            return view('storefront.categories.az-directory',[
                'explorer'=>$this->catalog->categoryExplorer($this->shopBySport->explorerCategories(false), alphabetical:true),
                'seo'=>[
                    'title'=>'All Categories A–Z | '.config('storefront.name'),
                    'description'=>'Browse every stocked catalogue category alphabetically.',
                    'canonical'=>$url,
                ],
                'structuredData'=>[[
                    '@context'=>'https://schema.org','@type'=>'CollectionPage',
                    'name'=>'All Categories A–Z','url'=>$url,
                ]],
            ]);
        }

        $sports = $this->shopBySport->explorerCategories(true);

        return view('storefront.categories.index', [
            'explorer' => $this->catalog->categoryExplorer($sports),
            'seo' => [
                'title' => 'Custom Sportswear Categories | Jerseys, Uniforms, Apparel & Gear',
                'description' => 'Browse custom products through a structured category hierarchy for sports, apparel, accessories, events, and promotional needs.',
                'canonical' => route('categories.index'),
            ],
            'structuredData' => [[
                '@context' => 'https://schema.org', '@type' => 'CollectionPage',
                'name' => 'Shop Custom Sportswear by Category', 'url' => route('categories.index'),
            ]],
        ]);
    }

    public function directory(Request $request, string $slug): View
    {
        $category = $this->catalog->findBySlug($slug, withPageDetails: false);
        abort_unless($category, 404);

        $order = $request->validate(['order' => ['nullable', 'in:recommended,name-asc,name-desc']])['order']
            ?? 'recommended';
        $url = route('categories.directory', $category->slug);
        $description = $category->short_description ?: $category->description;

        return view('storefront.categories.directory', [
            'explorer' => $this->catalog->categoryExplorer($this->shopBySport->explorerCategories(false), $category, $order),
            'category' => $category,
            'breadcrumbs' => $this->catalog->breadcrumbs($category),
            'order' => $order,
            'seo' => [
                'title' => $category->name.' Categories | '.config('storefront.name'),
                'description' => $category->meta_description ?: $description,
                'canonical' => $url,
                'robots' => $order !== 'recommended' || ! $category->robots_index
                    ? 'noindex, follow'
                    : ($category->robots_follow ? 'index, follow' : 'index, nofollow'),
                'og_image' => $category->ogImageUrl(),
            ],
            'structuredData' => [[
                '@context' => 'https://schema.org',
                '@type' => 'CollectionPage',
                'name' => $category->name.' Categories',
                'url' => $url,
            ]],
        ]);
    }

    public function show(CategoryFilterRequest $request, string $slug): View|RedirectResponse
    {
        $resultsOnly = $request->header('X-Storefront-Partial') === 'product-results';
        $category = $this->catalog->findBySlug($slug, withPageDetails: ! $resultsOnly);
        if (! $category) {
            $redirect = UrlRedirect::query()->where('old_path', '/category/'.$slug)->where('is_active', true)->first();
            abort_unless($redirect, 404);
            return redirect($redirect->new_path, $redirect->status_code);
        }

        $filters = $request->filters();
        if ($category->filter_product_types !== null) {
            $enabledProductTypes = collect($category->filter_product_types)
                ->map(fn ($value): string => trim((string) $value))
                ->filter()
                ->unique()
                ->values()
                ->all();
            $filters['product_types'] = array_values(array_intersect(
                $filters['product_types'] ?? [],
                $enabledProductTypes,
            ));
        }
        if (! $request->filled('sort')) {
            $filters['sort'] = $category->default_product_sort ?: 'featured';
        }
        $products = $this->catalog->productsFor($category, $filters);

        $categoryTopBanner = $this->saleBanners->resolvePageSlot(
            $this->saleCampaigns->bannerCandidates(PromotionBannerPlacement::CATEGORY_TOP, (int) $category->id),
            PromotionBannerPlacement::CATEGORY_TOP
        );

        if ($resultsOnly) {
            return view('storefront.categories._product-results', [
                'catalogPartialState' => true,
                'catalogKind' => 'category',
                'catalogClearUrl' => route('categories.show', $category->slug),
                'resultCount' => $products->total(),
                'activeFilterCount' => $this->activeFilterCount($filters),
                'filters' => $filters,
                'products' => $products,
                'category' => ['url' => route('categories.show', $category->slug)],
                'categoryTopBanner' => $categoryTopBanner,
            ]);
        }

        $categoryData = $this->catalog->categoryData($category);
        $breadcrumbs = $this->catalog->breadcrumbs($category);
        $defaultSort = $category->default_product_sort ?: 'featured';
        $activeFilterCount = $this->activeFilterCount($filters);
        $hasFilters = $filters['q'] !== ''
            || $filters['subcategory'] !== []
            || $filters['sports'] !== []
            || $filters['product_types'] !== []
            || $filters['colors'] !== []
            || $filters['materials'] !== []
            || $filters['artwork_methods'] !== []
            || $filters['attributes'] !== []
            || $filters['min_price'] !== null
            || $filters['max_price'] !== null
            || $filters['moq'] !== []
            || $filters['customization'] !== []
            || $filters['min_rating'] !== null
            || $filters['sort'] !== $defaultSort;
        $schemas = [[
            '@context' => 'https://schema.org', '@type' => 'BreadcrumbList',
            'itemListElement' => $breadcrumbs->values()->map(fn ($item, $index) => [
                '@type' => 'ListItem', 'position' => $index + 1, 'name' => $item->name,
                'item' => route('categories.show', $item->slug),
            ])->all(),
        ]];
        if ($category->faqs->where('is_active', true)->isNotEmpty() && ! $hasFilters) {
            $schemas[] = [
                '@context' => 'https://schema.org', '@type' => 'FAQPage',
                'mainEntity' => $category->faqs->where('is_active', true)->map(fn ($faq) => [
                    '@type' => 'Question', 'name' => $faq->question,
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => strip_tags($faq->answer_html)],
                ])->values()->all(),
            ];
        }
        if (! $hasFilters && ($localSchema = \App\Support\MarketPriceSchema::safe($category->schema_json, \App\Support\MarketContext::current()))) {
            $schemas[] = $localSchema;
        }

        return view('storefront.categories.show', [
            'categoryModel' => $category,
            'category' => $categoryData,
            'breadcrumbs' => $breadcrumbs,
            'products' => $products,
            'filters' => $filters,
            'filterOptions' => $this->catalog->filterOptions($category),
            'activeFilterCount' => $activeFilterCount,
            'sports' => $this->shopBySport->categories(),
            'contentBlocks' => $this->content->resolve($category),
            'hasFilters' => $hasFilters,
            'categoryTopBanner' => $categoryTopBanner,
            'seo' => [
                'title' => ($category->meta_title ?: $category->name).' | '.config('storefront.name'),
                'description' => $category->meta_description ?: $category->short_description ?: $category->description,
                'canonical' => $category->canonical_url ?: route('categories.show', $category->slug),
                'robots' => $hasFilters || ! $category->robots_index ? 'noindex, follow' : ($category->robots_follow ? 'index, follow' : 'index, nofollow'),
                'og_title' => $category->og_title ?: $category->name,
                'og_description' => $category->og_description ?: $category->meta_description,
                'og_image' => $category->ogImageUrl(),
            ],
            'structuredData' => $schemas,
        ]);
    }

    /** @param array<string, mixed> $filters */
    private function activeFilterCount(array $filters): int
    {
        $count = filled($filters['q'] ?? null) ? 1 : 0;

        foreach (['subcategory', 'sports', 'product_types', 'colors', 'materials', 'artwork_methods', 'moq', 'customization'] as $key) {
            $count += count((array) ($filters[$key] ?? []));
        }

        foreach ((array) ($filters['attributes'] ?? []) as $values) {
            $count += count((array) $values);
        }

        $count += ($filters['min_price'] ?? null) !== null ? 1 : 0;
        $count += ($filters['max_price'] ?? null) !== null ? 1 : 0;
        $count += ($filters['min_rating'] ?? null) !== null ? 1 : 0;

        return $count;
    }
}
