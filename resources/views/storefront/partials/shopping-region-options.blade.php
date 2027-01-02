{{-- Used by both the utility bar and the compact mobile drawer. --}}
@php
    $marketOptions = \App\Support\MarketContext::markets();
    $marketCurrency = \App\Support\MarketContext::current();
    $availableMarkets = \App\Support\MarketContext::availableCurrencies();
@endphp
<form method="POST" action="{{ route('shopping-region.select') }}" data-region-form>
    @csrf
    <input type="hidden" name="page" value="{{ request()->route()?->getName() }}">
    @if(request()->routeIs('products.show', 'products.show.legacy', 'categories.show'))
        <input type="hidden" name="slug" value="{{ request()->route('slug') }}">
    @elseif(request()->routeIs('categories.index') && request()->query('view') === 'directory')
        <input type="hidden" name="view" value="directory">
    @elseif(request()->routeIs('products.index') && is_string(request('q')))
        <input type="hidden" name="q" value="{{ request('q') }}">
    @endif
    <ul class="np-nav-utility__markets" aria-label="Regional storefronts">
        @foreach($marketOptions as $code => $market)
            @if($code === $marketCurrency)
                <li class="np-nav-utility__market" aria-current="true">
                    <span aria-hidden="true">@if(!empty($market['flag_image']))<img src="{{ $market['flag_image'] }}" alt="" class="np-market-flag" style="height:1.1em;width:auto;vertical-align:middle;border-radius:2px">@else{{ $market['flag'] }}@endif</span>
                    <span>{{ $market['label'] }} · {{ $code }} <small>{{ $regionSettings['region_current_label'] }}</small></span>
                </li>
            @elseif(in_array($code, $availableMarkets, true))
                <li>
                    <button type="submit" class="np-nav-utility__market np-nav-utility__market-button" name="currency" value="{{ $code }}">
                        <span aria-hidden="true">@if(!empty($market['flag_image']))<img src="{{ $market['flag_image'] }}" alt="" class="np-market-flag" style="height:1.1em;width:auto;vertical-align:middle;border-radius:2px">@else{{ $market['flag'] }}@endif</span>
                        <span>{{ $market['label'] }} · {{ $code }}</span>
                    </button>
                </li>
            @else
                <li class="np-nav-utility__market" aria-disabled="true">
                    <span aria-hidden="true">@if(!empty($market['flag_image']))<img src="{{ $market['flag_image'] }}" alt="" class="np-market-flag" style="height:1.1em;width:auto;vertical-align:middle;border-radius:2px">@else{{ $market['flag'] }}@endif</span>
                    <span>{{ $market['label'] }} · {{ $code }} <small>{{ $regionSettings['region_unavailable_label'] }}</small></span>
                </li>
            @endif
        @endforeach
    </ul>
</form>
<p>{{ $regionSettings['region_note'] }}</p>
