@if ($products->count())
    @php($middleIndices = (array) ($allProductsMiddleInsertionIndices ?? []))
    <div class="np-product-listing-grid np-product-listing-grid--three grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($products as $product)
            <x-storefront.product-card :product="$product" />
            @php($productIndex = $loop->iteration)

            @if($allProductsMiddleBanner ?? null)
                @foreach(range(1, 5) as $columns)
                    @if(($middleIndices[$columns] ?? null) === $productIndex)
                        <div class="np-promotion-midpoint-banner np-promotion-midpoint-banner--cols-{{ $columns }}">
                            <x-storefront.sale-banner :banner="$allProductsMiddleBanner" />
                        </div>
                    @endif
                @endforeach
            @endif
        @endforeach
    </div>
    <div class="mt-7">{{ $products->links('pagination.nextplay', ['itemName' => 'product']) }}</div>
@else
    <div class="rounded-3xl border border-dashed border-slate-300 bg-white p-10 text-center">
        <h3 class="np-category-empty-title nps-type-h3">No products found</h3>
        <p class="np-category-section-description mt-2">Try another search term or remove one of the selected filters.</p>
        <a href="{{ route('products.index') }}" class="btn btn-primary np-category-action mt-5" data-product-filter-clear>Clear Filters</a>
    </div>
@endif

@if($catalogPartialState ?? false)
    @include('storefront.products._catalog-state')
@endif
