@props([
    'seo' => [],
    'account' => [],
    'navigation' => [],
    'title' => 'Customer Orders',
    'subtitle' => 'Manage payments, production, shipments, returns, refunds, invoices, and repeat orders.',
    'eyebrow' => 'Secure order center',
])

<x-layouts.storefront :seo="$seo">
    <x-storefront.account.shell :title="$title" :subtitle="$subtitle" :account="$account" :navigation="$navigation">
        @isset($actions)
            <x-slot:actions>{{ $actions }}</x-slot:actions>
        @endisset
        {{ $slot }}
    </x-storefront.account.shell>
</x-layouts.storefront>
