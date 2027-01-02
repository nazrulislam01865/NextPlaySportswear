@props(['title' => 'Admin', 'eyebrow' => null, 'subtitle' => null, 'compactHeader' => false, 'storefrontUrl' => null, 'mediaGalleryHeader' => false, 'bulkQuoteDetail' => false, 'commerceForm' => false])
@php
    // Single route gate for this incremental Catalog design-system rollout.
    // Catalog-only design controls do not apply to the dashboard prototype.
    // Other admin routes and their shared controls remain unchanged.
    $catalogDesignSystemActive = request()->routeIs(
        'admin.products.*',
        'admin.product-detail-controls.*',
        'admin.media-library.*',
        'admin.categories.*',
        'admin.attributes.*',
        'admin.menus.*',
        'admin.personalization-categories.*',
        'admin.personalization-templates.*'
    );
    // Reuse the central forms guideline on the requested commerce list/settings screens only.
    $commerceFormSystemActive = $commerceForm || request()->routeIs(
        'admin.orders.index',
        'admin.direct-invoices.*',
        'admin.direct-invoice-emails.*',
        'admin.storefront-currencies.*',
        'admin.bulk-quotes.index',
        'admin.contact-requests.index',
        'admin.returns.index',
        'admin.customers.index',
        'admin.reward-program.edit'
    );
@endphp
<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <script defer src="{{ asset('js/viewer-time.js') }}?v=20261020a"></script>
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $title }} | NextPlay Admin</title>
    <link rel="icon" href="{{ \App\Support\StorefrontBranding::faviconUrl() }}">
    <x-admin.sidebar-prepaint-state />
    @vite(['resources/css/admin.css', 'resources/js/admin.js'])
    {{-- Catalog design controls: one opt-in stylesheet, shared across the selected
         Catalog pages and their subpages. Existing routes and behavior unchanged. --}}
    @if($catalogDesignSystemActive)
        <link rel="stylesheet" href="{{ asset('css/nextplay-admin-catalog-design-system-20261104.css') }}?v=8c449e39b9">
    @endif
    {{-- Shared admin UX fixes ship as versioned public assets (no Vite rebuild required). --}}
    <link rel="stylesheet" href="{{ asset('css/nextplay-admin-ui-fixes-20261104.css') }}?v=49124ffe9d">
    <link rel="stylesheet" href="{{ asset('css/nextplay-admin-alignment-fixes-20261104b.css') }}?v=1942f2eb39">
    @if($commerceFormSystemActive)
        <link rel="stylesheet" href="{{ asset('css/nextplay-admin-commerce-forms.css') }}?v=20261228central5">
    @endif
    <script defer src="{{ asset('js/nextplay-admin-ui-fixes-20261104.js') }}?v=1"></script>
    @if(request()->routeIs('admin.dashboard'))
        <link rel="stylesheet" href="{{ asset('css/nextplay-dashboard-prototype.css') }}?v=8d67ee981d">
        <script defer src="{{ asset('js/nextplay-dashboard-prototype.js') }}?v=20261113d"></script>
    @endif
    @stack('admin-page-styles')
    @php
        $adminPusherEnabled = filled(config('services.pusher.key'))
            && filled(config('services.pusher.secret'))
            && filled(config('services.pusher.app_id'))
            && filled(config('services.pusher.cluster'));
        $adminNotificationsJsVersion = file_exists(public_path('js/admin-notifications.js'))
            ? filemtime(public_path('js/admin-notifications.js'))
            : time();
    @endphp
</head>
<body
    @class([
        'admin-clean-ui',
        'admin-ui-compact',
        'np-catalog-system' => $catalogDesignSystemActive,
        'np-commerce-form-system' => $commerceFormSystemActive,
        'np-dashboard-shell' => request()->routeIs('admin.dashboard'),
    ])
    x-data="{ sidebarOpen: false }"
    x-effect="document.documentElement.classList.toggle('overflow-hidden', sidebarOpen)"
    @keydown.escape.window="sidebarOpen = false"
>
    <a class="admin-skip-link" href="#admin-main-content">Skip to main content</a>
    <div class="min-h-screen lg:grid lg:grid-cols-[var(--admin-sidebar-width,256px)_minmax(0,1fr)] lg:items-start" data-admin-shell>
        <div x-cloak x-show="sidebarOpen" x-transition.opacity class="fixed inset-0 z-40 bg-slate-950/60 lg:hidden" @click="sidebarOpen = false" aria-hidden="true"></div>

        <aside
            id="admin-sidebar"
            class="fixed inset-y-0 left-0 z-50 flex h-screen max-h-screen w-[min(86vw,var(--admin-sidebar-width,256px))] -translate-x-full flex-col overflow-hidden bg-brand-dark text-white shadow-2xl transition-transform duration-200 lg:sticky lg:top-0 lg:h-screen lg:max-h-screen lg:w-[var(--admin-sidebar-width,256px)] lg:translate-x-0 lg:self-start lg:shadow-none"
            :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
            aria-label="Admin navigation"
        >
            <div class="flex h-[72px] shrink-0 items-center justify-between overflow-hidden" style="padding-inline:0!important;border:0!important">
                <a href="{{ route('admin.dashboard') }}" class="flex min-w-0 flex-1 items-center justify-center overflow-hidden font-black" style="min-width:0;width:100%;max-width:100%;height:100%;border:0!important;border-radius:0!important;box-shadow:none!important;background:transparent!important" @click="sidebarOpen = false">
                    <x-admin.brand-identity variant="sidebar" />
                </a>
                <button type="button" class="grid h-10 w-10 shrink-0 place-items-center rounded-lg text-2xl text-slate-300 hover:bg-white/10 lg:hidden" @click="sidebarOpen = false" aria-label="Close sidebar">×</button>
            </div>

            {{-- Use the shared, scrollable and resizable admin sidebar on every route. --}}
            <nav data-admin-sidebar-nav class="admin-sidebar-nav min-h-0 flex-1 overflow-y-auto overscroll-contain px-3 py-4 text-sm" @click="if ($event.target.closest('a')) sidebarOpen = false">
                @php
                    $adminUser = auth('admin')->user();
                    $canAdmin = static fn (string $permission): bool => (bool) ($adminUser?->canAdmin($permission) ?? false);
                    $directSalesOrderView = $canAdmin('direct_invoices.view') && (
                        (request()->routeIs('admin.orders.index') && request()->query('source') === 'direct_invoice')
                        || (request()->routeIs('admin.orders.show') && request()->query('view') === 'direct')
                    );
                @endphp

                <p class="px-3 pb-2 text-[length:var(--np-type-micro)] font-black uppercase tracking-[.2em] text-slate-500">Main Menu</p>
                @if($canAdmin('dashboard.view'))
                    <x-admin.sidebar-link :href="route('admin.dashboard')" :active="request()->routeIs('admin.dashboard')" icon="▦">Dashboard</x-admin.sidebar-link>
                @endif

                @if($canAdmin('products.view') || $canAdmin('product_detail_controls.view') || $canAdmin('categories.view') || $canAdmin('attributes.view') || $canAdmin('menus.view') || $canAdmin('media.view') || $canAdmin('customization.view'))
                    <p class="mt-6 px-3 pb-2 text-[length:var(--np-type-micro)] font-black uppercase tracking-[.2em] text-slate-500">Catalog</p>
                    @if($canAdmin('products.view'))
                        <x-admin.sidebar-link :href="route('admin.products.index')" :active="request()->routeIs('admin.products.*')" icon="◇">Products</x-admin.sidebar-link>
                    @endif
                    @if(($canAdmin('product_detail_controls.view') || $canAdmin('products.view')) && \Illuminate\Support\Facades\Route::has('admin.product-detail-controls.edit'))
                        <x-admin.sidebar-link :href="route('admin.product-detail-controls.edit')" :active="request()->routeIs('admin.product-detail-controls.*')" icon="▦">Product Detail Controls</x-admin.sidebar-link>
                    @endif
                    @if($canAdmin('media.view'))
                        <x-admin.sidebar-group
                            label="Media"
                            icon="▧"
                            :active="request()->routeIs('admin.media-library.*')"
                        >
                            <x-admin.sidebar-sub-link
                                :href="route('admin.media-library.index')"
                                :active="request()->routeIs('admin.media-library.index')"
                            >Gallery</x-admin.sidebar-sub-link>
                            @if($canAdmin('media.manage'))
                                <x-admin.sidebar-sub-link
                                    :href="route('admin.media-library.upload')"
                                    :active="request()->routeIs('admin.media-library.upload')"
                                >Upload Media File</x-admin.sidebar-sub-link>
                            @endif
                        </x-admin.sidebar-group>
                    @endif
                    @if($canAdmin('categories.view'))
                        <x-admin.sidebar-link :href="route('admin.categories.index')" :active="request()->routeIs('admin.categories.*')" icon="⌘">Categories</x-admin.sidebar-link>
                    @endif
                    @if($canAdmin('attributes.view'))
                        <x-admin.sidebar-link :href="route('admin.attributes.index')" :active="request()->routeIs('admin.attributes.*')" icon="◫">Catalog Attributes</x-admin.sidebar-link>
                    @endif
                    @if($canAdmin('menus.view'))
                        <x-admin.sidebar-link :href="route('admin.menus.index')" :active="request()->routeIs('admin.menus.*')" icon="☷">Navigation Menus</x-admin.sidebar-link>
                    @endif
                    @if($canAdmin('customization.view'))
                        <x-admin.sidebar-link :href="route('admin.personalization-categories.index')" :active="request()->routeIs('admin.personalization-categories.*')" icon="◇">Personalization Categories</x-admin.sidebar-link>
                    @endif
                @endif

                @if($canAdmin('products.view') || $canAdmin('customization.view') || $canAdmin('shipping.view') || $canAdmin('coupons.view') || $canAdmin('coupons.manage') || $canAdmin('orders.view') || $canAdmin('storefront_currencies.view'))
                    <p class="mt-6 px-3 pb-2 text-[length:var(--np-type-micro)] font-black uppercase tracking-[.2em] text-slate-500">Master Data</p>
                    @php
                        $customizationMenuGroups = \App\Enums\JerseyCustomizationType::menuGroups();
                        $primaryCustomizationMenuGroups = array_filter(
                            $customizationMenuGroups,
                            static fn (array $group): bool => version_compare($group['number'], '1.19', '<')
                        );
                        $isCustomizationActive = request()->routeIs('admin.jersey-customization-options.*');
                        $isSizeOptionActive = request()->routeIs('admin.size-option-groups.*');
                        $activeCustomizationType = request()->route('type');
                        $activeCustomizationOption = request()->route('jerseyCustomizationOption');

                        if (! $activeCustomizationType && $activeCustomizationOption instanceof \App\Models\JerseyCustomizationOption) {
                            $activeCustomizationType = $activeCustomizationOption->type instanceof \App\Enums\JerseyCustomizationType
                                ? $activeCustomizationOption->type->value
                                : (string) $activeCustomizationOption->type;
                        }

                        if (! $activeCustomizationType && old('type')) {
                            $activeCustomizationType = old('type');
                        }

                        $activeCustomizationTypeEnum = \App\Enums\JerseyCustomizationType::tryFrom((string) $activeCustomizationType);
                        $activeCustomizationGroup = $activeCustomizationTypeEnum?->group();
                        $activeSizeCustomizationGroup = request()->query('customization', 'jersey');
                        $trainingVestMenuGroups = \App\Enums\TrainingVestCustomizationType::menuGroups();
                        $trainingVestExtensionGroup = $customizationMenuGroups['training_vest'] ?? null;
                        $isTrainingVestExtensionActive = $isCustomizationActive && $activeCustomizationGroup === 'training_vest';
                        $afterTrainingVestCustomizationGroups = \App\Support\ProductCustomizationMenuRegistry::afterTrainingVestGroups($customizationMenuGroups);
                        $trailingMasterDataNumbers = \App\Support\ProductCustomizationMenuRegistry::trailingMasterDataNumbers();
                        $isWorldCupCustomizationActive = request()->routeIs('admin.world-cup-customization-options.*');
                        $activeWorldCupCustomizationType = request()->route('type');
                        $activeWorldCupCustomizationOption = request()->route('worldCupCustomizationOption');
                        if (! $activeWorldCupCustomizationType && $activeWorldCupCustomizationOption instanceof \App\Models\WorldCupCustomizationOption) {
                            $activeWorldCupCustomizationType = $activeWorldCupCustomizationOption->type instanceof \App\Enums\WorldCupCustomizationType
                                ? $activeWorldCupCustomizationOption->type->value
                                : (string) $activeWorldCupCustomizationOption->type;
                        }
                        if (! $activeWorldCupCustomizationType && request()->routeIs('admin.world-cup-customization-options.*') && old('type')) {
                            $activeWorldCupCustomizationType = old('type');
                        }
                        $activeWorldCupTypeEnum = \App\Enums\WorldCupCustomizationType::tryFrom((string) $activeWorldCupCustomizationType);
                        $activeWorldCupCategory = $activeWorldCupTypeEnum?->categoryKey();
                        $worldCupCustomizationCategories = \App\Support\WorldCupCustomizationRegistry::menuCategories();

                        $isTrainingVestCustomizationActive = request()->routeIs('admin.training-vest-customization-options.*') || request()->routeIs('admin.training-vest-size-option-groups.*');
                        $activeTrainingVestCustomizationType = request()->route('type');
                        $activeTrainingVestCustomizationOption = request()->route('trainingVestCustomizationOption');

                        if (! $activeTrainingVestCustomizationType && $activeTrainingVestCustomizationOption instanceof \App\Models\TrainingVestCustomizationOption) {
                            $activeTrainingVestCustomizationType = $activeTrainingVestCustomizationOption->type instanceof \App\Enums\TrainingVestCustomizationType
                                ? $activeTrainingVestCustomizationOption->type->value
                                : (string) $activeTrainingVestCustomizationOption->type;
                        }

                        if (! $activeTrainingVestCustomizationType && request()->routeIs('admin.training-vest-size-option-groups.*')) {
                            $activeTrainingVestCustomizationType = \App\Enums\TrainingVestCustomizationType::Size->value;
                        }

                        if (! $activeTrainingVestCustomizationType && old('type')) {
                            $activeTrainingVestCustomizationType = old('type');
                        }

                        if (! array_key_exists((string) $activeSizeCustomizationGroup, $customizationMenuGroups) || ! \App\Support\ProductSizing::supportsMasterDataSizeOptions((string) $activeSizeCustomizationGroup)) {
                            $activeSizeCustomizationGroup = 'jersey';
                        }
                    @endphp
                    <x-admin.sidebar-group
                        label="Master Data"
                        icon="◈"
                        :active="$isCustomizationActive || request()->routeIs('admin.personalization-templates.*') || $isSizeOptionActive || $isTrainingVestCustomizationActive || $isWorldCupCustomizationActive || request()->routeIs('admin.production-methods.*') || request()->routeIs('admin.shipping-methods.*') || request()->routeIs('admin.faqs.*') || request()->routeIs('admin.genders.*') || request()->routeIs('admin.time-zones.*') || request()->routeIs('admin.country-calling-codes.*') || request()->routeIs('admin.country-regions.*') || request()->routeIs('admin.country-geography.*') || request()->routeIs('admin.bulk-quote-budget-ranges.*') || request()->routeIs('admin.bulk-quote-payment-terms.*') || request()->routeIs('admin.artwork-preferences.*') || request()->routeIs('admin.storefront-currencies.*')"
                    >
                        @if($canAdmin('customization.view'))
                        @foreach($primaryCustomizationMenuGroups as $groupKey => $customizationGroup)
                            <x-admin.sidebar-product-customization-group
                                :group-key="$groupKey"
                                :group="$customizationGroup"
                                :is-customization-active="$isCustomizationActive"
                                :is-size-option-active="$isSizeOptionActive"
                                :active-customization-type="$activeCustomizationType"
                                :active-customization-group="$activeCustomizationGroup"
                                :active-size-customization-group="$activeSizeCustomizationGroup"
                            />
                        @endforeach

                        @foreach($trainingVestMenuGroups as $groupKey => $trainingVestGroup)
                            <x-admin.sidebar-customization-group
                                :number="$trainingVestGroup['number']"
                                :label="$trainingVestGroup['label']"
                                :active="$isTrainingVestCustomizationActive || $isTrainingVestExtensionActive"
                            >
                                    <x-admin.sidebar-customization-type-links
                                        :types="$trainingVestGroup['types']"
                                        route-name="admin.training-vest-customization-options.type"
                                        :is-active="$isTrainingVestCustomizationActive"
                                        :active-type="$activeTrainingVestCustomizationType"
                                    />

                                    @if($trainingVestExtensionGroup)
                                        <x-admin.sidebar-customization-type-links
                                            :types="$trainingVestExtensionGroup['types']"
                                            route-name="admin.jersey-customization-options.type"
                                            :is-active="$isCustomizationActive"
                                            :active-type="$activeCustomizationType"
                                        />
                                    @endif
                            </x-admin.sidebar-customization-group>
                        @endforeach

                        @foreach($afterTrainingVestCustomizationGroups as $groupKey => $customizationGroup)
                            @if($groupKey === 'world_cup')
                                <x-admin.sidebar-customization-group
                                    :number="$customizationGroup['number']"
                                    :label="$customizationGroup['label']"
                                    :active="$isWorldCupCustomizationActive"
                                >
                                    @foreach($worldCupCustomizationCategories as $worldCupCategoryKey => $worldCupCategory)
                                        <x-admin.sidebar-customization-group
                                            :number="$worldCupCategory['number']"
                                            :label="$worldCupCategory['label']"
                                            :active="$isWorldCupCustomizationActive && $activeWorldCupCategory === $worldCupCategoryKey"
                                        >
                                            <x-admin.sidebar-customization-type-links
                                                :types="$worldCupCategory['types']"
                                                route-name="admin.world-cup-customization-options.type"
                                                :is-active="$isWorldCupCustomizationActive"
                                                :active-type="$activeWorldCupCustomizationType"
                                            />
                                        </x-admin.sidebar-customization-group>
                                    @endforeach
                                </x-admin.sidebar-customization-group>
                            @elseif(isset($customizationGroup['types']))
                                <x-admin.sidebar-product-customization-group
                                    :group-key="$groupKey"
                                    :group="$customizationGroup"
                                    :is-customization-active="$isCustomizationActive"
                                    :is-size-option-active="$isSizeOptionActive"
                                    :active-customization-type="$activeCustomizationType"
                                    :active-customization-group="$activeCustomizationGroup"
                                    :active-size-customization-group="$activeSizeCustomizationGroup"
                                />
                            @else
                                <x-admin.sidebar-customization-group
                                    :number="$customizationGroup['number']"
                                    :label="$customizationGroup['label']"
                                    :has-items="false"
                                />
                            @endif
                        @endforeach
                        @endif

                        @if($canAdmin('shipping.view'))
                            <x-admin.sidebar-sub-link
                                :href="route('admin.production-methods.index')"
                                :active="request()->routeIs('admin.production-methods.*')"
                            >{{ $trailingMasterDataNumbers['production_methods'] }} Production Methods</x-admin.sidebar-sub-link>
                            <x-admin.sidebar-sub-link
                                :href="route('admin.shipping-methods.index')"
                                :active="request()->routeIs('admin.shipping-methods.*')"
                            >{{ $trailingMasterDataNumbers['shipping_methods'] }} Shipping Methods</x-admin.sidebar-sub-link>
                            <x-admin.sidebar-sub-link
                                :href="route('admin.holiday-calendars.index')"
                                :active="request()->routeIs('admin.holiday-calendars.*')"
                            >{{ $trailingMasterDataNumbers['holiday_calendars'] }} Holiday Calendars</x-admin.sidebar-sub-link>
                        @endif

                        @if($canAdmin('customization.view'))
                            <x-admin.sidebar-sub-link
                                :href="route('admin.faqs.index')"
                                :active="request()->routeIs('admin.faqs.*')"
                            >{{ $trailingMasterDataNumbers['faqs'] }} FAQs</x-admin.sidebar-sub-link>
                        @endif

                        @if($canAdmin('products.view'))
                            <x-admin.sidebar-sub-link
                                :href="route('admin.genders.index')"
                                :active="request()->routeIs('admin.genders.*')"
                            >{{ $trailingMasterDataNumbers['genders'] }} Gender</x-admin.sidebar-sub-link>
                        @endif

                        @if($canAdmin('coupons.view') || $canAdmin('coupons.manage'))
                            <x-admin.sidebar-sub-link
                                :href="route('admin.time-zones.index')"
                                :active="request()->routeIs('admin.time-zones.*')"
                            >{{ $trailingMasterDataNumbers['time_zones'] }} Time Zones</x-admin.sidebar-sub-link>
                        @endif

                        @if($canAdmin('storefront_currencies.view'))
                            <x-admin.sidebar-sub-link :href="route('admin.storefront-currencies.index')" :active="request()->routeIs('admin.storefront-currencies.*')">Currencies</x-admin.sidebar-sub-link>
                        @endif

                        @if($canAdmin('orders.view'))
                            <x-admin.sidebar-sub-link
                                :href="route('admin.country-calling-codes.index')"
                                :active="request()->routeIs('admin.country-calling-codes.*') || request()->routeIs('admin.country-regions.*') || request()->routeIs('admin.country-geography.*')"
                            >{{ $trailingMasterDataNumbers['country_calling_codes'] }} Countries &amp; Regions</x-admin.sidebar-sub-link>
                            <x-admin.sidebar-sub-link
                                :href="route('admin.bulk-quote-budget-ranges.index')"
                                :active="request()->routeIs('admin.bulk-quote-budget-ranges.*')"
                            >{{ $trailingMasterDataNumbers['bulk_quote_budget_ranges'] }} Bulk Quote Budget Ranges</x-admin.sidebar-sub-link>
                        @endif
                        @if($canAdmin('customization.view'))
                            <x-admin.sidebar-sub-link
                                :href="route('admin.artwork-preferences.index', 'pantone')"
                                :active="request()->routeIs('admin.artwork-preferences.*') && request()->route('type') === 'pantone'"
                            >{{ $trailingMasterDataNumbers['pantone_colors'] }} Pantone Colors</x-admin.sidebar-sub-link>
                            <x-admin.sidebar-sub-link
                                :href="route('admin.artwork-preferences.index', 'style')"
                                :active="request()->routeIs('admin.artwork-preferences.*') && request()->route('type') === 'style'"
                            >{{ $trailingMasterDataNumbers['design_styles'] }} Design Styles</x-admin.sidebar-sub-link>
                            <x-admin.sidebar-sub-link
                                :href="route('admin.personalization-templates.index')"
                                :active="request()->routeIs('admin.personalization-templates.*')"
                            >{{ $trailingMasterDataNumbers['personalization_templates'] }} Personalization Templates</x-admin.sidebar-sub-link>
                        @endif
                        @if($canAdmin('orders.view'))
                            <x-admin.sidebar-sub-link
                                :href="route('admin.bulk-quote-payment-terms.index')"
                                :active="request()->routeIs('admin.bulk-quote-payment-terms.*')"
                            >{{ $trailingMasterDataNumbers['bulk_quote_payment_terms'] }} Quotation Payment Terms</x-admin.sidebar-sub-link>
                        @endif
                    </x-admin.sidebar-group>
                @endif

                @if($canAdmin('orders.view') || $canAdmin('direct_invoices.view') || $canAdmin('contact_requests.view') || $canAdmin('returns.view') || $canAdmin('customers.view') || $canAdmin('coupons.view') || $canAdmin('coupons.manage'))
                    <p class="mt-6 px-3 pb-2 text-[length:var(--np-type-micro)] font-black uppercase tracking-[.2em] text-slate-500">Commerce</p>
                    @if($canAdmin('orders.view'))
                        <x-admin.sidebar-link :href="route('admin.orders.index')" :active="request()->routeIs('admin.orders.*') && !$directSalesOrderView" icon="▣">Orders</x-admin.sidebar-link>
                        <x-admin.sidebar-link :href="route('admin.bulk-quotes.index')" :active="request()->routeIs('admin.bulk-quotes.*')" icon="▤">Bulk Quote Requests</x-admin.sidebar-link>
                    @endif
                    @if($canAdmin('direct_invoices.view'))
                        <x-admin.sidebar-group label="Sales Management" icon="▤" :active="request()->routeIs('admin.direct-invoices.*', 'admin.direct-invoice-emails.*') || $directSalesOrderView">
                            <x-admin.sidebar-sub-link :href="route('admin.direct-invoices.index')" :active="request()->routeIs('admin.direct-invoices.*') && !request()->routeIs('admin.direct-invoices.transactions', 'admin.direct-invoices.create')">Proforma Invoices</x-admin.sidebar-sub-link>
                            @if($canAdmin('direct_invoices.manage'))
                                <x-admin.sidebar-sub-link :href="route('admin.direct-invoices.create')" :active="request()->routeIs('admin.direct-invoices.create')">Create Invoice</x-admin.sidebar-sub-link>
                            @endif
                            <x-admin.sidebar-sub-link :href="route('admin.direct-invoices.transactions')" :active="request()->routeIs('admin.direct-invoices.transactions')">Payment Transactions</x-admin.sidebar-sub-link>
                            <x-admin.sidebar-sub-link :href="route('admin.direct-invoice-emails.index')" :active="request()->routeIs('admin.direct-invoice-emails.*')">Email Outbox</x-admin.sidebar-sub-link>
                            @if($canAdmin('orders.view'))
                                <x-admin.sidebar-sub-link :href="route('admin.orders.index', ['source' => 'direct_invoice'])" :active="$directSalesOrderView">Direct Sales Orders</x-admin.sidebar-sub-link>
                            @endif
                        </x-admin.sidebar-group>
                    @endif
                    @if($canAdmin('contact_requests.view'))
                        <x-admin.sidebar-link :href="route('admin.contact-requests.index')" :active="request()->routeIs('admin.contact-requests.*')" icon="✉">Contact Requests</x-admin.sidebar-link>
                    @endif
                    @if($canAdmin('returns.view'))
                        <x-admin.sidebar-link :href="route('admin.returns.index')" :active="request()->routeIs('admin.returns.*')" icon="↶">Returns & Exchanges</x-admin.sidebar-link>
                    @endif
                    @if($canAdmin('customers.view'))
                        <x-admin.sidebar-link :href="route('admin.customers.index')" :active="request()->routeIs('admin.customers.*')" icon="◎">Customers</x-admin.sidebar-link>
                        <x-admin.sidebar-link :href="route('admin.reward-program.edit')" :active="request()->routeIs('admin.reward-program.*')" icon="★">Rewards Programme</x-admin.sidebar-link>
                    @endif
                    @if($canAdmin('coupons.manage'))
                        <x-admin.sidebar-group
                            label="Promotions"
                            icon="%"
                            :active="request()->routeIs('admin.promotions.*')"
                        >
                            <x-admin.sidebar-sub-link
                                :href="route('admin.promotions.sales.index')"
                                :active="request()->routeIs('admin.promotions.sales.*')"
                            >Campaigns</x-admin.sidebar-sub-link>
                            <x-admin.sidebar-sub-link
                                :href="route('admin.promotions.banners.index')"
                                :active="request()->routeIs('admin.promotions.banners.*')"
                            >Banners</x-admin.sidebar-sub-link>
                        </x-admin.sidebar-group>
                    @endif
                    @if($canAdmin('coupons.view'))
                        <x-admin.sidebar-link :href="route('admin.coupons.index')" :active="request()->routeIs('admin.coupons.*')" icon="%">Discounts & Coupons</x-admin.sidebar-link>
                    @endif
                @endif

                @if($canAdmin('header_topbar.view') || $canAdmin('storefront_branding.view') || $canAdmin('about_page.view') || $canAdmin('shipping_delivery_page.view') || $canAdmin('size_guide_page.view') || $canAdmin('artwork_guidelines_page.view') || $canAdmin('how_to_order_page.view') || $canAdmin('returns_policy_page.view') || $canAdmin('contact_page.view') || $canAdmin('terms_page.view') || $canAdmin('privacy_page.view') || $canAdmin('payment_page.view') || $canAdmin('sustainability_page.view') || $canAdmin('homepage_sections.view') || $canAdmin('homepage_slides.view') || $canAdmin('newsletters.view') || $canAdmin('rural_surcharges.view') || $canAdmin('payment_methods.view'))
                    <p class="mt-6 px-3 pb-2 text-[length:var(--np-type-micro)] font-black uppercase tracking-[.2em] text-slate-500">Store</p>
                    @if($canAdmin('storefront_branding.view'))
                        <x-admin.sidebar-link :href="route('admin.storefront-branding.edit')" :active="request()->routeIs('admin.storefront-branding.*')" icon="◆">Storefront Branding</x-admin.sidebar-link>
                    @endif
                    @if($canAdmin('storefront_branding.view'))
                        <x-admin.sidebar-link :href="route('admin.bulk-quote-icons.edit')" :active="request()->routeIs('admin.bulk-quote-icons.*')" icon="▧">Bulk Quote Icons</x-admin.sidebar-link>
                    @endif
                    {{-- Customer-facing pages and content settings share one permission-aware navigation group. --}}
                    @if($canAdmin('header_topbar.view') || $canAdmin('about_page.view') || $canAdmin('shipping_delivery_page.view') || $canAdmin('size_guide_page.view') || $canAdmin('artwork_guidelines_page.view') || $canAdmin('how_to_order_page.view') || $canAdmin('returns_policy_page.view') || $canAdmin('contact_page.view') || $canAdmin('terms_page.view') || $canAdmin('privacy_page.view') || $canAdmin('payment_page.view') || $canAdmin('sustainability_page.view') || $canAdmin('homepage_sections.view') || $canAdmin('homepage_slides.view') || $canAdmin('newsletters.view'))
                        <x-admin.sidebar-group
                            label="Storefront Settings"
                            icon="▤"
                            :active="request()->routeIs('admin.header-topbar-settings.*', 'admin.footer-settings.*', 'admin.about-page.*', 'admin.shipping-delivery-page.*', 'admin.size-guide-page.*', 'admin.artwork-guidelines-page.*', 'admin.how-to-order-page.*', 'admin.returns-policy-page.*', 'admin.contact-page.*', 'admin.terms-page.*', 'admin.payment-page.*', 'admin.privacy-page.*', 'admin.sustainability-page.*', 'admin.homepage.*', 'admin.homepage-slides.*', 'admin.newsletter-subscribers.*')"
                        >
                    @if($canAdmin('header_topbar.view'))
                        <x-admin.sidebar-sub-link :href="route('admin.header-topbar-settings.edit')" :active="request()->routeIs('admin.header-topbar-settings.*')">Header &amp; Top Bar Settings</x-admin.sidebar-sub-link>
                        <x-admin.sidebar-sub-link :href="route('admin.footer-settings.edit')" :active="request()->routeIs('admin.footer-settings.*')">Footer Settings</x-admin.sidebar-sub-link>
                    @endif
                    @if($canAdmin('about_page.view'))
                        <x-admin.sidebar-sub-link :href="route('admin.about-page.edit')" :active="request()->routeIs('admin.about-page.*')">About Page</x-admin.sidebar-sub-link>
                    @endif
                    @if($canAdmin('shipping_delivery_page.view'))
                        <x-admin.sidebar-sub-link :href="route('admin.shipping-delivery-page.edit')" :active="request()->routeIs('admin.shipping-delivery-page.*')">Shipping & Delivery Page</x-admin.sidebar-sub-link>
                    @endif
                    @if($canAdmin('size_guide_page.view'))
                        <x-admin.sidebar-sub-link :href="route('admin.size-guide-page.edit')" :active="request()->routeIs('admin.size-guide-page.*')">Size Guide Page</x-admin.sidebar-sub-link>
                    @endif
                    @if($canAdmin('artwork_guidelines_page.view'))
                        <x-admin.sidebar-sub-link :href="route('admin.artwork-guidelines-page.edit')" :active="request()->routeIs('admin.artwork-guidelines-page.*')">Artwork Guidelines</x-admin.sidebar-sub-link>
                    @endif
                    @if($canAdmin('how_to_order_page.view'))
                        <x-admin.sidebar-sub-link :href="route('admin.how-to-order-page.edit')" :active="request()->routeIs('admin.how-to-order-page.*')">How to Order Page</x-admin.sidebar-sub-link>
                    @endif
                    @if($canAdmin('returns_policy_page.view'))
                        <x-admin.sidebar-sub-link :href="route('admin.returns-policy-page.edit')" :active="request()->routeIs('admin.returns-policy-page.*')">Returns & Refunds Page</x-admin.sidebar-sub-link>
                    @endif
                    @if($canAdmin('contact_page.view'))
                        <x-admin.sidebar-sub-link :href="route('admin.contact-page.edit')" :active="request()->routeIs('admin.contact-page.*')">Contact Us Page</x-admin.sidebar-sub-link>
                    @endif
                    @if($canAdmin('terms_page.view'))
                        <x-admin.sidebar-sub-link :href="route('admin.terms-page.edit')" :active="request()->routeIs('admin.terms-page.*')">Terms & Conditions</x-admin.sidebar-sub-link>
                    @endif
                    @if($canAdmin('payment_page.view'))
                        <x-admin.sidebar-sub-link :href="route('admin.payment-page.edit')" :active="request()->routeIs('admin.payment-page.*')">Payment Information Page</x-admin.sidebar-sub-link>
                    @endif
                    @if($canAdmin('privacy_page.view'))
                        <x-admin.sidebar-sub-link :href="route('admin.privacy-page.edit')" :active="request()->routeIs('admin.privacy-page.*')">Privacy Policy Page</x-admin.sidebar-sub-link>
                    @endif
                    @if($canAdmin('sustainability_page.view'))
                        <x-admin.sidebar-sub-link :href="route('admin.sustainability-page.edit')" :active="request()->routeIs('admin.sustainability-page.*')">Sustainability Page</x-admin.sidebar-sub-link>
                    @endif
                    @if($canAdmin('homepage_sections.view'))
                        @php($homepageDefinitions = \App\Support\HomepageSectionRegistry::homepageEditors())
                        <x-admin.sidebar-group
                            label="Home Page Control"
                            icon="▧"
                            :active="(request()->routeIs('admin.homepage.*') || request()->routeIs('admin.homepage-slides.*')) && request()->route('key') !== \App\Support\HomepageSectionRegistry::CATEGORY_EXPLORER_SPORTS"
                        >
                            <x-admin.sidebar-sub-link
                                :href="route('admin.homepage.sections.index')"
                                :active="request()->routeIs('admin.homepage.sections.index')"
                            >Overview</x-admin.sidebar-sub-link>
                            <x-admin.sidebar-sub-link
                                :href="route('admin.homepage.sections.edit', 'testimonials').'#storefront-display-controls'"
                                :active="false"
                            >Testimonials &amp; Display Controls</x-admin.sidebar-sub-link>
                            @foreach($homepageDefinitions as $homepageDefinition)
                                <x-admin.sidebar-sub-link
                                    :href="route('admin.homepage.sections.edit', $homepageDefinition['key'])"
                                    :active="request()->routeIs('admin.homepage.sections.edit', 'admin.homepage.sections.update') && request()->route('key') === $homepageDefinition['key']"
                                >{{ $homepageDefinition['name'] }}</x-admin.sidebar-sub-link>
                            @endforeach
                        </x-admin.sidebar-group>
                        <x-admin.sidebar-sub-link
                            :href="route('admin.homepage.sections.edit', \App\Support\HomepageSectionRegistry::CATEGORY_EXPLORER_SPORTS)"
                            :active="request()->routeIs('admin.homepage.sections.edit', 'admin.homepage.sections.update') && request()->route('key') === \App\Support\HomepageSectionRegistry::CATEGORY_EXPLORER_SPORTS"
                        >Browse Categories — Shop by Sport</x-admin.sidebar-sub-link>
                    @elseif($canAdmin('homepage_slides.view'))
                        <x-admin.sidebar-sub-link :href="route('admin.homepage-slides.index')" :active="request()->routeIs('admin.homepage-slides.*')">Homepage Slider</x-admin.sidebar-sub-link>
                    @endif
                    @if($canAdmin('newsletters.view'))
                        <x-admin.sidebar-sub-link :href="route('admin.newsletter-subscribers.index')" :active="request()->routeIs('admin.newsletter-subscribers.*')">Newsletter Emails</x-admin.sidebar-sub-link>
                    @endif
                        </x-admin.sidebar-group>
                    @endif
                    @if($canAdmin('email_customization.view') || $canAdmin('email_customization.manage') || $canAdmin('storefront_branding.view'))
                        <x-admin.sidebar-group
                            label="Email Customization"
                            icon="✉"
                            :active="request()->routeIs('admin.email-customization.*')"
                        >
                            <x-admin.sidebar-sub-link
                                :href="route('admin.email-customization.templates.index')"
                                :active="request()->routeIs('admin.email-customization.templates.*') || request()->routeIs('admin.email-customization.index')"
                            >Email Templates</x-admin.sidebar-sub-link>
                            <x-admin.sidebar-sub-link
                                :href="route('admin.email-customization.branding.edit')"
                                :active="request()->routeIs('admin.email-customization.branding.*')"
                            >Global Branding</x-admin.sidebar-sub-link>
                            @if($canAdmin('email_customization.manage'))
                                <x-admin.sidebar-sub-link
                                    :href="route('admin.email-customization.forwarding.edit')"
                                    :active="request()->routeIs('admin.email-customization.forwarding.*')"
                                >Forwarding Settings</x-admin.sidebar-sub-link>
                            @endif
                        </x-admin.sidebar-group>
                    @endif
                    @if($canAdmin('rural_surcharges.view'))
                        <x-admin.sidebar-link :href="route('admin.rural-area-surcharges.index')" :active="request()->routeIs('admin.rural-area-surcharges.*')" icon="⌁">Remote Surcharges</x-admin.sidebar-link>
                    @endif
                    @if($canAdmin('payment_methods.view'))
                        <x-admin.sidebar-link :href="route('admin.payment-methods.index')" :active="request()->routeIs('admin.payment-methods.*')" icon="$">Payment Methods</x-admin.sidebar-link>
                    @endif
                @endif

                @if($canAdmin('users.view') || $canAdmin('role_matrix.view'))
                    <p class="mt-6 px-3 pb-2 text-[length:var(--np-type-micro)] font-black uppercase tracking-[.2em] text-slate-500">Access Control</p>
                    @if($canAdmin('users.view'))
                        <x-admin.sidebar-link :href="route('admin.users.index')" :active="request()->routeIs('admin.users.*')" icon="♚">Admin Users</x-admin.sidebar-link>
                    @endif
                    @if($canAdmin('role_matrix.view'))
                        <x-admin.sidebar-link :href="route('admin.role-matrix.index')" :active="request()->routeIs('admin.role-matrix.*')" icon="▦">Role Matrix</x-admin.sidebar-link>
                    @endif
                @endif
            </nav>
            <x-admin.sidebar-scroll-restore />

            <div class="shrink-0 border-t border-white/10 p-3">
                <p class="mb-3 px-1 text-[length:var(--np-type-micro)] font-black uppercase tracking-[.2em] text-slate-500">Manage Store</p>
                <a href="{{ route('home') }}" target="_blank" rel="noopener" class="mb-3 block rounded-xl border border-white/15 bg-white/5 p-3 transition hover:bg-white/10">
                    <p class="truncate text-sm font-black text-white">NextPlay Athletic Store</p>
                    <p class="mt-1 truncate text-xs font-semibold text-slate-300">nextplay.com ↗</p>
                </a>
                <form method="POST" action="{{ route('admin.logout') }}">
                    @csrf
                    <button class="min-h-11 w-full rounded-xl border border-white/15 px-4 py-2.5 text-left text-sm font-bold hover:bg-white/10">Sign out</button>
                </form>
            </div>
            <div
                class="admin-sidebar-resizer hidden lg:block"
                data-admin-sidebar-resizer
                role="separator"
                aria-orientation="vertical"
                aria-label="Resize admin menu"
                aria-valuemin="200"
                aria-valuemax="380"
                aria-valuenow="228"
                tabindex="0"
            ></div>
        </aside>

        <div class="min-w-0">
            @if($bulkQuoteDetail)
                {{-- This screen supplies its own compact prototype header. --}}
            @elseif($mediaGalleryHeader)
                <header data-admin-page-header class="np-mg-topbar">
                    <button type="button" class="np-mg-mobile-menu lg:hidden" @click="sidebarOpen = true" aria-label="Open sidebar">☰</button>
                    <label class="np-mg-global-search">
                        <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m16 16 4 4"/></svg>
                        <input type="search" placeholder="Search anything..." aria-label="Search media" @input.debounce.450ms="window.dispatchEvent(new CustomEvent('np-gallery-search', { detail: $event.target.value }))">
                    </label>
                    @auth('admin')
                        <x-admin.notification-bell />
                        <span class="np-mg-user-avatar" aria-hidden="true">{{ strtoupper(substr((string) (auth('admin')->user()?->name ?? 'A'), 0, 1)) }}</span>
                        <span class="np-mg-user-name">{{ auth('admin')->user()?->name ?? 'Admin User' }}</span>
                        <span class="np-mg-user-arrow" aria-hidden="true">⌄</span>
                    @endauth
                </header>
            @elseif(request()->routeIs('admin.personalization-templates.*'))
                <header data-admin-page-header class="flex min-h-[68px] items-center justify-between gap-4 border-b border-slate-200 bg-white px-4 sm:px-6 lg:px-8">
                    <div class="flex min-w-0 items-center gap-4">
                        <button type="button" class="lg:hidden" @click="sidebarOpen = true" aria-label="Open sidebar">☰</button>
                        <div class="truncate text-xs text-slate-500">NextPlay Admin &nbsp; / &nbsp; <strong class="text-brand-ink">Master Data / Personalization Templates</strong></div>
                    </div>
                    <div class="flex items-center gap-4 text-xs text-slate-500">
                        <a class="whitespace-nowrap" href="{{ route('home') }}" target="_blank" rel="noopener">View Storefront ↗</a>
                        <x-admin.notification-bell />
                        <span class="hidden sm:inline">{{ auth('admin')->user()?->name ?? 'Admin' }}</span>
                        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-brand-dark text-white">{{ strtoupper(substr((string) (auth('admin')->user()?->name ?? 'A'), 0, 1)) }}</span>
                    </div>
                </header>
            @else
            <header data-admin-page-header @class([
                'sticky top-0 z-30 flex items-center justify-between gap-4 border-b border-slate-200 bg-white/95 px-4 py-4 backdrop-blur sm:px-6 lg:px-8',
                'min-h-[82px] lg:min-h-[92px]' => $compactHeader,
                'min-h-[90px] lg:min-h-[104px]' => ! $compactHeader,
            ])>
                <div class="flex min-w-0 items-center gap-4">
                    <button type="button" class="grid h-12 w-12 shrink-0 place-items-center rounded-xl border border-slate-200 text-xl lg:hidden" @click="sidebarOpen = true" aria-label="Open sidebar" aria-controls="admin-sidebar">☰</button>
                    <div class="min-w-0" data-admin-header-copy>
                        <p class="text-[length:var(--np-type-fine)] font-black uppercase tracking-[.28em] text-brand-red">{{ $eyebrow ?? 'Administration' }}</p>
                        <h1 @class([
                            'truncate font-black leading-tight text-brand-ink',
                            'text-xl sm:text-2xl lg:text-[length:var(--np-type-feature)]' => $compactHeader,
                            'text-2xl sm:text-3xl lg:text-[length:calc(var(--np-type-unit)*2.125)]' => ! $compactHeader,
                        ])>{{ $title }}</h1>
                        @if($subtitle)
                            <p class="mt-1 max-w-2xl truncate text-sm font-medium text-slate-500">{{ $subtitle }}</p>
                        @endif
                    </div>
                </div>
                <div class="flex shrink-0 items-center gap-2 sm:gap-3">
                    @auth('admin')
                        <x-admin.notification-bell />
                    @endauth
                    <a data-admin-storefront-link href="{{ $storefrontUrl ?: route('home') }}" target="_blank" rel="noopener" class="inline-flex min-h-10 shrink-0 items-center rounded-xl border border-slate-300 bg-white px-4 text-sm font-bold text-brand-blue shadow-sm transition hover:bg-slate-50 sm:min-h-11"><span class="hidden sm:inline">View storefront&nbsp;</span>↗</a>
                </div>
            </header>
            @endif

            <main id="admin-main-content" tabindex="-1" @class(['min-w-0', 'np-dash-main' => request()->routeIs('admin.dashboard'), 'p-4 sm:p-6 lg:p-8' => !request()->routeIs('admin.dashboard')])>
                @if (session('status') && ! request()->routeIs('admin.email-customization.*', 'admin.holiday-calendars.*', 'admin.coupons.index', 'admin.promotions.sales.index', 'admin.storefront-branding.edit', 'admin.header-topbar-settings.edit', 'admin.about-page.edit', 'admin.shipping-delivery-page.edit', 'admin.size-guide-page.edit', 'admin.artwork-guidelines-page.edit', 'admin.how-to-order-page.edit', 'admin.returns-policy-page.edit', 'admin.contact-page.edit', 'admin.terms-page.edit', 'admin.privacy-page.edit', 'admin.payment-page.edit', 'admin.sustainability-page.edit'))
                    <div data-admin-flash role="status" class="mb-6 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-bold text-emerald-800">{{ session('status') }}</div>
                @endif
                @if ($errors->any() && ! request()->routeIs('admin.products.create', 'admin.products.edit', 'admin.homepage.sections.edit', 'admin.menus.create', 'admin.menus.edit', 'admin.email-customization.*', 'admin.holiday-calendars.*', 'admin.categories.create', 'admin.coupons.create', 'admin.coupons.edit', 'admin.storefront-branding.edit', 'admin.header-topbar-settings.edit', 'admin.about-page.edit', 'admin.shipping-delivery-page.edit', 'admin.size-guide-page.edit', 'admin.artwork-guidelines-page.edit', 'admin.how-to-order-page.edit', 'admin.returns-policy-page.edit', 'admin.contact-page.edit', 'admin.terms-page.edit', 'admin.privacy-page.edit', 'admin.payment-page.edit', 'admin.sustainability-page.edit', 'admin.users.index', 'admin.role-matrix.index', 'admin.bulk-quotes.show', 'admin.personalization-templates.*', 'admin.direct-invoices.create', 'admin.direct-invoices.edit', 'admin.direct-invoices.show', 'admin.direct-invoices.index', 'admin.storefront-currencies.*'))
                    <div class="mb-6 rounded-2xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                        <p class="font-black">Please correct the highlighted information.</p>
                        <ul class="mt-2 list-disc space-y-1 pl-5">
                            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                        </ul>
                    </div>
                @endif
                {{ $slot }}
            </main>
        </div>
    </div>
    @if(session()->has('storefront_catalog_changed_at'))
        <script>
            (() => {
                const changedAt = @json((string) session('storefront_catalog_changed_at'));

                try {
                    window.localStorage.setItem('nextplay:catalog-updated-at', changedAt);
                } catch (error) {
                    // Local storage can be unavailable in restricted browsers.
                }

                if ('BroadcastChannel' in window) {
                    const channel = new BroadcastChannel('nextplay:storefront-updates');
                    channel.postMessage({ type: 'catalog-updated', changedAt });
                    channel.close();
                }
            })();
        </script>
    @endif

    @auth('admin')
        <div class="admin-toast" id="adminToast" aria-live="polite"></div>
        <script>
            window.NEXTPLAY_ADMIN_NOTIFICATIONS = {
                userId: {{ (int) auth('admin')->id() }},
                feedUrl: @json(route('admin.notifications.feed')),
                readAllUrl: @json(route('admin.notifications.read-all')),
                readUrlTemplate: @json(route('admin.notifications.read', ['notification' => '__ID__'])),
                pusherAuthUrl: @json(route('admin.notifications.pusher-auth')),
                pusherEnabled: @json($adminPusherEnabled),
                pusherKey: @json(config('services.pusher.key')),
                pusherCluster: @json(config('services.pusher.cluster')),
                pollIntervalMs: 60000
            };
        </script>
        @if($adminPusherEnabled)
            <script src="https://js.pusher.com/8.4.0/pusher.min.js"></script>
        @endif
        <script src="{{ asset('js/admin-notifications.js') }}?v={{ $adminNotificationsJsVersion }}"></script>
    @endauth
    @stack('admin-page-scripts')
</body>
</html>
