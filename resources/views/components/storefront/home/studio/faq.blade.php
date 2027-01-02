@props(['section' => [], 'faqs' => []])
@php
    $items = collect($section['items'] ?? [])->filter(fn ($item) => filled(data_get($item, 'title')) && filled(data_get($item, 'description')));
    $entries = $items->isNotEmpty() ? $items->map(fn ($item) => ['question' => $item['title'], 'answer' => $item['description']]) : collect($faqs);
    $settings = $section['settings'] ?? [];
    $cards = collect($settings['quick_help_cards'] ?? [])->filter(fn ($card) => is_array($card) && ($card['enabled'] ?? true) && filled($card['title'] ?? null) && filled($card['url'] ?? null));
    $showHelp = ($settings['show_quick_help'] ?? true) && $cards->isNotEmpty();
@endphp
<section id="help" class="site-container nph-content nph-help{{ $showHelp ? '' : ' nph-help--single' }}" aria-labelledby="home-faq-title">
    <div id="faq"><h2 id="home-faq-title">{{ $section['title'] ?? 'Good to know.' }}</h2>
        @if(filled($section['description'] ?? null))<p class="nph-help-description">{{ $section['description'] }}</p>@endif
        @foreach($entries as $entry)
            <details class="nph-faq-row">
                <summary aria-controls="nph-faq-answer-{{ $loop->iteration }}">{{ data_get($entry, 'question') }}<span aria-hidden="true"></span></summary>
                <p id="nph-faq-answer-{{ $loop->iteration }}">{{ data_get($entry, 'answer') }}</p>
            </details>
        @endforeach
    </div>
    @if($showHelp)
        <aside aria-labelledby="home-quick-help-title"><h2 id="home-quick-help-title">{{ $settings['quick_help_title'] ?? 'Quick help.' }}</h2>
            @if(filled($settings['quick_help_description'] ?? null))<p class="nph-help-description">{{ $settings['quick_help_description'] }}</p>@endif
            <div class="nph-quick-grid">
                @foreach($cards as $card)
                    <a class="nph-quick-card" href="{{ $card['url'] }}">
                        @if(filled($card['icon_path'] ?? null))
                            <span class="nph-quick-media" data-card-image-loader><img data-card-image src="{{ \App\Support\PublicMedia::url((string) $card['icon_path']) }}" alt="" width="26" height="26" loading="lazy" decoding="async"></span>
                        @else
                            <x-storefront.home.studio.content-icon :name="$card['icon'] ?? 'artwork'"/>
                        @endif
                        <strong>{{ $card['title'] }}</strong><small>{{ $card['description'] ?? '' }}</small>
                    </a>
                @endforeach
            </div>
        </aside>
    @endif
</section>
