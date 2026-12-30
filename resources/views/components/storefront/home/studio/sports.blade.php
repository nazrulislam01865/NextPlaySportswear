@props(['sports' => [], 'section' => []])
@php
    $entries = collect($sports)->filter(static fn ($sport) => is_array($sport) && filled($sport['title'] ?? null) && filled($sport['url'] ?? null))->values();
    $label = static fn ($sport) => $sport['display_title'] ?? $sport['short_title'] ?? $sport['title'];
    $actionLabel = static function (array $sport) use ($label): string {
        if (filled($sport['editor_label'] ?? null)) return $sport['editor_label'];
        $catalogLabel = trim((string) ($sport['link_label'] ?? ''));
        // The catalog-wide default isn't the homepage's editorial sport action.
        return $catalogLabel !== '' && strcasecmp($catalogLabel, 'View Category') !== 0
            ? $catalogLabel : 'Explore '.$label($sport);
    };
    // Only the stock destination opens the real sports chooser. A CMS link is a normal link.
    $defaultUrl = route('categories.index').'#sports';
    $savedUrl = trim((string) ($section['primary_url'] ?? ''));
    $useChooser = ! \App\Support\PublicUrl::isAllowed($savedUrl)
        || in_array($savedUrl, ['/categories#sports', route('categories.index', [], false).'#sports', $defaultUrl], true);
    $link = $useChooser ? $defaultUrl : $savedUrl;
    $photo = static fn ($sport) => $sport['presentation_image'] ?? $sport['image'] ?? asset('images/category-placeholder.svg');
@endphp
<section id="sports" class="np-discovery site-container" aria-labelledby="np-discovery-sports-title" data-discovery-section>
    <div class="np-discovery__head">
        <x-storefront.home.section-heading align="left" title-id="np-discovery-sports-title"
            :title="$section['title'] ?? 'Find your game.'"
            :description="$section['description'] ?? 'Browse uniforms, apparel and gear by sport.'" />
        <a class="np-discovery__link" href="{{ $link }}"
            @if($useChooser && $entries->isNotEmpty()) data-discovery-target="np-all-sports" data-discovery-title="{{ $section['primary_label'] ?? 'All Sports' }}" @endif>{{ $section['primary_label'] ?? 'All Sports' }}</a>
    </div>

    @if ($entries->isNotEmpty())
        <div class="np-discovery__sports-grid">
            @foreach ($entries as $sport)
                <a class="np-discovery__sport" href="{{ $sport['url'] }}"
                    @if(filled($sport['preview_url'] ?? null)) data-discovery-target="np-sport-{{ $loop->index }}" data-discovery-title="{{ $label($sport) }}"
                        @if(filled($sport['sport_preview_url'] ?? null)) data-discovery-preview="{{ $sport['sport_preview_url'] }}" @endif @endif>
                    <span class="np-discovery__sport-media" data-card-image-loader>
                        <x-storefront.home.studio.discovery-image :src="$photo($sport)" :alt="$sport['alt'] ?? ''" width="640" height="552" sizes="auto, (max-width: 700px) 72vw, (min-width: 2000px) 590px, 32vw" />
                    </span>
                    <span class="np-discovery__sport-copy">
                        <span class="np-discovery__sport-name">{{ $label($sport) }}</span>
                        <span class="np-discovery__explore">{{ $actionLabel($sport) }}</span>
                    </span>
                </a>
            @endforeach
        </div>

        <template id="np-all-sports">
            <div class="np-discovery__list">
                @forelse ($entries as $sport)
                    <x-storefront.home.studio.discovery-row :item="$sport" />
                @empty
                    <a class="np-discovery__browse" href="{{ route('categories.index') }}#sports">Browse all sports</a>
                @endforelse
            </div>
        </template>
        @foreach ($entries as $sport)
            @continue(blank($sport['preview_url'] ?? null))
            <template id="np-sport-{{ $loop->index }}">
                <div class="np-discovery__list" data-discovery-sports>
                    {{-- Keep a real browse link while the child collections are requested. --}}
                    <x-storefront.home.studio.discovery-row :item="$sport" />
                </div>
            </template>
        @endforeach
        <x-storefront.home.studio.discovery-dialog identifier="sports" />
    @else
        <p class="np-discovery__empty">No sports are available to browse yet.</p>
    @endif
</section>
