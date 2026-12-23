@php
    $firstName = \Illuminate\Support\Str::before(trim((string) $account['summary']['name']), ' ');
    $filterValues = collect(request()->only(['q','payment_status','sort','period','status']))->filter(fn ($v) => is_string($v) && $v !== '')->all();
    $tabUrl = fn (string $key) => route('account.orders.index', $key === 'drafts' ? ['tab' => 'drafts'] : array_merge($filterValues, $key === 'all' ? [] : ['tab' => $key]));
    $account['order_action_count'] = $metrics['actions'];
@endphp
<x-storefront.account.page :seo="$seo" title="My Orders" :subtitle="$firstName !== '' ? 'Hi '.$firstName.', manage your custom orders.' : 'Manage your custom orders.'" :account="$account" :navigation="$navigation">
    <x-slot:actions><a href="{{ route('products.index') }}" class="acct-button acct-button--primary">New Order</a></x-slot:actions>
    <div class="acct-orders">
        <div class="acct-orders-metrics np-account-metric-grid np-account-metric-grid--4" aria-label="Order summary">
            @foreach(['all' => ['order-history','Orders placed'], 'open' => ['clock','Open orders'], 'actions' => ['artwork','Action required'], 'delivered' => ['check-circle','Delivered']] as $key => [$icon, $label])
                <x-storefront.account.metric-card :icon="$icon" :value="$metrics[$key]" :label="$label" :href="route('account.orders.index', $key === 'all' ? [] : ['tab' => $key])"
                    :class="'acct-orders-metric'.($tab === $key ? ' is-selected' : '').($key === 'actions' && $metrics[$key] ? ' has-action' : '')" />
            @endforeach
        </div>
        @if($metrics['actions'])
            <aside class="acct-orders-attention" aria-label="Orders needing attention">
                <span class="acct-orders-attention-icon"><x-storefront.account.icon name="artwork" :size="20" /></span>
                <div><strong>{{ $metrics['actions'] }} {{ $metrics['actions'] === 1 ? 'order needs' : 'orders need' }} your attention</strong><p>Review artwork or complete payment to keep your order moving.</p></div>
                <a class="acct-button" href="{{ route('account.orders.index', ['tab' => 'actions']) }}">View Actions</a>
            </aside>
        @endif
        <section class="acct-panel acct-orders-panel" aria-label="Your orders">
            <nav class="acct-tabs acct-orders-tabs" aria-label="Order views">
                @foreach(['all' => 'All Orders', 'open' => 'Open', 'actions' => 'Action Required', 'delivered' => 'Delivered', 'drafts' => 'Drafts ('.$draftCount.')'] as $key => $label)
                    <a href="{{ $tabUrl($key) }}" @if($tab === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
                <a href="{{ route('account.returns.index') }}">Returns</a>
            </nav>
            @if($tab === 'drafts')
                <div class="acct-order-empty">
                    @if($draftCount)<strong>Current draft order</strong><p>Your saved cart is ready to continue.</p><a class="acct-button acct-button--primary" href="{{ route('cart.index') }}">Continue in Cart</a>
                    @else<strong>No draft orders</strong><p>Items you add to your cart appear here until you check out.</p><a class="acct-button" href="{{ route('products.index') }}">Browse Products</a>@endif
                </div>
            @else
                <form class="acct-orders-filter" id="orders-filter-form" action="{{ route('account.orders.index') }}" method="get" x-data>
                    @if($tab !== 'all')<input type="hidden" name="tab" value="{{ $tab }}">@endif
                    <label class="acct-order-search">
                        <span class="sr-only">Search order number or product</span><x-storefront.account.icon name="search" :size="17" />
                        <input name="q" type="search" value="{{ $filterValues['q'] ?? '' }}" placeholder="Search order number or product">
                    </label>
                    <label><span class="sr-only">Payment status</span>
                        <select name="payment_status" x-on:change="$el.form.requestSubmit()">
                            <option value="">All payments</option>
                            @foreach($paymentStatuses as $key => $label)<option value="{{ $key }}" @selected(($filterValues['payment_status'] ?? '') === $key)>{{ $label }}</option>@endforeach
                        </select>
                    </label>
                    <label><span class="sr-only">Sort orders</span>
                        <select name="sort" x-on:change="$el.form.requestSubmit()">
                            @foreach($sortOptions as $key => $label)<option value="{{ $key }}" @selected(($filterValues['sort'] ?? 'recent') === $key)>{{ $key === 'recent' ? 'Most recent' : $label }}</option>@endforeach
                        </select>
                    </label>
                    <button class="sr-only focus:not-sr-only" type="submit">Apply filters</button>
                    <noscript><button class="acct-button" type="submit">Apply filters</button></noscript>
                </form>
                <div class="acct-orders-list">
                    @forelse($orders as $order)<x-storefront.account.orders.history-card :order="$order" />
                    @empty
                        <div class="acct-order-empty"><strong>{{ $metrics['all'] ? 'No matching orders' : 'No orders yet' }}</strong>
                            <p>{{ $metrics['all'] ? 'Try another view or clear your filters.' : 'Your orders will appear here after checkout.' }}</p>
                            <a class="acct-button" href="{{ $metrics['all'] ? route('account.orders.index') : route('products.index') }}">{{ $metrics['all'] ? 'Clear filters' : 'Browse Products' }}</a>
                        </div>
                    @endforelse
                </div>
            @endif
            <footer class="acct-orders-foot">
                <span>{{ trans_choice('{1} :count order|[0,*] :count orders', $tab === 'drafts' ? $draftCount : $orders->total(), ['count' => $tab === 'drafts' ? $draftCount : $orders->total()]) }}</span>
                @if($tab !== 'drafts' && $orders->hasPages())
                    <nav aria-label="Orders pagination">
                        @if($orders->previousPageUrl())<a href="{{ $orders->previousPageUrl() }}" rel="prev">Previous</a>@endif
                        <span>{{ $orders->currentPage() }} / {{ $orders->lastPage() }}</span>
                        @if($orders->nextPageUrl())<a href="{{ $orders->nextPageUrl() }}" rel="next">Next</a>@endif
                    </nav>
                @endif
                <details class="acct-order-tools" @if(isset($filterValues['status']) || isset($filterValues['period'])) open @endif>
                    <summary>Order tools</summary>
                    <div>
                        @if($tab !== 'drafts')
                            <label>Order status<select form="orders-filter-form" name="status">
                                <option value="">All order statuses</option>
                                @foreach($orderStatuses as $key => $label)<option value="{{ $key }}" @selected(($filterValues['status'] ?? '') === $key)>{{ $label }}</option>@endforeach
                            </select></label>
                            <label>Date range<select form="orders-filter-form" name="period">
                                <option value="">Any time</option>
                                @foreach($periodOptions as $key => $label)<option value="{{ $key }}" @selected(($filterValues['period'] ?? '') === (string) $key)>{{ $label }}</option>@endforeach
                            </select></label>
                            <button type="submit" class="acct-button" form="orders-filter-form">Apply filters</button>
                        @endif
                        <a href="{{ route('account.artwork.index') }}">Artwork approvals</a><a href="{{ route('account.downloads.index') }}">Order downloads</a><a href="{{ route('contact') }}">Order support</a>
                    </div>
                </details>
            </footer>
        </section>
    </div>
</x-storefront.account.page>
