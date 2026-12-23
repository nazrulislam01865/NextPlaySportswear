<ul class="nph-menu__links">
    @foreach($children as $child)
        @php($childUrl = $child->resolvedUrl())
        <li>
            @if($childUrl !== '#')
                <a href="{{ $childUrl }}" target="{{ $child->target }}" @if($child->target === '_blank') rel="noopener noreferrer" @endif
                    data-header-analytics="header_navigation_click" data-header-analytics-label="category_{{ str($child->label)->slug('_') }}">{{ $child->label }}</a>
            @else
                <span>{{ $child->label }}</span>
            @endif
            @if($child->childrenRecursive->isNotEmpty())
                @include('components.storefront.menu.desktop-links', ['children' => $child->childrenRecursive])
            @endif
        </li>
    @endforeach
</ul>
