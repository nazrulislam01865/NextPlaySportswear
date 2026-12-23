@props(['id', 'title', 'open' => false, 'closeUrl' => null])

<dialog {{ $attributes->class(['acct-modal']) }} id="{{ $id }}" aria-labelledby="{{ $id }}-heading"
    data-acct-modal @if($open) open data-acct-modal-initial @endif
    @if($closeUrl) data-acct-modal-close-url="{{ $closeUrl }}" @endif>
    <div class="acct-modal-head">
        <h2 id="{{ $id }}-heading">{{ $title }}</h2>
        @if($closeUrl)
            <a href="{{ $closeUrl }}" class="acct-modal-cross" data-acct-modal-close aria-label="Close {{ $title }}">×</a>
        @else
            <button type="button" class="acct-modal-cross" data-acct-modal-close aria-label="Close {{ $title }}">×</button>
        @endif
    </div>
    {{ $slot }}
</dialog>
@once
    <script defer src="{{ asset('js/nextplay-account-modal.js') }}"></script>
@endonce
