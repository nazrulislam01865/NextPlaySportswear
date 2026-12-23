@props(['paymentMethod'])
<article class="np-settings__panel np-settings__card">
    <div class="np-settings__row">
        <span class="np-settings__brand">{{ ucfirst($paymentMethod->brand) }}</span>
        <div class="np-settings__payment-name">
            <h2>•••• {{ $paymentMethod->last_four }}</h2>
            <p class="np-settings__sub">Expires {{ $paymentMethod->expiryLabel() }}@if($paymentMethod->nickname) · {{ $paymentMethod->nickname }}@endif</p>
            @if($paymentMethod->billing_name)<p class="np-settings__sub">{{ $paymentMethod->billing_name }}</p>@endif
        </div>
        @if($paymentMethod->is_default)<span class="np-settings__badge">Default</span>@endif
    </div>
    <div class="np-settings__actions">
        @unless($paymentMethod->is_default)
            <form method="POST" action="{{ route('account.payment-methods.default', $paymentMethod) }}">
                @csrf @method('PATCH')
                <button class="acct-button acct-button--small" type="submit">Make default</button>
            </form>
        @endunless
        <form method="POST" action="{{ route('account.payment-methods.destroy', $paymentMethod) }}" onsubmit="return confirm('Remove this saved payment method?')">
            @csrf @method('DELETE')
            <button class="acct-button acct-button--small np-settings__remove" type="submit">Remove</button>
        </form>
    </div>
</article>
