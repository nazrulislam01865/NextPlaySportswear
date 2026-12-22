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
        @if ($badge)
            <p class="np-account-rewards-badge">{{ $badge }}</p>
        @endif
        {{ $slot }}
    </x-storefront.account.frame>
</x-layouts.storefront>
