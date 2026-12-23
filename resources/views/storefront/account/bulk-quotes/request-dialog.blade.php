@php
    $customer = request()->user();
    $defaultCountry = $countries->first(fn ($country) => $shipping && in_array($shipping->country, [$country->country_name, $country->iso_code], true))?->country_name;
    $fullAddress = $shipping ? collect([$shipping->address_line_1, $shipping->address_line_2, $shipping->city])->filter()->implode(', ') : '';
    $captchaNeeded = !app()->environment('local');
    $captchaReady = filled(config('services.recaptcha.site_key')) && filled(config('services.recaptcha.secret_key'));
    $recover = old('_quote_dialog') === 'yes' && $errors->any();
@endphp
<x-storefront.account.modal id="quote-request" title="Request a Bulk Quote" :open="$recover">
    <form action="{{ route('account.bulk-quotes.store') }}" method="POST" enctype="multipart/form-data" data-quote-dialog-form>
        @csrf
        <input type="hidden" name="_quote_dialog" value="yes">
        <input type="hidden" name="company" value="">
        <div class="acct-modal-body">
            @if($recover)
                <div class="acct-alert acct-alert--error" role="alert">
                    <strong>Please check your request.</strong>
                    <ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    <p>If you attached a reference file, select it again.</p>
                </div>
            @endif
            <div data-quote-summary>
                <div class="acct-modal-fields">
                    <label class="acct-modal-field">Team / Organisation *
                        <input name="organization" required minlength="2" maxlength="160" autocomplete="organization" value="{{ old('organization', $customer->company_name ?: $shipping?->company_name) }}">
                    </label>
                    <label class="acct-modal-field">Market *
                        <select name="country" required>
                            <option value="">Select market</option>
                            @foreach($countries as $country)
                                <option value="{{ $country->country_name }}" @selected(old('country', $defaultCountry) === $country->country_name)>{{ $country->country_name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="acct-modal-field">Product / requirement *
                        <input name="quote_product" required minlength="2" maxlength="190" value="{{ old('quote_product') }}">
                    </label>
                    <label class="acct-modal-field">Quantity *
                        <input name="quote_quantity" type="number" inputmode="numeric" min="1" max="99999" step="1" required value="{{ old('quote_quantity') }}">
                    </label>
                    <div data-quote-date-slot>
                        <label class="acct-modal-field" data-quote-date><span>Required delivery date (optional)</span>
                            <input type="date" name="needed_by" value="{{ old('needed_by') }}">
                        </label>
                    </div>
                    <label class="acct-modal-field acct-modal-wide">Requirements
                        <textarea name="additional_notes" rows="3" maxlength="2000" placeholder="Colours, sizes or other requirements">{{ old('additional_notes') }}</textarea>
                    </label>
                    <x-storefront.account.attachment id="account-quote-attachment" label="Reference file"
                        help="Attach artwork, a logo, or a reference for your quotation." />
                </div>
            </div>
            <div data-quote-details hidden>
                <p tabindex="-1" data-quote-instructions>Confirm these details so our team can prepare and deliver your quote.</p>
                <div class="acct-modal-fields">
                    <label class="acct-modal-field">Contact name *
                        <input name="full_name" required minlength="2" maxlength="120" autocomplete="name" value="{{ old('full_name', $customer->name) }}">
                    </label>
                    <div class="acct-modal-field"><label for="account-quote-phone">Phone *</label>
                        <x-storefront.checkout.phone-control name="phone" id="account-quote-phone" :calling-codes="$countries" :value="old('phone', $shipping?->phone ?: $customer->phone)" mode="quote" />
                    </div>
                    <label class="acct-modal-field">Material / fabric *
                        <input name="quote_material" required maxlength="190" value="{{ old('quote_material') }}">
                    </label>
                    <label class="acct-modal-field">Colours *
                        <input name="quote_colors" required maxlength="190" value="{{ old('quote_colors') }}">
                    </label>
                    <label class="acct-modal-field">Sizes / dimensions *
                        <input name="quote_sizes" required maxlength="190" value="{{ old('quote_sizes') }}">
                    </label>
                    <div data-quote-confirm-date></div>
                    <label class="acct-modal-field acct-modal-wide">Shipping address *
                        <textarea name="shipping_address" required minlength="8" maxlength="500" rows="2">{{ old('shipping_address', $fullAddress) }}</textarea>
                    </label>
                    <label class="acct-modal-field">State / province (optional)
                        <input name="state_province" maxlength="120" value="{{ old('state_province', $shipping?->state) }}">
                    </label>
                    <label class="acct-modal-field">Postal code (optional)
                        <input name="postal_code" maxlength="40" value="{{ old('postal_code', $shipping?->postal_code) }}">
                    </label>
                    @if($captchaNeeded)
                        <div class="acct-modal-field acct-modal-wide">
                            @if($captchaReady)
                                <div class="g-recaptcha" data-sitekey="{{ config('services.recaptcha.site_key') }}"></div>
                            @else
                                <p role="alert">Verification is temporarily unavailable. Please try again later.</p>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>
        <div class="acct-modal-foot">
            <button type="button" class="acct-button" data-acct-modal-close>Cancel</button>
            <button type="button" class="acct-button" data-quote-back hidden>Back</button>
            <button type="submit" class="acct-button acct-button--navy" data-quote-submit data-unavailable="{{ $captchaNeeded && !$captchaReady ? 'yes' : 'no' }}">Submit Request</button>
        </div>
    </form>
</x-storefront.account.modal>
<script src="{{ asset('js/account-bulk-quote-dialog.js') }}" defer></script>
