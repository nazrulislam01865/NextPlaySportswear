<x-layouts.storefront :seo="$seo">
    <section class="site-container np-referral-offer-body">
        <h1>This invitation is for {{ $label }} ({{ $currency }})</h1>
        <p>Switch shopping region to use this referral. Your other cart and reward balance stay in their original currency.</p>
        <form method="POST" action="{{ route('referral.switch-region', $token) }}">
            @csrf
            <button class="btn btn-secondary" type="submit">Continue in {{ $currency }}</button>
        </form>
        <a href="{{ route('products.index') }}">Keep my current region</a>
    </section>
</x-layouts.storefront>
