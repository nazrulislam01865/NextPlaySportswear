@php
    $countries = app(\App\Services\Storefront\AddressGeography::class)->countries();
    $isEditing = $editingAddress !== null;
    $field = static fn ($name, $fallback = '') => old($name, $editingAddress?->{$name} ?? $fallback);
    $recipient = old('recipient_name', $isEditing ? $editingAddress->formattedName() : auth()->user()->name);
    $region = $field('state');
@endphp
<x-storefront.account.modal id="address-form" :title="$isEditing ? 'Edit address' : 'Add Address'" :open="$showAddressForm || $errors->any()" :close-url="route('account.addresses.index')">
    <form class="nps-form" data-nps-inline novalidate method="POST" action="{{ $isEditing ? route('account.addresses.update', $editingAddress) : route('account.addresses.store') }}" data-account-address-form>
        @csrf
        @if($isEditing) @method('PATCH') @endif
        <div class="acct-modal-body">
            <div class="acct-modal-fields">
                <div class="acct-modal-field" data-address-geography data-regions-url="{{ route('address.regions', ['iso' => '__ISO__']) }}" data-initial-region="{{ $region }}">
                    <label for="country">Country / Region *</label>
                    <select id="country" name="country" data-geo-country autocomplete="country-name" required @error('country') aria-invalid="true" aria-describedby="address-country-error" @enderror>
                        <option value="">Select country</option>
                        @foreach($countries as $country)
                            <option value="{{ $country->country_name }}" data-iso="{{ $country->iso_code }}" data-region-label="{{ $country->region_label }}" data-has-regions="{{ $country->has_regions ? 1 : 0 }}" @selected($field('country', 'United Kingdom') === $country->country_name)>{{ $country->country_name }}</option>
                        @endforeach
                    </select>
                    @error('country')<p class="nps-error" id="address-country-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="acct-modal-field">
                    <label for="address-nickname">Address nickname *</label>
                    <input id="address-nickname" name="nickname" value="{{ $field('nickname', $isEditing ? ($editingAddress->company_name ?: $editingAddress->formattedName()) : '') }}" placeholder="e.g. Club office" required maxlength="80" @error('nickname') aria-invalid="true" aria-describedby="address-nickname-error" @enderror>
                    @error('nickname')<p class="nps-error" id="address-nickname-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="acct-modal-field">
                    <label for="address-use">Use for *</label>
                    <select id="address-use" name="type" required @error('type') aria-invalid="true" aria-describedby="address-use-error" @enderror>
                        @foreach(['shipping' => 'Shipping', 'billing' => 'Billing', 'both' => 'Shipping & billing'] as $value => $label)
                            <option value="{{ $value }}" @selected($field('type', 'shipping') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('type')<p class="nps-error" id="address-use-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="acct-modal-field">
                    <label for="address-premises">Address type *</label>
                    <select id="address-premises" name="premises_type" required @error('premises_type') aria-invalid="true" aria-describedby="address-premises-error" @enderror>
                        @foreach(['business' => 'Business / Commercial', 'residential' => 'Residential'] as $value => $label)
                            <option value="{{ $value }}" @selected($field('premises_type', $isEditing && ! $editingAddress->company_name ? 'residential' : 'business') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('premises_type')<p class="nps-error" id="address-premises-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="acct-modal-field acct-modal-wide">
                    <label for="address-find">Find address</label>
                    <div class="acct-address-lookup">
                        <input id="address-find" type="search" maxlength="30" placeholder="UK: SW1A 1AA / US: 10001" aria-describedby="address-find-help" data-address-find>
                        <button type="button" class="acct-button acct-button--navy" data-address-find-button>Find</button>
                    </div>
                    <small id="address-find-help">Search your saved addresses by postcode, or enter manually below.</small>
                    <span role="status" aria-live="polite" data-address-find-status></span>
                    <select aria-label="Matching saved addresses" data-address-find-results hidden></select>
                    <template data-address-find-options>
                        @foreach($addressBook['addresses'] as $saved)
                            <option value="{{ $saved->id }}" data-country="{{ $saved->country }}" data-postal="{{ $saved->postal_code }}" data-line1="{{ $saved->address_line_1 }}" data-line2="{{ $saved->address_line_2 }}" data-city="{{ $saved->city }}" data-state="{{ $saved->state }}">{{ $saved->address_line_1 }}, {{ $saved->city }} {{ $saved->postal_code }}</option>
                        @endforeach
                    </template>
                </div>
                <div class="acct-modal-field">
                    <label for="recipient_name">Recipient name *</label>
                    <input id="recipient_name" name="recipient_name" value="{{ $recipient }}" placeholder="Full name" autocomplete="name" maxlength="241" required @if($errors->hasAny(['recipient_name','first_name','last_name'])) aria-invalid="true" aria-describedby="address-recipient-error" @endif>
                    @if($errors->hasAny(['recipient_name','first_name','last_name']))<p class="nps-error" id="address-recipient-error" role="alert">{{ $errors->first('recipient_name') ?: 'Enter both a first and last name (2 to 120 characters each).' }}</p>@endif
                </div>
                @foreach([
                    ['company_name','Company / Organisation','organization',160,false,''],
                    ['address_line_1','Address Line 1','address-line1',190,true,''],
                    ['address_line_2','Address Line 2 (optional)','address-line2',190,false,''],
                    ['city','Town / City','address-level2',120,true,''],
                    ['postal_code','Postcode / ZIP Code','postal-code',30,true,'SW1A 1AA'],
                ] as [$name,$label,$autocomplete,$max,$required,$placeholder])
                    <div class="acct-modal-field">
                        <label for="{{ $name }}">{{ $label }}{{ $required ? ' *' : '' }}</label>
                        <input id="{{ $name }}" name="{{ $name }}" value="{{ $field($name) }}" autocomplete="{{ $autocomplete }}" maxlength="{{ $max }}" placeholder="{{ $placeholder }}" @required($required) @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
                        @error($name)<p class="nps-error" id="{{ $name }}-error" role="alert">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <div class="acct-modal-field">
                    <label for="address-phone">Phone</label>
                    <x-storefront.checkout.phone-control name="phone" id="address-phone" :value="$field('phone')" :calling-codes="$countries" :required="false" :stored-phone="$editingAddress?->phone" />
                </div>
                <div class="acct-modal-field">
                    <label for="email">Email</label>
                    <input id="email" name="email" type="email" autocomplete="email" value="{{ $field('email', $isEditing ? '' : auth()->user()->email) }}" maxlength="255" @error('email') aria-invalid="true" aria-describedby="address-email-error" @enderror>
                    @error('email')<p class="nps-error" id="address-email-error" role="alert">{{ $message }}</p>@enderror
                </div>
                <details class="acct-modal-wide acct-address-extra" @if($errors->hasAny(['state','delivery_instruction'])) open @endif>
                    <summary>State / province and delivery notes (optional)</summary>
                    <div class="acct-modal-fields">
                        <div class="acct-modal-field" data-address-region-for="country">
                            <label for="state" data-geo-region-label>State / Province (optional)</label>
                            <select id="state-select" data-geo-region-select hidden disabled aria-label="State / Province"></select>
                            <input id="state" name="state" value="{{ $region }}" data-geo-region-input maxlength="120" autocomplete="address-level1">
                            @error('state')<p class="nps-error" role="alert">{{ $message }}</p>@enderror
                        </div>
                        <div class="acct-modal-field">
                            <label for="delivery_instruction">Delivery notes</label>
                            <textarea rows="2" id="delivery_instruction" name="delivery_instruction" maxlength="{{ \App\Models\CustomerAddress::MAX_DELIVERY_NOTE_CHARACTERS }}">{{ $field('delivery_instruction') }}</textarea>
                            @error('delivery_instruction')<p class="nps-error" role="alert">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </details>
                <div class="acct-modal-wide">
                    <input type="hidden" name="is_default" value="0">
                    <label class="np-settings__check"><input type="checkbox" name="is_default" value="1" @checked($field('is_default'))> Make default for this usage</label>
                </div>
            </div>
        </div>
        <div class="acct-modal-foot">
            <a href="{{ route('account.addresses.index') }}" data-acct-modal-close class="acct-button">Cancel</a>
            <button type="submit" class="acct-button acct-button--navy">Save Changes</button>
        </div>
    </form>
</x-storefront.account.modal>
<script src="{{ asset('js/address-geography.js') }}" defer></script>
<script src="{{ asset('js/account-address-lookup.js') }}" defer></script>
