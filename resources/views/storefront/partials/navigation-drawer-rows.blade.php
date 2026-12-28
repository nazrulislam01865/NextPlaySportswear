@foreach($nodes as $node)
    @php
        $key = $path.'-'.$loop->index;
        $url = $node->resolvedUrl();
        $accent = $level === 0 && $node->hasHeaderAccent();
        $branch = $node->childrenRecursive->isNotEmpty();
        $rowMedia = ($showSportFamilyMedia ?? false) ? $node->sportCardMedia() : $node;
        $isSportCollectionHeading = ($hideSportCollectionMedia ?? false) && $node->hasCategoryFamilies();
        $hasThumbnail = ! $isSportCollectionHeading && ((($showSportFamilyMedia ?? false) && $rowMedia !== null) || $level === 1 && (filled($node->image_url ?? null) || filled($node->icon_url ?? null) || ($node->link_type ?? null) === 'category'));
    @endphp
    @if($branch)
        <button type="button" @class(['nph-drawer__row', 'nph-nav__accent' => $accent]) data-drawer-forward="{{ $key }}" aria-controls="np-drawer-{{ $key }}" aria-expanded="false">
    @elseif($url !== '#')
        <a @class(['nph-drawer__row', 'nph-nav__accent' => $accent]) href="{{ $url }}" target="{{ $node->target }}" @if($node->target === '_blank') rel="noopener noreferrer" @endif
           @if(request()->fullUrl() === $url) aria-current="page" @endif
           data-header-analytics="header_navigation_click" data-header-analytics-label="mobile_{{ str($node->label)->slug('_') }}">
    @else
        <span class="nph-drawer__row">
    @endif
            @if($hasThumbnail)<x-storefront.menu.category-media :item="$rowMedia" class="nph-drawer__photo" />@endif
            <span class="nph-drawer__row-name">{{ $node->label }}</span>
            @if($branch)<span class="nph-drawer__chevron" aria-hidden="true"></span>@endif
    @if($branch)</button>@elseif($url !== '#')</a>@else</span>@endif
@endforeach
