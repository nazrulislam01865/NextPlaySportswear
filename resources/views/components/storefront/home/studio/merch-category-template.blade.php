@props(['id', 'item'])
<template id="{{ $id }}">
    @if(filled($item['description'] ?? null))
        <p class="np-discovery__description">{{ trim(strip_tags($item['description'])) }}</p>
    @endif
    <div class="np-discovery__list" data-discovery-products></div>
    <a class="np-discovery__browse" href="{{ $item['url'] }}">{{ $item['link_label'] ?? 'Browse full collection' }}</a>
</template>
