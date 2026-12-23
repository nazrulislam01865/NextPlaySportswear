@props(['id', 'label', 'help', 'name' => 'attachment', 'errorBag' => 'default'])
@php
    // Use the product-detail dropzone's own configured icon and wording, not a copy.
    $ui = \App\Support\ProductStorefrontUi::globalSettings();
    $ui['artwork_drop_icon'] = filled($ui['artwork_drop_icon'] ?? null)
        ? \App\Support\PublicMedia::url((string) $ui['artwork_drop_icon']) : null;
    $error = $errors->getBag($errorBag)->first($name);
@endphp
<div class="acct-modal-wide acct-modal-upload" data-acct-attachment>
    <label id="{{ $id }}-label" for="{{ $id }}">{{ $label }} <small>(Optional)</small></label>
    <label class="np-proto-upload-dropzone" for="{{ $id }}" data-acct-drop>
        <x-storefront.product.customizer.upload-dropzone-content :ui="$ui" />
        <input id="{{ $id }}" name="{{ $name }}" type="file" accept=".pdf,.jpg,.jpeg,.png"
               aria-labelledby="{{ $id }}-label" aria-describedby="{{ $id }}-formats {{ $id }}-help {{ $id }}-err"
               @if($error) aria-invalid="true" @endif>
    </label>
    <small id="{{ $id }}-formats" class="np-shared-artwork-help">{{ $ui['artwork_formats_label'] }}: PDF, JPG, JPEG, PNG · 10 MB / file · 1 file</small>
    <small id="{{ $id }}-help" class="np-shared-artwork-help">{{ $help }}</small>
    <div data-acct-file-choice hidden><span data-acct-file-name aria-live="polite"></span>
        <button type="button" data-acct-file-clear class="acct-button acct-button--small" aria-label="Remove selected file">Remove</button></div>
    <small id="{{ $id }}-err" class="nps-error" role="alert" @unless($error) hidden @endunless>{{ $error }}</small>
</div>
@once
    <script defer src="{{ asset('js/account-attachment.js') }}"></script>
@endonce
