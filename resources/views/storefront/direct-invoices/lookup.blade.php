<x-layouts.storefront :seo="$seo">
    <section class="nps-type-body np-direct-invoice np-direct-invoice--lookup">
        <div class="np-direct-invoice__container">
            <div class="np-direct-invoice__lookup-wrap">
                <div class="np-direct-invoice__lookup-card">
                    <header class="np-direct-invoice__page-heading">
                        <h1 class="nps-type-h1">Make a payment</h1>
                        <p>Already received an invoice from NextPlay? Find your invoice to review and pay securely.</p>
                    </header>
                    @include('storefront.direct-invoices.partials.messages', ['inlineFields' => ['number', 'email']])
                    <form method="POST" action="{{ route('direct-invoices.find') }}" class="nps-form np-direct-invoice__form" novalidate>
                        @csrf
                        <div class="np-direct-invoice__field">
                            <label for="direct-invoice-number">Invoice number <span class="nps-required" aria-hidden="true">*</span></label>
                            <input id="direct-invoice-number" type="text" name="number" value="{{ old('number') }}" placeholder="Enter your invoice number" required maxlength="80" autocomplete="off" spellcheck="false" aria-invalid="{{ $errors->has('number') ? 'true' : 'false' }}" @error('number') aria-describedby="direct-invoice-number-error" autofocus @enderror>
                            @error('number')<p id="direct-invoice-number-error" class="nps-error" role="alert">{{ $message }}</p>@enderror
                        </div>
                        <div class="np-direct-invoice__field">
                            <label for="direct-invoice-email">Email address <span class="nps-required" aria-hidden="true">*</span></label>
                            <input id="direct-invoice-email" type="email" name="email" value="{{ old('email', ($customer ?? null)?->email) }}" placeholder="Enter your invoice email address" required maxlength="255" autocomplete="email" aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" @error('email') aria-describedby="direct-invoice-email-error" @if(!$errors->has('number')) autofocus @endif @enderror>
                            @error('email')<p id="direct-invoice-email-error" class="nps-error" role="alert">{{ $message }}</p>@enderror
                        </div>
                        <button type="submit" class="btn btn-secondary nps-template-cta np-direct-invoice__action">@include('storefront.direct-invoices.partials.icon', ['icon' => 'search']) Find invoice</button>
                    </form>
                    <div class="np-direct-invoice__stripe">
                        @include('storefront.direct-invoices.partials.icon', ['icon' => 'lock']) Secure payment powered by Stripe
                    </div>
                    {{-- The prototype's demo credentials/button are intentionally replaced by the real private-link flow. --}}
                    <div class="np-direct-invoice__lookup-tip">
                        <p>Use your original private invoice link or sign in to your verified account. Invoice details are available only after verification.</p>
                        @if(empty($customer))
                            <a href="{{ route('login') }}" class="btn btn-outline nps-template-cta np-direct-invoice__action">Sign in to your account</a>
                        @endif
                        <p>Need help? <a href="{{ route('contact') }}">Contact NextPlay.</a></p>
                    </div>
                </div>
            </div>
        </div>
    </section>
</x-layouts.storefront>
