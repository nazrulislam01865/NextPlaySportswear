@php
    $defaultMethod = collect($paymentOptions)->firstWhere('is_default', true) ?: collect($paymentOptions)->first();
    $defaultCode = (string) ($defaultMethod['code'] ?? '');
    $selectedCode = collect($paymentOptions)->contains('code', old('payment_method')) ? (string) old('payment_method') : $defaultCode;
@endphp

<div class="np-pay">
    <form method="POST" action="{{ route('account.orders.pay.store', $order) }}" class="acct-panel np-pay-method">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', (string) \Illuminate\Support\Str::uuid()) }}">

        <h2 id="np-pay-method-title">Payment Method</h2>
        <p class="np-pay-lead">Choose how you would like to pay for your order.</p>

        @if($retryMode && $order->payments->first()?->failure_message)
            <p class="np-pay-note np-pay-note--error"><strong>Latest payment issue:</strong> {{ $order->payments->first()->failure_message }}</p>
        @endif
        @if(isset($installment) && $installment)
            <p class="np-pay-note"><strong>{{ ucfirst($installment->kind) }} due:</strong>
                {{ \App\Support\MarketContext::format(\App\Payments\Money::fromMinor((int) $installment->amount_minor, (string) $order->currency), $order->currency ?: 'USD') }}.
                The remaining balance stays payable under the accepted quotation. A deposit does not release production.</p>
        @endif
        @error('payment_method')<p class="np-pay-note np-pay-note--error" role="alert">{{ $message }}</p>@enderror

        @if(empty($paymentOptions))
            <p class="np-pay-note">No payment gateway is currently configured for this order. Ask an administrator to configure Stripe or enable a manual method.</p>
        @else
            <div class="np-pay-options" role="radiogroup" aria-labelledby="np-pay-method-title">
                @foreach($paymentOptions as $option)
                    <label class="np-pay-option">
                        <input type="radio" name="payment_method" value="{{ $option['code'] }}" data-pay-kind="{{ $option['provider'] === 'stripe' ? 'stripe' : ($option['requires_provider_redirect'] ? 'redirect' : 'manual') }}" @checked($selectedCode === $option['code'])>
                        <x-storefront.account.icon name="payment" :size="44" class="np-pay-option-icon" />
                        <span class="np-pay-option-text">
                            <strong>{{ $option['label'] }}</strong>
                            <span>{{ $option['description'] }}</span>
                            @if($option['provider'] === 'stripe')
                                <span>{{ $option['instructions'] ?: 'Secure checkout with Stripe.' }}</span>
                            @endif
                        </span>
                    </label>
                @endforeach
            </div>
        @endif

        <div class="np-pay-secure">
            <x-storefront.account.icon name="secure" :size="38" />
            <div>
                <strong>Secure online payment</strong>
                <p>NextPlay does not collect your card details. Your payment is confirmed after provider verification.</p>
            </div>
        </div>

        <div class="np-pay-submit">
            <button class="acct-button acct-button--primary" type="submit" @disabled(empty($paymentOptions))>
                @if($retryMode)
                    <span>Retry Secure Payment</span>
                @else
                    {{-- The label follows the selected method through CSS. --}}
                    <span data-pay-label="stripe">Continue to Stripe</span>
                    <span data-pay-label="redirect">Continue to Secure Provider</span>
                    <span data-pay-label="manual">Submit Payment Request</span>
                @endif
                <x-storefront.account.icon name="arrow-right" :size="20" />
            </button>
        </div>
    </form>

    <x-storefront.account.orders.summary :order="$order" :installment="$installment ?? null" />
</div>
