<x-layouts.storefront :seo="$seo" :structured-data="$structuredData">
    @php
        $showsProducts = $products->total() > 0
            || ! in_array($categoryModel->page_template, ['quote_only', 'content_landing', 'navigation_only'], true);

        $categoryBannerColor = $categoryModel->banner_color;
        // Only explicit, valid per-category choices override the theme. Legacy
        // and cleared values keep the existing desktop and mobile defaults.
        $bannerTextStyles = [];
        foreach (['heading', 'description', 'breadcrumb'] as $part) {
            $color = $categoryModel->getAttribute("banner_{$part}_color");
            if (is_string($color) && preg_match('/\A#[0-9a-f]{6}\z/i', $color)) {
                $bannerTextStyles[$part] = "--np-category-banner-{$part}: {$color};";
            }
        }
        $uploadedCategoryBanner = $categoryModel->uploadedBannerUrl();
        $uploadedMobileBanner = $categoryModel->uploadedBannerUrl(true);

        if (filled($uploadedCategoryBanner)) {
            $categoryBannerImage = $uploadedCategoryBanner;
            $categoryMobileBanner = $uploadedMobileBanner ?: $uploadedCategoryBanner;
        } elseif (filled($categoryBannerColor)) {
            // A selected banner color is a deliberate color-only choice when no
            // desktop banner image has been uploaded.
            $categoryBannerImage = null;
            $categoryMobileBanner = null;
        } else {
            // Preserve the existing category-thumbnail fallback for categories
            // that have not configured the new banner controls yet.
            $categoryBannerImage = $category['banner'];
            $categoryMobileBanner = $category['mobile_banner'];
        }
        // A clean, local contrast aid is for default copy only. Explicit
        // editorial text colors keep their authored appearance.
        $hasBannerContrastSurface = filled($categoryBannerImage) || filled($categoryBannerColor);
        $defaultBannerContrast = $hasBannerContrastSurface && $bannerTextStyles === [];
        $partialBannerContrast = $hasBannerContrastSurface && $bannerTextStyles !== [];
    @endphp

    <div class="np-category-typography np-category-detail-page">
    <section
        class="np-category-hero relative isolate overflow-hidden text-white {{ filled($categoryBannerImage) ? '' : 'bg-brand-dark' }}"
        @if(blank($categoryBannerImage) && filled($categoryBannerColor)) data-banner-color-only @endif
        @if($categoryModel->banner_mobile_shade === 'off') data-banner-mobile-shade="off" @endif
        @if(blank($categoryBannerImage) && filled($categoryBannerColor)) style="background-color: {{ $categoryBannerColor }};" @endif
    >
        @if(filled($categoryBannerImage))
            <div class="absolute inset-0 -z-20" data-feature-image-loader>
                <picture class="block h-full w-full">
                    @if(filled($categoryMobileBanner))
                        <source media="(max-width:640px)" srcset="{{ $categoryMobileBanner }}">
                    @endif
                    <img
                        src="{{ $categoryBannerImage }}"
                        alt="{{ $category['banner_alt'] }}"
                        class="absolute inset-0 h-full w-full object-cover"
                        data-feature-image
                        loading="eager"
                        decoding="async"
                        fetchpriority="high"
                    >
                </picture>
                <span class="np-product-card-image-loader" aria-hidden="true"></span>
            </div>
        @endif

        @if(filled($categoryBannerImage))
            <div class="np-category-hero__shade absolute inset-0 -z-10" aria-hidden="true"></div>
        @endif

        <div class="np-category-hero__inner site-container py-12 sm:py-16" @if($bannerTextStyles) style="{{ implode(' ', $bannerTextStyles) }}" @endif>
            <nav aria-label="Breadcrumb" @isset($bannerTextStyles['breadcrumb']) data-banner-breadcrumb-color @endisset class="np-category-hero__breadcrumb flex flex-wrap gap-2 text-xs font-bold text-blue-100{{ $hasBannerContrastSurface && ! isset($bannerTextStyles['breadcrumb']) ? ' np-category-banner-contrast-text' : '' }}">
                <a href="{{ route('home') }}">Home</a>
                <span class="np-category-hero__breadcrumb-divider">/</span>
                <a href="{{ route('categories.index') }}">Categories</a>
                @foreach($breadcrumbs as $crumb)
                    @if($loop->last)
                        <span class="np-category-hero__breadcrumb-divider">/</span>
                        <span class="np-category-hero__breadcrumb-current text-white" aria-current="page" title="{{ $crumb->name }}">{{ $crumb->name }}</span>
                    @else
                        <span class="np-category-hero__breadcrumb-intermediate">/</span>
                        <a class="np-category-hero__breadcrumb-intermediate" href="{{ route('categories.show', $crumb->slug) }}">{{ $crumb->name }}</a>
                    @endif
                @endforeach
            </nav>

            <div class="np-category-hero__content mt-8 max-w-3xl{{ $defaultBannerContrast ? ' np-category-banner-contrast' : '' }}">
                <h1 class="np-category-hero__title nps-type-h1{{ $partialBannerContrast && ! isset($bannerTextStyles['heading']) ? ' np-category-banner-contrast-text' : '' }}">{{ $category['title'] }}</h1>
                <p class="np-category-hero__description np-category-lead mt-5{{ $partialBannerContrast && ! isset($bannerTextStyles['description']) ? ' np-category-banner-contrast-text' : '' }}">{{ html_entity_decode((string) ($category['description'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8') }}</p>
                <div class="np-category-hero__actions mt-7 flex flex-wrap gap-3">
                    @if($showsProducts)
                        <a href="#category-products" class="btn btn-primary np-category-action">Shop products</a>
                    @else
                        <a href="{{ route('quote.request') }}" class="btn btn-primary np-category-action">Request a category quote</a>
                    @endif
                    <a href="{{ route('quote.request') }}" class="btn btn-white np-category-action">Request Bulk Quote</a>
                </div>
            </div>
        </div>
    </section>

    @if($categoryModel->children->isNotEmpty())
        <section class="site-container py-10">
            <div class="flex items-end justify-between">
                <div>
                    <p class="np-category-eyebrow">Browse deeper</p>
                    <h2 class="mt-2 nps-type-h2 np-category-section-title">Shop by category</h2>
                </div>
            </div>

            <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach($categoryModel->children as $child)
                    <a href="{{ route('categories.show', $child->slug) }}" class="np-category-child-card np-square-card group overflow-hidden border border-slate-200 bg-white shadow-card">
                        <div class="np-category-square-media relative overflow-hidden" data-card-image-loader>
                            <img
                                src="{{ $child->thumbnailUrl() }}"
                                alt="{{ $child->thumbnail_alt ?: $child->name }}"
                                class="np-category-square-image transition duration-300 group-hover:scale-105" data-card-image
                                loading="lazy" decoding="async"
                                width="800"
                                height="800"
                            >
                        </div>
                        <div class="p-4">
                            <strong class="np-category-child-title">{{ $child->name }}</strong>
                            <p class="np-category-child-description mt-1">{{ $child->products_count }} products</p>
                        </div>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if($showsProducts)
        <section id="category-products" class="scroll-mt-32 bg-slate-50 py-10 sm:py-14">
            <div class="site-container np-products-catalog-container" data-catalog-filters="{{ json_encode($filters, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) }}" data-catalog-has-query="{{ request()->query() ? '1' : '0' }}" x-data="catalogFilterDrawer()" @resize.window="if (window.innerWidth >= 1024) filtersOpen = false">
                <div class="mb-5 flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                    <div>
                        <h2 class="nps-type-h2 np-category-section-title">Shop {{ $category['short_title'] }}</h2>
                    </div>

                    <button type="button" class="btn btn-outline np-filter-mobile-open w-full sm:w-auto lg:hidden" x-on:click="filtersOpen=true" :aria-expanded="filtersOpen" aria-controls="category-filter-drawer">
                        <span>Filters</span>
                        <span class="contents" data-catalog-state-target="mobile-count">@include('storefront.products._catalog-mobile-count')</span>
                    </button>
                </div>

                <div class="np-catalog-active-bar np-catalog-active-bar--plain mb-5">
                    <div class="np-catalog-active-summary" data-catalog-state-target="summary" aria-live="polite">
                    @include('storefront.products._catalog-summary', [
                        'catalogKind' => 'category',
                        'resultCount' => $products->total(),
                        'catalogClearUrl' => $category['url'],
                    ])
                </div>

                    <div class="np-catalog-sort">
                        <label for="category-sort">Sort by</label>
                        <select
                            id="category-sort"
                            name="sort"
                            data-product-sort
                            data-default-sort="{{ $categoryModel->default_product_sort ?: 'featured' }}"
                        >
                            <option value="featured" @selected($filters['sort'] === 'featured')>Featured</option>
                            <option value="best-selling" @selected($filters['sort'] === 'best-selling')>Best selling</option>
                            <option value="newest" @selected($filters['sort'] === 'newest')>Newest</option>
                            <option value="price-low" @selected($filters['sort'] === 'price-low')>Price: Low to High</option>
                            <option value="price-high" @selected($filters['sort'] === 'price-high')>Price: High to Low</option>
                            @if(($filterOptions['rating_options'] ?? []) !== [])
                                <option value="rating-high" @selected($filters['sort'] === 'rating-high')>Highest rated</option>
                            @endif
                            <option value="name-asc" @selected($filters['sort'] === 'name-asc')>Name: A to Z</option>
                        </select>
                    </div>
                </div>

                <div class="np-product-layout has-filters grid gap-4">
                    <aside class="np-filter-shell np-filter-shell--clean hidden self-start lg:flex">
                        <x-storefront.category.filter-panel
                            :category="$category"
                            :filters="$filters"
                            :options="$filterOptions"
                            id-prefix="desktop-filter"
                        />
                    </aside>

                    <div data-product-results aria-live="polite">
                        @include('storefront.categories._product-results', [
                            'products' => $products,
                            'category' => $category,
                            'categoryTopBanner' => $categoryTopBanner,
                        ])
                    </div>
                </div>

                <div x-cloak x-show="filtersOpen" class="np-catalog-filter-overlay fixed inset-0 lg:hidden" @keydown.escape.window="filtersOpen = false" @keydown.tab="trapFilterFocus($event)">
                    <div class="absolute inset-0 bg-slate-950/60" x-on:click="filtersOpen=false"></div>
                    <aside id="category-filter-drawer" x-ref="filterDrawer" role="dialog" aria-modal="true" aria-label="Product filters" class="np-filter-drawer absolute inset-y-0 right-0">
                        <button type="button" x-ref="filterClose" class="np-filter-close" x-on:click="filtersOpen=false" aria-label="Close filters">×</button>
                        <x-storefront.category.filter-panel
                            :category="$category"
                            :filters="$filters"
                            :options="$filterOptions"
                            id-prefix="mobile-filter"
                        />
                    </aside>
                </div>
            </div>
        </section>
    @endif

    @foreach($contentBlocks as $block)
        <x-storefront.category.content-block :block="$block" />
    @endforeach

    @if($categoryModel->faqs->where('is_active', true)->isNotEmpty())
        <section class="site-container py-12">
            <h2 class="nps-type-h2 np-category-section-title">Frequently Asked Questions</h2>
            <div class="mt-6 grid gap-3">
                @foreach($categoryModel->faqs->where('is_active', true) as $faq)
                    <details class="rounded-2xl border border-slate-200 bg-white p-5">
                        <summary class="np-category-faq-question cursor-pointer">{{ $faq->question }}</summary>
                        <div class="np-category-prose prose mt-4 max-w-none">{!! $faq->answer_html !!}</div>
                    </details>
                @endforeach
            </div>
        </section>
    @endif

    <section class="bg-[#f3f5f7] py-[66px]" id="sports" aria-labelledby="sports-title">
        <div class="site-container">
            <div class="mb-8 text-center max-sm:text-left">
                <h2 id="sports-title" class="mt-2 nps-type-h2 np-category-section-title">Shop by Sport</h2>
                <p class="np-category-section-description mx-auto mt-2 max-w-[700px] max-sm:mx-0">Looking for sport-specific uniforms or gear? Start with your sport and find matching products faster.</p>
            </div>

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($sports as $sport)
                    <x-storefront.sport-index-card :sport="$sport" />
                @endforeach
            </div>
        </div>
    </section>
    </div>
</x-layouts.storefront>
