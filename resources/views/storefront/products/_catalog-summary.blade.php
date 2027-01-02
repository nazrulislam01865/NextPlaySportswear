@if($catalogKind === 'sale')
    <span class="text-sm font-semibold text-slate-600">Sale applies to eligible options. Final price shown before checkout.</span>
@else
    <strong>{{ number_format($resultCount) }} results</strong>
@endif
@if($activeFilterCount > 0)
    <span class="np-catalog-active-pill">{{ $activeFilterCount }} filter{{ $activeFilterCount === 1 ? '' : 's' }} active</span>
    <a href="{{ $catalogClearUrl }}" class="font-extrabold text-brand-red hover:underline" data-product-filter-clear>Clear all</a>
@endif
