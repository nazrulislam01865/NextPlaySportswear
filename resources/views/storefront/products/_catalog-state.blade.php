{{-- Only the existing results endpoint returns this inert metadata. No facet queries are needed. --}}
<template data-product-catalog-state
    data-filters="{{ json_encode($filters, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) }}"
    data-has-query="{{ request()->query() ? '1' : '0' }}">
    <div data-catalog-state-part="summary">
        @include('storefront.products._catalog-summary')
    </div>
    <span data-catalog-state-part="mobile-count">
        @include('storefront.products._catalog-mobile-count')
    </span>
    @if($catalogKind === 'products')
        <span data-catalog-state-part="heading">@include('storefront.products._catalog-heading')</span>
    @elseif($catalogKind === 'sale')
        <span data-catalog-state-part="sale-count">{{ number_format($resultCount) }} results</span>
    @endif
</template>
