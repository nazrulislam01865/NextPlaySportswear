<x-layouts.storefront :seo="$seo" :structured-data="$structuredData">
    <x-storefront.category-explorer :explorer="$explorer">
        <section id="sports" aria-labelledby="category-explorer-sports">
            <header class="explorer-section-header">
                <h2 id="category-explorer-sports" class="nps-type-h3">Shop by sport</h2>
                <p class="nps-type-small nps-type-muted">Choose your game. Find everything your team needs.</p>
            </header>

            @if ($explorer['sports'])
                <div class="explorer-sports">
                    @foreach ($explorer['sports'] as $sport)
                        <article class="explorer-sport-card np-sport-card-interaction">
                            <a class="explorer-sport-image" href="{{ $sport['url'] }}" aria-label="Browse {{ $sport['title'] }} categories">
                                <span class="explorer-sport-media" data-card-image-loader>
                                    <img class="np-sport-card-interaction__image" src="{{ $sport['image'] }}" alt="{{ $sport['alt'] }}" width="500" height="500"
                                        loading="{{ $loop->first ? 'eager' : 'lazy' }}" decoding="async" @if($loop->first) fetchpriority="high" @endif data-card-image>
                                </span>
                                <h3 class="nps-type-h3 nps-type-inverse">{{ $sport['title'] }}</h3>
                            </a>
                            <div class="explorer-sport-links">
                                @if ($sport['children'])
                                    <ul>
                                        @foreach ($sport['children'] as $child)
                                            <li><a class="nps-type-small" href="{{ $child['url'] }}">{{ $child['title'] }}</a></li>
                                        @endforeach
                                    </ul>
                                @endif
                                <a class="explorer-accent nps-type-small nps-type-link" href="{{ $sport['url'] }}">
                                    View all {{ $sport['title'] }} ({{ number_format($sport['category_count']) }})
                                </a>
                            </div>
                        </article>
                    @endforeach
                </div>
            @else
                <p>No sport categories are currently available.</p>
            @endif
        </section>

        <section aria-labelledby="category-explorer-products">
            <header class="explorer-section-header explorer-product-header">
                <div>
                    <h2 id="category-explorer-products" class="nps-type-h3">Shop by product</h2>
                    <p class="nps-type-small nps-type-muted">Browse uniforms, apparel, and accessories by product type.</p>
                </div>
                <a class="explorer-accent nps-type-small nps-type-link" href="{{ route('categories.index', ['view' => 'directory']) }}">Browse A–Z</a>
            </header>

            <div class="explorer-products" id="category-directory" tabindex="-1">
                @forelse ($explorer['products'] as $category)
                    <article class="explorer-product-card np-sport-card-interaction">
                        <a class="explorer-product-image" data-card-image-loader href="{{ $category['url'] }}" aria-label="Browse {{ $category['title'] }} categories">
                            <img class="np-sport-card-interaction__image" src="{{ $category['image'] }}" alt="{{ $category['alt'] }}" width="500" height="500"
                                loading="{{ $loop->first && empty($explorer['sports']) ? 'eager' : 'lazy' }}" decoding="async"
                                @if($loop->first && empty($explorer['sports'])) fetchpriority="high" @endif data-card-image>
                        </a>
                        <div class="explorer-product-copy">
                            <h3><a href="{{ $category['url'] }}">{{ $category['title'] }}</a></h3>
                            @if ($category['terms'])
                                <p class="explorer-product-terms nps-type-caption">
                                    @foreach ($category['terms'] as $term)
                                        @unless ($loop->first)<span aria-hidden="true">·</span>@endunless
                                        <a href="{{ $term['url'] }}">{{ $term['title'] }}</a>
                                    @endforeach
                                </p>
                            @endif
                            <a class="explorer-accent nps-type-small nps-type-link" href="{{ $category['url'] }}"
                                aria-label="View all {{ $category['title'] }} categories ({{ $category['category_count'] }})">
                                View all categories ({{ number_format($category['category_count']) }})
                            </a>
                        </div>
                    </article>
                @empty
                    <p>No product categories are currently available.</p>
                @endforelse
            </div>
        </section>
    </x-storefront.category-explorer>
</x-layouts.storefront>
