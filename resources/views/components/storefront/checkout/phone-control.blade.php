@props(['name', 'id', 'value' => '', 'callingCodes' => null, 'checkoutMarket' => false, 'errorName' => null, 'required' => true, 'mode' => 'full', 'storedPhone' => null, 'placeholder' => 'Phone number'])
@php
    $geography = $checkoutMarket ? app(\App\Services\Storefront\AddressGeography::class) : null;
    $restricted = $geography?->restrictedCheckoutIso() !== null;
    $codes = collect($geography?->checkoutCountries(delivery: false) ?? $callingCodes ?? \App\Support\PhoneNumberPlan::active())
        ->filter(fn($c) => \App\Support\PhoneNumberPlan::lengths($c->iso_code, $c->dial_code));
    $quote = $mode === 'quote';
    $siblingName = fn($key) => str_ends_with($name, '[phone]') ? substr($name, 0, -7).'['.$key.']' : $key;
    $errorKey = $errorName ?: $name;
    $oldPrefix = str_contains($errorKey, '.') ? substr($errorKey, 0, strrpos($errorKey, '.') + 1) : '';
    $original = is_string($value) ? trim($value) : '';
    $numeric = preg_match('/^\+[0-9 ().-]+$/D', $original) ? '+'.preg_replace('/[^0-9]/', '', $original) : '';
    $detected = $numeric ? $codes->sortByDesc(fn($code) => strlen($code->dial_code))->first(fn($code) => str_starts_with($numeric, $code->dial_code)) : null;
    $oldId = old($oldPrefix.'phone_country_code_id');
    // Do not reinterpret a stored/previous foreign number under a different calling code.
    $foreign = $restricted && (($oldId !== null && ! $codes->contains(fn($code) => is_scalar($oldId) && (string)$code->id === (string)$oldId))
        || ($oldId === null && $original !== '' && ! $geography->allowsCheckoutPhone($original)));
    if ($foreign) $original = '';
    $current = (is_scalar($oldId) ? $codes->first(fn($c) => (string) $c->id === (string) $oldId) : null)
        ?? $detected ?? $codes->firstWhere('iso_code', 'GB') ?? $codes->first();
    $legacy = ! $restricted && is_string($storedPhone) && $storedPhone !== '' && ! \App\Support\PhoneNumberPlan::acceptsInternational($storedPhone);
    $keep = $legacy && ($oldId === 'keep' || ($oldId === null && $original === $storedPhone));
    $digits = $detected ? substr($numeric, strlen($detected->dial_code)) : $original;
    $local = old($oldPrefix.($quote ? 'phone' : 'phone_national'), $digits);
    $local = ! $foreign && is_string($local) ? $local : '';
    if ($keep) $local = preg_replace('/[^0-9]/', '', $storedPhone);
    $lengths = $current ? \App\Support\PhoneNumberPlan::lengths($current->iso_code, $current->dial_code) : [];
    $pattern = $lengths ? implode('|', array_map(fn($n) => '[0-9]{'.$n.'}', $lengths)) : '(?!)';
@endphp
@once
<link rel="stylesheet" href="{{ asset('css/country-phone.css') }}?v=joined-2-central-type1">
<script defer src="{{ asset('js/country-phone.js') }}?v=regional-3"></script>
@endonce
<div class="np-checkout__phone np-checkout__phone-control nps-country-phone {{ $quote ? 'bulk-quote-phone-control' : '' }}" data-phone-control @if($restricted) data-region-phone @endif>
    <div class="nps-phone-prefix">
        <span class="nps-phone-prefix-face" aria-hidden="true"><span data-phone-prefix-text></span><svg viewBox="0 0 16 16" width="14" height="14" fill="none" stroke="currentColor" stroke-width="1.5" focusable="false"><path d="m3.5 6 4.5 4.5L12.5 6"/></svg></span>
    <select id="{{ $id }}-country-code" name="{{ $siblingName('phone_country_code_id') }}" class="np-checkout__phone-code {{ $quote ? 'bulk-quote-phone-code-select' : '' }}" data-phone-dial data-nps-dropdown="phone" aria-label="Country calling code" @required($required)>
        @if($legacy)<option value="keep" data-saved-digits="{{ preg_replace('/[^0-9]/', '', $storedPhone) }}" @selected($keep)>Keep saved</option>@endif
        @foreach($codes as $code)
            <option value="{{ $code->id }}" data-dial="{{ $code->dial_code }}" data-flag="{{ $code->flagEmoji() }}" data-lengths="{{ implode(',', \App\Support\PhoneNumberPlan::lengths($code->iso_code, $code->dial_code)) }}" data-country-name="{{ $code->country_name }}" title="{{ $code->country_name }} {{ $code->dial_code }}" @selected(! $keep && (string)$current?->id === (string)$code->id)>{{ $code->flagEmoji() }} {{ $code->dial_code }} · {{ $code->iso_code }}</option>
        @endforeach
    </select>
    </div>
    <input class="np-checkout__phone-input" id="{{ $id }}" name="{{ $quote ? $name : $siblingName('phone_national') }}" data-phone-local type="tel" inputmode="numeric" autocomplete="tel-national" pattern="{{ $keep ? '[0-9]*' : $pattern }}" @if($lengths && ! $keep) maxlength="{{ max($lengths) }}" @endif placeholder="{{ $placeholder }}" value="{{ $local }}" @required($required) aria-describedby="{{ $id }}-hint{{ $errors->has($errorKey) ? ' '.$id.'-error' : '' }}" @if($errors->has($errorKey)) aria-invalid="true" @endif>
    @unless($quote)<input type="hidden" name="{{ $name }}" value="{{ $original }}" data-phone-full data-address-name="phone">@endunless
</div>
<small id="{{ $id }}-hint" class="nps-phone-hint" data-phone-hint="{{ $id }}" aria-live="polite"></small>
@if($restricted && $codes->isEmpty())<p class="nps-error" role="alert">Checkout is unavailable for this shopping region. Please contact support.</p>@endif
@error($errorKey)<p class="nps-error" id="{{ $id }}-error" role="alert">{{ $message }}</p>@enderror
@error($oldPrefix.'phone_country_code_id')<p class="nps-error" role="alert">{{ $message }}</p>@enderror
