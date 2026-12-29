@props(['explorer', 'category' => null, 'breadcrumbs' => [], 'directory' => false])

<div class="site-container nps-site np-category-explorer-page">
    <nav class="explorer-breadcrumb nps-type-caption" aria-label="Breadcrumb">
        <a href="{{ route('home') }}">Home</a>
        <span aria-hidden="true">/</span>
        @if ($directory)
            <a href="{{ route('categories.index') }}">Categories</a>
            <span aria-hidden="true">/</span>
            <span aria-current="page">A–Z directory</span>
        @elseif ($category)
            <a href="{{ route('categories.index') }}">Categories</a>
            @foreach ($breadcrumbs as $crumb)
                <span aria-hidden="true">/</span>
                @if ($loop->last)
                    <span aria-current="page">{{ $crumb->name }}</span>
                @else
                    <a href="{{ route('categories.directory', $crumb->slug) }}">{{ $crumb->name }}</a>
                @endif
            @endforeach
        @else
            <span aria-current="page">Categories</span>
        @endif
    </nav>

    <div class="explorer-intro">
        <div>
            <h1 class="nps-type-h1">Browse categories</h1>
            <p class="nps-type-body nps-type-muted">Browse by sport or find the products you need.</p>
        </div>

        <div class="explorer-search">
            <form action="{{ route('products.index') }}" method="get" role="search" aria-label="Browse catalog products">
                <label for="category-explorer-search" class="sr-only">Search products</label>
                <button type="submit" aria-label="Search products">
                    <x-storefront.menu.action-icon name="search" />
                </button>
                <input class="nps-type-small" id="category-explorer-search" type="search" name="q" placeholder="Search jerseys, caps, towels...">
            </form>
            <p class="explorer-popular nps-type-caption">
                <span>Popular:</span>
                <a href="{{ route('products.index', ['tag' => 'basketball']) }}">Basketball</a>
                <a href="{{ route('products.index', ['q' => 'jersey']) }}">Jerseys</a>
                <a href="{{ route('products.index', ['q' => 'cap']) }}">Caps</a>
            </p>
        </div>
    </div>

    <div class="explorer-layout np-product-layout has-filters">
        <aside class="explorer-sidebar np-filter-shell np-filter-shell--clean" x-data="{ expanded: false }">
            <button class="explorer-disclosure" type="button" aria-controls="category-explorer-navigation"
                :aria-expanded="expanded.toString()" @click="expanded = !expanded">
                Browse categories
            </button>

            <nav id="category-explorer-navigation" aria-label="Browse categories">
                <div class="np-catalog-filter-header">
                    <h3>Browse categories</h3>
                </div>

                <div class="np-catalog-filter-scroll">
                    <a class="np-catalog-filter-option explorer-nav-row{{ $category || $directory ? '' : ' explorer-current' }}"
                        href="{{ route('categories.index') }}" @if (! $category && ! $directory) aria-current="page" @endif>All categories</a>

                    @foreach (['Shop by sport' => $explorer['sports'], 'Shop by product' => $explorer['products']] as $label => $items)
                        @if ($items)
                            <details class="np-catalog-filter-section" open>
                                <summary class="np-catalog-filter-title"><span>{{ $label }}</span><span aria-hidden="true">+</span></summary>
                                <ul class="np-catalog-filter-options">
                                    @foreach ($items as $item)
                                        <li>
                                            <a class="np-catalog-filter-option explorer-nav-row{{ $category?->id === $item['id'] ? ' explorer-current' : '' }}"
                                                href="{{ $item['url'] }}" @if ($category?->id === $item['id']) aria-current="page" @endif>
                                                <span>{{ $item['title'] }}</span>
                                                <span class="np-catalog-filter-count">{{ number_format($item['category_count']) }}<span class="sr-only"> categories</span></span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                    @endforeach

                    <details class="np-catalog-filter-section" open>
                        <summary class="np-catalog-filter-title"><span>Find a category</span><span aria-hidden="true">+</span></summary>
                        <a class="np-catalog-filter-option explorer-nav-row explorer-az-nav-row{{ $directory ? ' explorer-current' : '' }}"
                            href="{{ route('categories.index', ['view' => 'directory']) }}" @if ($directory) aria-current="page" @endif>
                            <span>A–Z directory</span>
                            <span class="np-catalog-filter-count">{{ number_format($explorer['directory_count']) }}<span class="sr-only"> categories</span></span>
                        </a>
                    </details>
                </div>

                <div class="explorer-sidebar-help np-catalog-filter-actions">
                    <a class="nps-type-small" href="{{ route('quote.request') }}">Ordering for a team?</a>
                    <p class="nps-type-caption">Get a quote for custom kits and larger orders.</p>
                </div>
            </nav>
        </aside>

        <div class="explorer-content">
            {{ $slot }}
        </div>
    </div>

    <section class="explorer-quote-panel" aria-labelledby="category-explorer-quote">
        <div>
            <h2 id="category-explorer-quote" class="nps-type-h4">Need help finding the right kit?</h2>
            <p class="nps-type-small nps-type-muted">Tell us what your team needs and we'll help you choose.</p>
        </div>
        <a class="nps-type-btn nps-type-btn--accent explorer-quote" href="{{ route('quote.request') }}">Request a quote</a>
    </section>
</div>
