@props([
    'title' => 'My Account',
    'subtitle' => 'Manage your NextPlay Sportswear customer profile, orders, quotes, and saved designs.',
    'account' => [],
    'navigation' => [],
    'fullWidth' => false,
])

<x-storefront.account.frame :title="$title" :subtitle="$subtitle" :account="$account" :navigation="$navigation" :full-width="$fullWidth">
        @isset($actions)
            <x-slot:actions>{{ $actions }}</x-slot:actions>
        @endisset
        @isset($badges)
            <x-slot:badges>{{ $badges }}</x-slot:badges>
        @endisset
    {{ $slot }}
</x-storefront.account.frame>
