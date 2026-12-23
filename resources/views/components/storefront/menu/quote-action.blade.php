@props(['item'])
@if($item && $item->resolvedUrl() !== '#')
    <a href="{{ $item->resolvedUrl() }}" target="{{ $item->target }}" @if($item->target === '_blank') rel="noopener noreferrer" @endif
       {{ $attributes->class(['nps-type-btn', 'nps-type-btn--accent'])->merge(['data-header-analytics' => 'header_cta_click', 'data-header-analytics-label' => 'request_quote']) }}>{{ strcasecmp($item->label, 'Bulk Quote') === 0 ? 'Request a Quote' : $item->label }}</a>
@endif
