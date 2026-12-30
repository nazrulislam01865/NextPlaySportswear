@props(['section' => []])
@php
    $title = $section['title'] ?? 'ONE TEAM. ONE IDENTITY.';
    $split = strcasecmp(trim($title), 'ONE TEAM. ONE IDENTITY.') === 0;
@endphp
<section class="site-container nph-content" id="bulk" aria-labelledby="home-team-title">
    <div class="nph-split nph-team" id="teams">
        <x-storefront.home.studio.panel-photo :section="$section" fallback="images/ordering-process/step-01.webp"/>
        <div class="nph-team-copy">
            <span class="nph-eyebrow">{{ $section['settings']['eyebrow'] }}</span>
            <h2 id="home-team-title">@if($split)ONE TEAM.<br>ONE IDENTITY.@else{{ $title }}@endif</h2>
            @if(filled($section['description'] ?? null))<p>{{ $section['description'] }}</p>@endif
            @if(!empty($section['items']))
                <ul role="list">@foreach($section['items'] as $audience)@if(filled(data_get($audience, 'title')))<li>{{ data_get($audience, 'title') }}</li>@endif @endforeach</ul>
            @endif
            @if(filled($section['primary_label']) && \App\Support\PublicUrl::isAllowed($section['primary_url']))
                <a class="nps-type-btn nps-type-btn--accent np-home-action nph-content-button nph-content-button--accent" href="{{ $section['primary_url'] }}">{{ $section['primary_label'] }}</a>
            @endif
        </div>
    </div>
</section>
