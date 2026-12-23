@props([
    'seo' => [],
    'title',
    'subtitle',
    'account' => [],
    'navigation' => [],
    'breadcrumb',
    'badge' => null,
])

<x-layouts.storefront :seo="$seo">
    <x-storefront.account.frame :title="$title" :subtitle="$subtitle" :account="$account" :navigation="$navigation">
        @isset($actions)
            <x-slot:actions>{{ $actions }}</x-slot:actions>
        @endisset
        @isset($badges)
            <x-slot:badges>{{ $badges }}</x-slot:badges>
        @endisset
        @if ($badge)
            <p class="np-account-rewards-badge">{{ $badge }}</p>
        @endif
        {{ $slot }}
    </x-storefront.account.frame>
</x-layouts.storefront>
