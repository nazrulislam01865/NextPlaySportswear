@props(['countries', 'label', 'url'])
{{-- Curated business locations are display-only, not customer payment eligibility. --}}
@if(count($countries) || (filled($label) && filled($url)))
<div class="flex max-w-full flex-wrap items-center justify-center gap-x-2 gap-y-1" data-stripe-availability>
    @if(count($countries))
        <ul class="flex max-w-full flex-wrap items-center justify-center gap-1.5" aria-label="Selected business locations where Stripe is available">
            @foreach($countries as $code => $name)
                <li>
                    @if(in_array($code, ['gb','us','ca','au','de','fr'], true))
                        <x-storefront.country-flag :code="$code" :name="$name" />
                    @else
                        <span role="img" aria-label="{{ $name }}" data-country-flag="{{ $code }}">{{ \App\Support\CountryCatalog::flagEmoji($code) }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
    @if(filled($label) && filled($url))
        <a href="{{ $url }}" target="_blank" rel="noopener noreferrer"
            class="whitespace-nowrap text-slate-300 underline decoration-white/30 underline-offset-2 hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
            aria-label="{{ $label }} (opens in a new tab)">{{ $label }}</a>
    @endif
</div>
@endif
