@php
    // Copy, headings and built-in links are managed in Admin → Storefront → Header & Top Bar.
    $footerSettings = app(\App\Services\Storefront\HeaderTopbarService::class)->settings();
    $columns = [
        ['title' => $footerSettings['footer_title_shop'], 'key' => 'footer_shop'],
        ['title' => $footerSettings['footer_title_sports'], 'key' => 'footer_sports'],
        ['title' => $footerSettings['footer_title_support'], 'key' => 'footer_support'],
        ['title' => $footerSettings['footer_title_company'], 'key' => 'footer_company'],
    ];
    $footerLegalLinks = collect($footerSettings['footer_legal_links'])->filter(fn ($link) => ! empty($link['enabled']));
    $footerPaymentMethods = $footerPaymentMethods ?? [];
    $stripeMethods = collect($footerPaymentMethods)->filter(fn ($method) => strtolower(trim($method['provider'])) === 'stripe');
    $isStripeMark = fn ($method) => \App\Support\PaymentMarkBrand::resolve($method['name'], $method['provider'], $method['code']) === 'stripe';
    $stripeMarks = $stripeMethods->filter($isStripeMark);
    $stripeFooterMethod = $stripeMarks->first(fn ($method) => strtolower(trim($method['code'])) === 'stripe' || strtolower(trim($method['name'])) === 'stripe')
        ?? $stripeMarks->first()
        ?? $stripeMethods->first();
@endphp

<footer class="bg-brand-dark py-12 text-slate-300">
    <div class="site-container">
        <div class="grid gap-8 md:grid-cols-2 lg:grid-cols-[1.6fr_repeat(4,1fr)]">
            <div>
                <a href="{{ route('home') }}" class="mb-4 flex min-w-0 items-center gap-3 font-display text-xl font-bold uppercase text-white sm:text-2xl" aria-label="{{ config('storefront.name') }} home">
                    <x-storefront.brand-logo variant="footer" />
                </a>
                <p class="text-sm leading-6">{{ $footerSettings['footer_description'] }}</p>
                @if(!empty($footerSocialLinks))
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

            @foreach($columns as $column)
                <div>
                    <h4 class="mb-3 font-extrabold text-white">{{ $column['title'] }}</h4>
                    <ul class="grid gap-2 text-sm">
                        @forelse(($storefrontMenus[$column['key']] ?? collect()) as $item)
                            <li>
                                <a
                                    href="{{ $item->resolvedUrl() }}"
                                    target="{{ $item->target }}"
                                    @if($item->target === '_blank') rel="noopener noreferrer" @endif
                                    class="hover:text-white"
                                >{{ $item->label }}</a>
                            </li>
                        @empty
                            @if($column['key'] === 'footer_support')
                                <li><a href="{{ route('faq') }}">Help Center</a></li>
                                <li><a href="{{ route('contact') }}">Contact Us</a></li>
                            @elseif($column['key'] === 'footer_company')
                                <li><a href="{{ route('about') }}">About Us</a></li>
                                <li><a href="{{ route('sustainability') }}">Sustainability</a></li>
                                <li><a href="{{ route('privacy') }}">Privacy Policy</a></li>
                            @else
                                <li><a href="{{ route('categories.index') }}">Browse Categories</a></li>
                            @endif
                        @endforelse
                        @if($column['key'] === 'footer_support' && $footerSettings['footer_track_quote_enabled'] && !collect($storefrontMenus[$column['key']] ?? [])->contains(fn ($item) => $item->resolvedUrl() === route('quote.guest.track')))
                            <li><a href="{{ route('quote.guest.track') }}" class="hover:text-white">{{ $footerSettings['footer_track_quote_label'] }}</a></li>
                        @endif
                        @if($column['key'] === 'footer_support' && $footerSettings['footer_payment_link_enabled'] && config('direct-invoices.enabled') && !collect($storefrontMenus[$column['key']] ?? [])->contains(fn ($item) => $item->resolvedUrl() === route('direct-invoices.lookup')))
                            <li><a href="{{ route('direct-invoices.lookup') }}" class="hover:text-white">{{ $footerSettings['footer_payment_link_label'] }}</a></li>
                        @endif
                        {{-- Keep this helpful guide visible even when footer links are admin managed. --}}
                        @if($column['key'] === 'footer_support' && $footerSettings['footer_artwork_guidelines_enabled'] && !collect($storefrontMenus[$column['key']] ?? [])->contains(fn ($item) => parse_url($item->resolvedUrl(), PHP_URL_PATH) === parse_url(route('artwork-guidelines'), PHP_URL_PATH)))
                            <li><a href="{{ route('artwork-guidelines') }}" class="hover:text-white">{{ $footerSettings['footer_artwork_guidelines_label'] }}</a></li>
                        @endif
                    </ul>
                </div>
            @endforeach
        </div>

        <div class="mt-8 flex flex-col gap-4 border-t border-white/10 pt-5 text-xs text-slate-400 lg:flex-row lg:items-center">
            <span class="text-center lg:text-left">© {{ date('Y') }} {{ config('storefront.name') }}. {{ $footerSettings['footer_copyright'] }}</span>

            <div class="flex flex-col items-center gap-4 lg:ml-auto lg:flex-row lg:justify-end lg:gap-6">
                @if(count($footerPaymentMethods) > 0)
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
                                    <x-storefront.stripe-availability />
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
    </div>
</footer>
