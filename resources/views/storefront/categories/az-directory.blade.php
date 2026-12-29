<x-layouts.storefront :seo="$seo" :structured-data="$structuredData">
    <x-storefront.category-explorer :explorer="$explorer" :directory="true">
        <section class="explorer-directory explorer-az-directory" id="category-directory" aria-labelledby="explorer-az-title">
            <header class="explorer-az-heading">
                <h2 class="nps-type-h3" id="explorer-az-title">All categories A–Z</h2>
                <p class="nps-type-small nps-type-muted">Browse every catalogue category alphabetically.</p>
            </header>

            <p class="nps-type-small nps-type-muted">{{ number_format($explorer['selected_count']) }} {{ Str::plural('category', $explorer['selected_count']) }}</p>

            @forelse ($explorer['groups'] as $group)
                <x-storefront.category.directory-group :group="$group" />
            @empty
                <p class="nps-type-body nps-type-muted">No categories with active products are currently available.</p>
            @endforelse
        </section>
    </x-storefront.category-explorer>
</x-layouts.storefront>
