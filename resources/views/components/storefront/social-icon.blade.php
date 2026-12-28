@props(['network'])

@if(in_array($network, ['facebook', 'linkedin', 'instagram'], true))
    <img src="{{ asset('images/social/'.$network.'.svg') }}" alt="" aria-hidden="true"
        width="28" height="28" class="block h-7 w-7 bg-transparent object-contain" decoding="async" />
@endif
