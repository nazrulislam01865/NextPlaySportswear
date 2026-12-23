<x-layouts.storefront :seo="$seo">
    <x-storefront.account.shell title="Payment Methods" subtitle="Manage saved payment references." :account="$account" :navigation="$navigation">
        <x-slot:actions>
            <a class="acct-button acct-button--primary" href="{{ route('account.payment-methods.index', ['add' => 1]) }}#payment-help">Add Payment Method</a>
        </x-slot:actions>
        <div class="np-settings">
            <p class="np-settings__notice">Only masked payment references are shown here. Card details are entered securely with the payment provider during checkout.</p>
            @if(request()->query('add') === '1')
                <section id="payment-help" class="np-settings__panel" aria-labelledby="payment-help-title">
                    <h2 id="payment-help-title" class="np-settings__heading">Adding a payment method</h2>
                    <p class="np-settings__sub">New cards cannot be saved directly to this account. {{ $stripeReady ? 'To pay for an order, enter your card on the secure Stripe checkout page. Paying does not automatically save the card here.' : 'Card checkout is currently unavailable.' }}</p>
                    <div class="np-settings__actions">
                        @if ($stripeReady && config('storefront.checkout_enabled'))<a class="acct-button acct-button--navy" href="{{ route('cart.index') }}">View cart</a>@endif
                        <a class="acct-button" href="{{ route('account.payment-methods.index') }}">Close</a>
                    </div>
                </section>
            @endif
            @if ($wallet['paymentMethods']->isNotEmpty())
                <div class="np-settings__cards">
                    @foreach ($wallet['paymentMethods'] as $paymentMethod)
                        <x-storefront.account.payment-method-card :payment-method="$paymentMethod" />
                    @endforeach
                </div>
            @else
                <div class="np-settings__panel"><h2 class="np-settings__heading">No saved payment methods</h2><p class="np-settings__sub">Your saved payment references will appear here.</p></div>
            @endif
        </div>
    </x-storefront.account.shell>
</x-layouts.storefront>
