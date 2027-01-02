@php($chrome ??= \App\Services\Storefront\HeaderChromeFields::defaults())
@foreach($nodes as $node)
    @if($node->childrenRecursive->isNotEmpty())
        @php($key = $path.'-'.$loop->index)
        <section id="np-drawer-{{ $key }}" data-drawer-panel="{{ $key }}" aria-labelledby="np-drawer-title-{{ $key }}" hidden>
            <button type="button" data-drawer-back class="nph-drawer__back"><span class="nph-drawer__chevron" aria-hidden="true"></span> {{ $chrome['nav_back_label'] }}</button>
            <h2 class="nph-drawer__title" id="np-drawer-title-{{ $key }}">{{ $node->label }}</h2>
            @if($node->resolvedUrl() !== '#')
                <a class="nph-drawer__all" href="{{ $node->resolvedUrl() }}" target="{{ $node->target }}" @if($node->target === '_blank') rel="noopener noreferrer" @endif>{{ $chrome['nav_viewall_label'] }} {{ $node->label }}</a>
            @endif
            @include('storefront.partials.navigation-drawer-rows', ['nodes' => ($level === 0 ? $node->menuChildren() : $node->childrenRecursive), 'path' => $key, 'level' => $level + 1, 'showSportFamilyMedia' => ($inSportIndex ?? false) && $node->hasCategoryFamilies(), 'hideSportCollectionMedia' => $level === 0 && $node->isSportIndex() && $node->selectedSportSections === null])
        </section>
        @include('storefront.partials.navigation-drawer-panels', ['nodes' => ($level === 0 ? $node->menuChildren() : $node->childrenRecursive), 'path' => $key, 'level' => $level + 1, 'inSportIndex' => $level === 0 && $node->isSportIndex()])
    @endif
@endforeach
