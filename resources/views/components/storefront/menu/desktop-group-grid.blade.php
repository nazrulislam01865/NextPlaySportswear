<div class="nph-menu__grid{{ $sportCards ? ' nph-menu__sport-grid' : '' }}" style="--nph-columns: {{ min(4, max(1, $children->count())) }}">
    @foreach($children as $group)
        @php
            $groupUrl = $group->resolvedUrl();
            $media = $sportCards ? $group->sportCardMedia() : $group;
        @endphp
        <section class="nph-menu__group" aria-label="{{ $group->label }}">
            <div class="nph-menu__group-top">
                @if(filled($media->image_url ?? null) || filled($media->icon_url ?? null))
                    <x-storefront.menu.category-media :item="$media" class="nph-menu__media" />
                @endif
                <strong>
                    @if($groupUrl !== '#')
                        <a class="nph-menu__group-label" href="{{ $groupUrl }}" target="{{ $group->target }}" @if($group->target === '_blank') rel="noopener noreferrer" @endif
                            data-header-analytics="header_navigation_click" data-header-analytics-label="category_{{ str($group->label)->slug('_') }}">{{ $group->label }}</a>
                    @else
                        {{ $group->label }}
                    @endif
                </strong>
            </div>
            @if($group->childrenRecursive->isNotEmpty())
                @include('components.storefront.menu.desktop-links', ['children' => $group->childrenRecursive])
            @endif
            @if($groupUrl !== '#')
                <a class="nph-menu__more" href="{{ $groupUrl }}" target="{{ $group->target }}" @if($group->target === '_blank') rel="noopener noreferrer" @endif
                    data-header-analytics="header_navigation_click" data-header-analytics-label="view_all_{{ str($group->label)->slug('_') }}">{{ $chrome['nav_viewall_label'] }} {{ $group->label }}</a>
            @endif
        </section>
    @endforeach
</div>
