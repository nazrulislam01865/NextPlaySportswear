<x-layouts.storefront :seo="$seo" :structured-data="$structuredData">
    @if ($explorer['selected_count'] > 1)
        <link rel="stylesheet" href="{{ asset('css/nextplay-select-ui.css') }}?v=storefront-select-1">
        <script defer src="{{ asset('js/bulk-quote-selects.js') }}?v=storefront-select-1"></script>
    @endif

    <x-storefront.category-explorer :explorer="$explorer" :category="$category" :breadcrumbs="$breadcrumbs">
        <div class="explorer-directory">
            <a class="explorer-accent nps-type-small nps-type-link" href="{{ route('categories.index') }}">All categories</a>

            <section class="explorer-directory-banner" aria-labelledby="category-directory-title">
                <span class="explorer-directory-media" data-card-image-loader>
                    <img src="{{ $category->thumbnailUrl() }}" alt="{{ $category->thumbnail_alt ?: $category->image_alt ?: $category->name }}"
                        width="500" height="500" loading="eager" decoding="async" fetchpriority="high" data-card-image>
                </span>
                <div>
                    <h2 id="category-directory-title" class="nps-type-h3">{{ $category->name }}</h2>
                    @if ($description = $category->short_description ?: $category->description)
                        <p class="nps-type-small nps-type-muted">{{ $description }}</p>
                    @endif
                </div>
            </section>

            <div class="explorer-directory-toolbar">
                <p class="nps-type-small nps-type-muted">{{ number_format($explorer['selected_count']) }} {{ Str::plural('category', $explorer['selected_count']) }}</p>
                <div class="explorer-directory-actions">
                    <a class="explorer-accent nps-type-small nps-type-link" href="{{ route('categories.show', $category->slug) }}">View products</a>

                    @if ($explorer['selected_count'] > 1)
                        <form class="np-catalog-sort" data-storefront-selects action="{{ route('categories.directory', $category->slug) }}" method="get">
                            <label class="sr-only" for="explorer-directory-order">Sort categories</label>
                            <select id="explorer-directory-order" name="order" aria-label="Sort categories" data-select-submit>
                                <option value="recommended" @selected($order === 'recommended')>Recommended order</option>
                                <option value="name-asc" @selected($order === 'name-asc')>Name: A–Z</option>
                                <option value="name-desc" @selected($order === 'name-desc')>Name: Z–A</option>
                            </select>
                            <noscript><button class="nps-type-btn nps-type-btn--outline" type="submit">Sort</button></noscript>
                        </form>
                    @endif
                </div>
            </div>

            @forelse ($explorer['groups'] as $group)
                <x-storefront.category.directory-group :group="$group" />
            @empty
                <p>No subcategories with active products are currently available.</p>
            @endforelse
        </div>
    </x-storefront.category-explorer>
</x-layouts.storefront>
