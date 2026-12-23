@props(['address', 'selected' => false])
<article class="np-settings__panel np-settings__card">
    <div><span class="np-settings__badge">{{ $address->is_default ? 'Default · ' : '' }}{{ $address->country }}</span></div>
    <h2 class="np-settings__card-title">{{ $address->nickname ?: ($address->company_name ?: $address->formattedName()) }}</h2>
    <p class="np-settings__sub">{{ $address->typeLabel() }}@if($address->premises_type) · {{ $address->premises_type === 'business' ? 'Business / Commercial' : 'Residential' }}@endif</p>
    <address class="np-settings__address">
        <span>{{ $address->formattedName() }}</span>
        @if($address->company_name)<span>{{ $address->company_name }}</span>@endif
        <span>{{ $address->address_line_1 }}</span>
        @if($address->address_line_2)<span>{{ $address->address_line_2 }}</span>@endif
        <span>{{ $address->city }}{{ $address->state ? ', '.$address->state : '' }}{{ $address->postal_code ? ', '.$address->postal_code : '' }}</span>
        <span>{{ $address->country }}</span>
        @if($address->phone)<span>{{ $address->phone }}</span>@endif
        @if($address->email)<span>{{ $address->email }}</span>@endif
    </address>
    <div class="np-settings__actions">
        <a class="acct-button acct-button--small" href="{{ route('account.addresses.index', ['edit' => $address->getKey()]) }}#address-form" @if($selected) data-acct-modal-open="address-form" @endif>Edit</a>
        <form method="POST" action="{{ route('account.addresses.destroy', $address) }}" onsubmit="return confirm('Remove this saved address?')">
            @csrf @method('DELETE')
            <button type="submit" class="acct-button acct-button--small np-settings__remove">Remove</button>
        </form>
        @unless ($address->is_default)
            <form method="POST" action="{{ route('account.addresses.default', $address) }}">
                @csrf @method('PATCH')
                <button type="submit" class="acct-button acct-button--small">Make default</button>
            </form>
        @endunless
    </div>
</article>
