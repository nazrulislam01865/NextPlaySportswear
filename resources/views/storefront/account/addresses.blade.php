<x-layouts.storefront :seo="$seo">
    <x-storefront.account.shell title="Saved Addresses" subtitle="Shipping and billing addresses for future orders." :account="$account" :navigation="$navigation">
        <x-slot:actions>
            <a class="acct-button acct-button--primary" href="{{ route('account.addresses.index', ['add' => 1]) }}#address-form" @unless($editingAddress) data-acct-modal-open="address-form" @endunless>Add Address</a>
        </x-slot:actions>
        <div class="np-settings">
            @if ($addressBook['addresses']->isNotEmpty())
                <div class="np-settings__cards">
                    @foreach ($addressBook['addresses'] as $address)
                        <x-storefront.account.address-card :address="$address" :selected="$editingAddress?->is($address) ?? false" />
                    @endforeach
                </div>
            @else
                <div class="np-settings__panel"><h2 class="np-settings__heading">No saved addresses</h2><p class="np-settings__sub">Add your first shipping or billing address to use it at checkout.</p></div>
            @endif
            @include('storefront.account.partials.address-dialog')
        </div>
    </x-storefront.account.shell>
</x-layouts.storefront>
