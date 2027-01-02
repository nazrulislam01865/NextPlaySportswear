@props(['steps' => [], 'section' => []])
@php
    $steps = collect($steps)->filter(fn ($step) => filled(data_get($step, 'title')))->values();
@endphp
<section class="site-container nph-content nph-process" id="process" aria-labelledby="process-heading">
    <div class="nph-content-head">
            <x-storefront.home.section-heading align="left" title-id="process-heading" :title="$section['title']" :description="$section['description']" />
        @if(filled($section['secondary_label']) && \App\Support\PublicUrl::isAllowed($section['secondary_url']))
            <a class="nph-content-link" href="{{ $section['secondary_url'] }}">{{ $section['secondary_label'] }}</a>
        @endif
    </div>
    @if($steps->isNotEmpty())
        <ol class="nph-steps" role="list">
            @foreach($steps as $step)
                @php
                    $index = preg_match('/^process-item-([1-5])$/', (string) data_get($step, 'id'), $matches) ? (int) $matches[1] : $loop->iteration;
                    $source = data_get($step, 'image') ?: data_get($step, 'image_url');
                    if ((!$source || (!data_get($step, 'image_path') && parse_url($source, PHP_URL_PATH) === '/images/product-placeholder.svg')) && $index <= 5) {
                        $source = asset(sprintf('images/ordering-process/step-%02d.webp', $index));
                    }
                @endphp
                <li class="nph-step">
                    @if($source)<span class="nph-step-media" data-card-image-loader><img data-card-image class="nph-step-photo" loading="lazy" decoding="async" width="480" height="400" src="{{ $source }}" alt="{{ data_get($step, 'image_alt') ?: '' }}"></span>@endif
                    <div><span class="nph-step-number" aria-hidden="true">{{ sprintf('%02d', $loop->iteration) }}</span>
                        <h3>{{ data_get($step, 'title') }}</h3><p>{{ data_get($step, 'description') }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
    <div class="nph-approval">
        <x-storefront.home.studio.content-icon name="artwork"/>
        <span><strong>{{ $section['settings']['approval_title'] }}</strong> {{ $section['settings']['approval_text'] }}</span>
        @if(filled($section['primary_label']) && \App\Support\PublicUrl::isAllowed($section['primary_url']))
            <a class="nps-type-btn np-home-action nph-content-button nph-content-button--navy" href="{{ $section['primary_url'] }}">{{ $section['primary_label'] }}</a>
        @endif
    </div>
</section>
