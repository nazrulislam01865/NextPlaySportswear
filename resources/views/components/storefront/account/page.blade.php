@props([
    'seo' => [],
    'title',
    'subtitle',
    'account' => [],
    'navigation' => [],
    'contentOnly' => false,
    'ancestors' => [],
])

<x-layouts.storefront :seo="$seo">
    <x-storefront.account.frame :title="$title" :subtitle="$subtitle" :account="$account" :navigation="$navigation" :content-only="$contentOnly" :ancestors="$ancestors">
        @isset($titleActions)
            <x-slot:titleActions>{{ $titleActions }}</x-slot:titleActions>
        @endisset
        @isset($actions)
            <x-slot:actions>{{ $actions }}</x-slot:actions>
        @endisset
        @isset($badges)
            <x-slot:badges>{{ $badges }}</x-slot:badges>
        @endisset
        {{ $slot }}
    </x-storefront.account.frame>
</x-layouts.storefront>
