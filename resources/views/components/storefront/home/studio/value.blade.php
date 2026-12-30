@props(['section' => []])
<section class="site-container nph-content" id="why" aria-labelledby="home-value-title">
    <div class="nph-split nph-value">
        <x-storefront.home.studio.panel-photo :section="$section" fallback="images/ordering-process/step-04.webp"/>
        <div class="nph-value-copy">
            <h2 id="home-value-title">{{ $section['title'] ?? 'More than just sportswear.' }}</h2>
            @if(filled($section['description']))<p>{{ $section['description'] }}</p>@endif
            @foreach($section['items'] ?? [] as $point)
                @if(filled(data_get($point, 'title')))
                    <div class="nph-value-point"><h3>{{ data_get($point, 'title') }}</h3><p>{{ data_get($point, 'description') }}</p></div>
                @endif
            @endforeach
            @if(filled($section['primary_label']) && \App\Support\PublicUrl::isAllowed($section['primary_url']))
                <a class="nph-content-link" href="{{ $section['primary_url'] }}">{{ $section['primary_label'] }}</a>
            @endif
        </div>
    </div>
</section>
