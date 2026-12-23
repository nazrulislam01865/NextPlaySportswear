@props(['account' => [], 'navigation' => []])
<aside class="acct-side" aria-label="Account menu" x-data="{expanded: false}">
    <div class="acct-identity">
        <span class="acct-avatar">{{ $account['summary']['initials'] ?? 'NP' }}</span>
        <div><strong>{{ $account['summary']['name'] ?? auth('web')->user()?->name }}</strong><span>My Account</span></div>
        <button type="button" class="acct-menu-toggle" aria-controls="acct-side-links" x-bind:aria-expanded="expanded" x-on:click="expanded=!expanded">Menu <span aria-hidden="true">▾</span></button>
    </div>
    <div id="acct-side-links" class="acct-side-links" x-bind:class="{'acct-side-links--closed': !expanded}">
        <nav aria-label="My account navigation">
            @foreach(collect($navigation)->groupBy('group') as $group => $items)
                <div class="acct-menu-group">
                    <h2>{{ $group }}</h2>
                    @foreach($items as $item)
                        @php($active = request()->routeIs($item['route'], ...($item['also'] ?? [])))
                        <a href="{{ $item['href'] }}" class="acct-menu-link" @if($active) aria-current="page" @endif>
                            <x-storefront.account.icon :name="$item['icon']" :size="17" />
                            <span>{{ $item['label'] }}</span>
                            @if($item['route'] === 'account.orders.*' && ($account['stats']['action_required'] ?? 0) > 0)
                                <small class="acct-action-count" aria-label="{{ $account['stats']['action_required'] }} orders require attention">{{ $account['stats']['action_required'] }}</small>
                            @endif
                        </a>
                    @endforeach
                </div>
            @endforeach
        </nav>
        <form method="POST" action="{{ route('logout') }}" class="acct-logout">
            @csrf
            <button type="submit"><x-storefront.account.icon name="logout" :size="17" /><span>Sign out</span></button>
        </form>
    </div>
</aside>
