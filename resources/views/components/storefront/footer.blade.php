@php
    $footerService = app(\App\Services\Storefront\StorefrontFooterService::class);
    ['brand' => $brand, 'columns' => $navigation, 'bottom' => $bottom] = $footerService->settings();
    $columns = collect($navigation['items'])->where('enabled', true)->values();
    $configuredMenus = app(\App\Services\Catalog\NavigationService::class)->configuredFooterLocations();
    $footerLegalLinks = collect($bottom['legal'])->where('enabled', true);
    $brandVisible = $brand['visible'] && ($brand['logo'] || filled($brand['description'] ?? '') || ($brand['social'] && !empty($footerSocialLinks)));
    $footerGrid = implode(' ', array_filter([$brandVisible ? '1.6fr' : '', $columns->isNotEmpty() ? 'repeat('.min(4, $columns->count()).',minmax(0,1fr))' : ''])) ?: '1fr';
    $footerPaymentMethods = $footerPaymentMethods ?? [];
    $bottomVisible = $bottom['copyright_visible'] || ($bottom['payments'] && count($footerPaymentMethods)) || $footerLegalLinks->isNotEmpty();
    $stripeMethods = collect($footerPaymentMethods)->filter(fn ($method) => strtolower(trim($method['provider'])) === 'stripe');
    $isStripeMark = fn ($method) => \App\Support\PaymentMarkBrand::resolve($method['name'], $method['provider'], $method['code']) === 'stripe';
    $stripeMarks = $stripeMethods->filter($isStripeMark);
    $stripeFooterMethod = $stripeMarks->first(fn ($method) => strtolower(trim($method['code'])) === 'stripe' || strtolower(trim($method['name'])) === 'stripe')
        ?? $stripeMarks->first()
        ?? $stripeMethods->first();
@endphp

@if($brandVisible || $columns->isNotEmpty() || $bottomVisible)
<footer class="bg-brand-dark py-12 text-slate-300">
    <div class="site-container">
        <div class="grid gap-8 md:grid-cols-2 lg:grid-cols-[var(--np-footer-columns)]" style="--np-footer-columns: {{ $footerGrid }}">
            @if($brandVisible)
            <div>
                @if($brand['logo'])
                <a href="{{ route('home') }}" class="mb-4 flex min-w-0 items-center gap-3 font-display text-xl font-bold uppercase text-white sm:text-2xl" aria-label="{{ $brand['wordmark'] ?? config('storefront.name') }} home">
                    <x-storefront.brand-logo variant="footer" :alt="$brand['wordmark'] ?? null" :fallback-name="$brand['wordmark'] ?? null" />
                </a>
                @endif
                @if(filled($brand['description'] ?? ''))<p class="text-sm leading-6">{{ $brand['description'] }}</p>@endif
                @if($brand['social'] && !empty($footerSocialLinks))
                    <nav class="mt-4 flex flex-wrap items-center" aria-label="Follow us on social media">
                        @foreach($footerSocialLinks as $network => $url)
                            @php($label = \App\Services\Storefront\FooterSocialLinksService::NETWORKS[$network])
                            <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="inline-flex h-11 w-11 shrink-0 items-center justify-center focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white" title="{{ $label }}" aria-label="{{ $label }} (opens in a new tab)">
                                <x-storefront.social-icon :network="$network" />
                            </a>
                        @endforeach
                    </nav>
                @endif
            </div>

            @endif

            @foreach($columns as $column)
                @php($menuItems = collect($storefrontMenus[$column['source']] ?? []))
                <div>
                    @if(filled($column['title'] ?? ''))<h4 class="mb-3 font-extrabold text-white">{{ $column['title'] }}</h4>@endif
                    <ul class="grid gap-2 text-sm">
                        @foreach($menuItems as $item)
                            <li><a href="{{ $item->resolvedUrl() }}" target="{{ $item->target }}" @if($item->target === '_blank') rel="noopener noreferrer" @endif class="hover:text-white">{{ $item->label }}</a></li>
                        @endforeach
                        @php($starterLinks = in_array($column['source'], $configuredMenus, true) ? [] : $column['links'])
                        @foreach($starterLinks as $link)
                            <li><a href="{{ $link['url'] }}" class="hover:text-white">{{ $link['label'] }}</a></li>
                        @endforeach
                        @if($column['source'] === 'footer_support')
                            @foreach(\App\Services\Storefront\StorefrontFooterService::SUPPORT_ACTIONS as $key => $route)
                                @php($action = $navigation['support'][$key])
                                @continue(!$action['enabled'] || ($key === 'payment_link' && !config('direct-invoices.enabled')))
                                @php($actionUrl = route($route))
                                @continue($menuItems->contains(fn ($item) => url($item->resolvedUrl()) === $actionUrl) || collect($starterLinks)->contains(fn ($link) => url($link['url']) === $actionUrl))
                                <li><a href="{{ $actionUrl }}" class="hover:text-white">{{ $action['label'] }}</a></li>
                            @endforeach
                        @endif
                    </ul>
                </div>
            @endforeach
        </div>

        @if($bottomVisible)
        <div class="mt-8 flex flex-col gap-4 border-t border-white/10 pt-5 text-xs text-slate-400 lg:flex-row lg:items-center">
            @if($bottom['copyright_visible'])
                <span class="text-center lg:text-left">© {{ date('Y') }} @if(filled($bottom['owner'] ?? '')){{ $bottom['owner'] }}.@endif {{ $bottom['copyright'] ?? '' }}</span>
            @endif

            <div class="flex flex-col items-center gap-4 lg:ml-auto lg:flex-row lg:justify-end lg:gap-6">
                @if($bottom['payments'] && count($footerPaymentMethods) > 0)
                    <div class="flex flex-wrap items-center justify-center gap-3 lg:justify-end" role="group" aria-label="Payment information">
                        @foreach($footerPaymentMethods as $paymentMethod)
                            @php($withAvailability = $paymentMethod === $stripeFooterMethod)
                            {{-- Suppress only redundant default Stripe wordmarks, never uploaded or alternate-brand marks. --}}
                            @continue(!$withAvailability && $stripeMarks->contains($paymentMethod) && blank($paymentMethod['icon_url']))
                            @if($withAvailability)
                                <div class="flex max-w-full flex-wrap items-center justify-center gap-x-3 gap-y-2" data-stripe-footer-payment>
                            @endif
                            <x-storefront.payment-mark
                                :name="$paymentMethod['name']"
                                :provider="$paymentMethod['provider']"
                                :code="$paymentMethod['code']"
                                :icon-url="$paymentMethod['icon_url']"
                                :icon-alt="$paymentMethod['icon_alt']"
                                :bare="true"
                            />
                            @if($withAvailability)
                                    <x-storefront.stripe-availability :countries="$footerService->flagNames($bottom['stripe_countries'])" :label="$bottom['stripe_more_label'] ?? ''" :url="$bottom['stripe_more_url'] ?? ''" />
                                </div>
                            @endif
                        @endforeach
                    </div>
                @endif

                @if($footerLegalLinks->isNotEmpty())
                    <span class="flex flex-wrap justify-center gap-3 lg:justify-end">
                        @foreach($footerLegalLinks as $legalLink)
                            <a href="{{ $legalLink['url'] }}">{{ $legalLink['label'] }}</a>
                        @endforeach
                    </span>
                @endif
            </div>
        </div>
        @endif
    </div>
</footer>
@endif
