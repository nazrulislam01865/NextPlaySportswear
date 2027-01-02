<x-layouts.storefront :seo="$seo">
    <section class="np-products-typography np-products-sale-page np-products-sale-hero relative isolate overflow-hidden bg-gradient-to-br from-brand-navy via-brand-dark to-brand-blue py-14 text-white sm:py-16">
        <div class="site-container">
            <p class="np-products-sale-eyebrow text-xs font-black uppercase tracking-[.2em] text-red-100">NextPlay catalog</p>
            <h1 class="np-products-sale-title mt-3 font-display text-4xl font-bold uppercase leading-tight tracking-tight sm:text-5xl lg:text-6xl">Sale</h1>
            <p class="np-products-sale-lead mt-4 max-w-2xl text-base leading-7 text-blue-50">Shop discounted teamwear and sports apparel. Customizable jerseys, shorts, training gear and more at special prices.</p>
        </div>
    </section>

    <section class="np-products-typography section-padding bg-slate-50 np-catalog-page np-sale-page">
        <div class="site-container np-products-catalog-container" data-catalog-filters="{{ json_encode($filters, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) }}" data-catalog-has-query="{{ request()->query() ? '1' : '0' }}" x-data="catalogFilterDrawer()" @resize.window="if (window.innerWidth >= 1024) filtersOpen = false">
            <div class="np-catalog-page__heading mb-5 flex items-end justify-between gap-4 lg:hidden">
                <div>
                    <h2 class="np-products-sale-heading font-display text-4xl font-bold uppercase tracking-tight text-brand-ink">Sale Products</h2>
                    <p class="np-products-result-count mt-2 text-sm font-semibold text-slate-500" data-catalog-state-target="sale-count">{{ number_format($saleResultCount) }} results</p>
                </div>
                <button type="button" class="btn btn-outline np-filter-mobile-open" x-on:click="filtersOpen=true" :aria-expanded="filtersOpen" aria-controls="sale-filter-drawer">
                    <span>Filters</span>
                    <span class="contents" data-catalog-state-target="mobile-count">@include('storefront.products._catalog-mobile-count')</span>
                </button>
            </div>

            <div class="np-product-layout has-filters grid gap-4">
                <aside class="np-filter-shell np-filter-shell--clean hidden self-start lg:flex lg:flex-col">
                    <div class="mb-5">
                        <h2 class="np-products-sale-heading font-display text-3xl font-bold uppercase tracking-tight text-brand-ink">Sale Products</h2>
                        <p class="np-products-result-count mt-2 text-sm font-semibold text-slate-500" data-catalog-state-target="sale-count">{{ number_format($saleResultCount) }} results</p>
                    </div>

                    <x-storefront.product.category-filter-panel
                        :options="$filterOptions"
                        :filters="$filters"
                        :query="$filters['q']"
                        :tag="$filters['tag']"
                        :action="route('sale.index')"
                        :reset-url="route('sale.index')"
                        aria-label="Filter sale products"
                        heading="Filters"
                        id-prefix="desktop-sale-filter"
                    />
                </aside>

                <div class="min-w-0">
                    @if($saleTopBanner ?? null)
                        <div class="np-sale-page__top-banner mb-5">
                            <x-storefront.sale-banner :banner="$saleTopBanner" />
                        </div>
                    @endif

                    <div class="np-catalog-active-bar np-catalog-active-bar--plain mb-5">
                        <div class="np-catalog-active-summary" data-catalog-state-target="summary" aria-live="polite">
                    @include('storefront.products._catalog-summary', [
                        'catalogKind' => 'sale',
                        'resultCount' => $saleProducts->total(),
                        'catalogClearUrl' => route('sale.index'),
                    ])
                </div>
                        <div class="np-catalog-sort">
                            <label for="sale-products-sort">Sort by</label>
                            <select id="sale-products-sort" data-product-sort data-default-sort="featured">
                                <option value="featured" @selected($filters['sort']==='featured')>Featured</option>
                                <option value="best-selling" @selected($filters['sort']==='best-selling')>Best selling</option>
                                <option value="newest" @selected($filters['sort']==='newest')>Newest</option>
                                <option value="price-low" @selected($filters['sort']==='price-low')>Price: Low to High</option>
                                <option value="price-high" @selected($filters['sort']==='price-high')>Price: High to Low</option>
                                @if(($filterOptions['rating_options'] ?? []) !== [])<option value="rating-high" @selected($filters['sort']==='rating-high')>Highest rated</option>@endif
                                <option value="name-asc" @selected($filters['sort']==='name-asc')>Name: A to Z</option>
                            </select>
                        </div>
                    </div>

                    <div class="min-w-0" data-product-results aria-live="polite">
                        @include('storefront.products._sale-results', [
                            'saleProducts' => $saleProducts,
                            'saleMiddleBanner' => $saleMiddleBanner,
                            'saleMiddleInsertionIndices' => $saleMiddleInsertionIndices,
                        ])
                    </div>
                </div>
            </div>

            <div x-cloak x-show="filtersOpen" class="np-catalog-filter-overlay fixed inset-0 lg:hidden" @keydown.escape.window="filtersOpen = false" @keydown.tab="trapFilterFocus($event)">
                <div class="absolute inset-0 bg-slate-950/60" x-on:click="filtersOpen=false"></div>
                <aside id="sale-filter-drawer" x-ref="filterDrawer" role="dialog" aria-modal="true" aria-label="Product filters" class="np-filter-drawer absolute inset-y-0 right-0">
                    <button type="button" x-ref="filterClose" class="np-filter-close" x-on:click="filtersOpen=false" aria-label="Close filters">×</button>
                    <x-storefront.product.category-filter-panel
                        :options="$filterOptions"
                        :filters="$filters"
                        :query="$filters['q']"
                        :tag="$filters['tag']"
                        :action="route('sale.index')"
                        :reset-url="route('sale.index')"
                        aria-label="Filter sale products"
                        heading="Filters"
                        id-prefix="mobile-sale-filter"
                    />
                </aside>
            </div>
        </div>
    </section>
</x-layouts.storefront>
