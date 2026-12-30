@props(['cards' => [], 'marketRegion' => null, 'section' => []])
@php
    $browse = route('products.index');
    $campaignMain = strtoupper((string) $marketRegion) === 'US' ? 'a3897a5ba5a1' : '62527682f540';
    $mainImage = $section['image'] ?? $section['image_url'] ?? null;
    $title = trim((string) ($section['title'] ?? 'A new season. A new look.'));
    $lines = preg_split('/(?:\R+|(?<=\.)\s+)/u', $title, 2, PREG_SPLIT_NO_EMPTY);
    $primaryUrl = \App\Support\PublicUrl::isAllowed($section['primary_url'] ?? null) ? $section['primary_url'] : null;
    $photos = ['drinkware' => 'fb049e314372', 'bags' => '1027de9e6063', 'compression' => 'a78578737f73'];
    $editorials = collect($section['items'] ?? [])->keyBy('id');
@endphp
<section class="hm-campaign hm-space site-container hm-wrap" id="campaign" aria-labelledby="home-campaign-title" data-discovery-section>
    <div class="hm-season">
        <x-storefront.home.studio.merch-campaign-image :photo="$campaignMain" :custom="$mainImage" :mobile="$section['mobile_image'] ?? null" :alt="$section['image_alt'] ?? ''" :main="true" />
        <div class="hm-season-copy">
            @if(filled($section['settings']['eyebrow']))<span class="hm-kicker">{{ $section['settings']['eyebrow'] }}</span>@endif
            <h2 id="home-campaign-title">@foreach($lines as $line)@if(!$loop->first)<br>@endif{{ $line }}@endforeach</h2>
            @if(filled($section['description']))<p>{{ $section['description'] }}</p>@endif
            @if($primaryUrl && filled($section['primary_label']))
                <a href="{{ $primaryUrl }}" class="nps-type-btn nps-type-btn--accent np-home-action hm-control hm-season-cta">{{ $section['primary_label'] }}</a>
            @endif
        </div>
    </div>
    <div class="hm-promos">
        @foreach($photos as $key => $photo)
            @php
                $category = $cards[$key] ?? null;
                $destination = is_array($category) ? ($category['url'] ?? null) : $category;
                $editorial = $editorials->get($key, []);
                $explicitUrl = \App\Support\PublicUrl::isAllowed($editorial['url'] ?? null) ? $editorial['url'] : null;
                $preview = !$explicitUrl && is_array($category) && filled($category['preview_url'] ?? null);
            @endphp
            <a class="hm-promo" href="{{ $explicitUrl ?: ($destination ?: $browse) }}"
                @if($preview) data-discovery-target="hm-promo-{{ $key }}" data-discovery-title="{{ $category['title'] }}" data-discovery-preview="{{ $category['preview_url'] }}" @endif>
                <x-storefront.home.studio.merch-campaign-image :photo="$photo" :custom="$editorial['image'] ?? $editorial['image_url'] ?? null" :alt="$editorial['image_alt'] ?? ''" />
                <div class="hm-promo-copy">
                    <h3>{{ $editorial['title'] ?? '' }}</h3>
                    @if(filled($editorial['description'] ?? null))<p>{{ $editorial['description'] }}</p>@endif
                    <span>{{ ($explicitUrl || $destination) ? ($editorial['label'] ?? 'Browse collection') : 'Browse all products' }}</span>
                </div>
            </a>
            @if($preview)
                <x-storefront.home.studio.merch-category-template :id="'hm-promo-'.$key" :item="$category" />
            @endif
        @endforeach
    </div>
    <x-storefront.home.studio.discovery-dialog identifier="campaign" />
</section>
