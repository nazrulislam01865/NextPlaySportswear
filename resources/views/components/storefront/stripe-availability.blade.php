{{-- Selected business locations, not customer billing/shipping eligibility.
     Full current availability is maintained by Stripe at the linked source. --}}
@php
    $countries = [
        'gb' => 'United Kingdom',
        'us' => 'United States',
        'ca' => 'Canada',
        'au' => 'Australia',
        'de' => 'Germany',
        'fr' => 'France',
    ];
@endphp
<div class="flex max-w-full flex-wrap items-center justify-center gap-x-2 gap-y-1" data-stripe-availability>
    <ul class="flex max-w-full flex-wrap items-center justify-center gap-1.5" aria-label="Selected business locations where Stripe is available">
        @foreach($countries as $code => $name)
            <li><x-storefront.country-flag :code="$code" :name="$name" /></li>
        @endforeach
    </ul>
    <a href="https://stripe.com/global" target="_blank" rel="noopener noreferrer"
        class="whitespace-nowrap text-slate-300 underline decoration-white/30 underline-offset-2 hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
        title="Selected locations where Stripe is available to businesses. See the full list."
        aria-label="See more countries where Stripe is available to businesses (opens in a new tab)">See more</a>
</div>
