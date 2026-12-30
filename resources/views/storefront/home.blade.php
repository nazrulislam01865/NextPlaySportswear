<x-layouts.storefront :seo="$seo" :structured-data="$structuredData ?? []">
    <div class="home-page">
        {{-- Preserve the original two banner components and their relative admin order. --}}
        @foreach($sections as $key => $section)
            @if($key === 'slider')
                <x-storefront.homepage-slider :slides="$slides" />
            @elseif($key === 'hero')
                <x-storefront.home.hero :section="$section" />
            @endif
        @endforeach
        <div class="nps-home-studio">
            @isset($sections['shop_by_sport'])
                <x-storefront.home.studio.sports :sports="$sports" :section="$sections['shop_by_sport']" />
            @endisset
            @isset($sections['categories'])
                <x-storefront.home.studio.categories :categories="$categories" :section="$sections['categories']" />
            @endisset
            @if($gear['tabs'])
                <x-storefront.home.studio.gear :section="$sections['product_gallery']" :tabs="$gear['tabs']" :active="$gear['active']" :products="$gear['products']" :page="$gear['page']" :next-page="$gear['nextPage']" />
            @endif
            @isset($sections['season_campaign'])
                <x-storefront.home.studio.campaign :cards="$campaignCards" :market-region="$marketRegion" :section="$sections['season_campaign']" />
            @endisset
            @isset($sections['process'])
                <x-storefront.home.studio.process :steps="$sections['process']['items']" :section="$sections['process']" />
            @endisset
            @isset($sections['team_identity'])
                <x-storefront.home.studio.team :section="$sections['team_identity']" />
            @endisset
            @isset($sections['best_selling_gear'])
                <x-storefront.home.studio.kit :categories="$kitCategories" :section="$sections['best_selling_gear']" />
            @endisset
            @isset($sections['brand_value'])
                <x-storefront.home.studio.value :section="$sections['brand_value']" />
            @endisset
            @isset($sections['faq'])
                <x-storefront.home.studio.faq :faqs="$faqs" :section="$sections['faq']" />
            @endisset
            @isset($sections['newsletter'])
                <x-storefront.home.studio.newsletter :section="$sections['newsletter']" />
            @endisset
        </div>
    </div>
</x-layouts.storefront>
