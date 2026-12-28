@if(is_string(session('status')) && session('status') !== '')
    <p class="np-direct-invoice__notice" role="status">{{ session('status') }}</p>
@endif
@php
    // Visible form fields show their real validation errors directly underneath.
    // Non-field/payment-state errors still appear here, without repeating
    // the errors already associated with a field.
    $nonFieldErrors = collect($errors->getMessages())->except($inlineFields ?? [])->flatten();
@endphp
@if($nonFieldErrors->isNotEmpty())
    <div class="np-direct-invoice__notice np-direct-invoice__notice--error" role="alert">
        <p><strong>Please review the following:</strong></p>
        <ul>
            @foreach($nonFieldErrors as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
