@php
    $symbol = \App\Support\MarketContext::symbol($rewards['currency']);
    $money = static fn ($amount, bool $compact = false) => $symbol.number_format((float) $amount, $compact && (float) $amount == floor((float) $amount) ? 0 : 2);
    $checkoutOpen = (bool) config('storefront.checkout_enabled');
@endphp

<div class="acct-rewards">
    <div class="acct-rewards__summary">
        <section class="acct-panel acct-rewards__balance" aria-labelledby="reward-balance-label">
            <p id="reward-balance-label">Available rewards</p>
            <strong class="acct-rewards__amount">{{ $money($rewards['available_rewards']) }}</strong>
            @if ($rewards['progress_configured'])
                <progress aria-label="Progress towards your next reward" max="100" value="{{ $rewards['progress_percent'] }}">{{ $rewards['progress_percent'] }}%</progress>
                <p class="acct-rewards__detail">{{ $money($rewards['spent'], true) }} of {{ $money($rewards['target'], true) }} spent · {{ $money($rewards['remaining'], true) }} to next {{ $money($rewards['reward_value'], true) }} reward</p>
            @else
                <p class="acct-rewards__detail">No progress target is configured for {{ $rewards['currency'] }}.</p>
            @endif
            <div class="acct-rewards__checkout">
                <p>{{ ! $rewards['programme_active'] ? 'The rewards programme is paused.' : (! $checkoutOpen ? 'Checkout is currently paused.' : 'Apply credit on an eligible future order') }}</p>
                @if ($rewards['programme_active'] && $checkoutOpen)
                    {{-- The cart is the established place to review and opt in to applying credit. --}}
                    <a class="acct-button acct-button--navy" href="{{ route('cart.index') }}">Try in Checkout</a>
                @else
                    <button class="acct-button acct-button--navy" type="button" disabled>Try in Checkout</button>
                @endif
            </div>
        </section>
        <section class="acct-panel acct-rewards__share" aria-labelledby="referral-offer-heading">
            @if ($referrals['enabled'])
                <h2 id="referral-offer-heading">Give {{ $money($referrals['friend_reward_amount'], true) }}. Get {{ $money($referrals['referrer_reward_amount'], true) }}.</h2>
                <p>Your friend gets {{ $money($referrals['friend_reward_amount'], true) }} off an eligible first order of {{ $money($referrals['minimum_order'], true) }}+. You receive {{ $money($referrals['referrer_reward_amount'], true) }} after completion.</p>
                <div x-data="referralShareActions(@js(['url' => $referrals['share_url'], 'title' => 'NEXTPLAY Refer a Friend', 'text' => 'Use my NEXTPLAY referral link on your first eligible order.']))">
                    <div class="acct-rewards__copy">
                        <label class="sr-only" for="referral-share-url">Your unique referral link</label>
                        <input id="referral-share-url" type="url" value="{{ $referrals['share_url'] }}" readonly x-ref="shareUrl">
                        <button type="button" class="acct-button" @click="copyLink" :aria-busy="busy.toString()"><x-storefront.account.rewards.icon name="copy" :size="16" /><span x-text="copied ? 'Copied' : 'Copy'">Copy</span></button>
                    </div>
                    <details class="acct-rewards__more">
                        <summary>Sharing options &amp; programme terms</summary>
                        <div><a href="{{ $referrals['email_share_url'] }}">Share by email</a><button type="button" @click="shareLink" :aria-busy="busy.toString()">Share link</button><a href="{{ route('terms') }}">Programme terms</a></div>
                        <ol>
                            @foreach ($referrals['steps'] as $step)
                                <li><strong>{{ $step['title'] }}.</strong> {{ $step['description'] }}</li>
                            @endforeach
                        </ol>
                        @foreach ($referrals['questions'] as $question)
                            <p><strong>{{ $question['question'] }}</strong> {{ $question['answer'] }}</p>
                        @endforeach
                    </details>
                </div>
            @else
                <h2 id="referral-offer-heading">Refer a Friend is currently paused</h2>
                <p>New referrals are unavailable at the moment. You can still review your account activity.</p>
                <a href="{{ route('terms') }}">Programme terms</a>
            @endif
        </section>
    </div>
    <section class="acct-panel acct-rewards__history" id="reward-history" aria-label="Rewards and referrals history">
        <nav class="acct-tabs" aria-label="Reward views">
            <a href="{{ route('account.rewards') }}#reward-history" @if ($tab === 'activity') aria-current="page" @endif>Reward Activity</a>
            <a href="{{ route('account.referrals') }}#reward-history" @if ($tab === 'referrals') aria-current="page" @endif>My Referrals ({{ $referrals['total_referrals'] }})</a>
            <a href="{{ route('account.rewards', ['tab' => 'discounts']) }}#reward-history" @if ($tab === 'discounts') aria-current="page" @endif>Discounts</a>
        </nav>
        @if ($tab === 'activity')
            <ul class="acct-rewards__list" aria-label="Reward activity">
                @forelse ($rewards['activity'] as $row)
                    <li><div><strong>{{ $row['activity'] }}</strong><small>{{ $row['date'] }}</small></div><div class="acct-rewards__status"><b>{{ $row['progress'] >= 0 ? '+' : '−' }}{{ $money(abs($row['progress'])) }}</b><span class="acct-rewards__pill" data-state="{{ strtolower($row['status']) }}">{{ $row['status'] }}</span></div></li>
                @empty
                    <li class="acct-rewards__empty">No reward activity yet.</li>
                @endforelse
            </ul>
        @elseif ($tab === 'referrals')
            <ul class="acct-rewards__list" aria-label="Your referrals">
                @forelse ($referrals['referrals'] as $row)
                    <li><div><strong>{{ $row['friend'] }}</strong><small>{{ $row['reward'] }}</small></div><span class="acct-rewards__pill" data-state="{{ strtolower($row['status']) }}">{{ ucfirst($row['status']) }}</span></li>
                @empty
                    <li class="acct-rewards__empty">You have not referred anyone yet.</li>
                @endforelse
            </ul>
            @if($referrals['total_referrals'] > count($referrals['referrals']))
                <p class="acct-rewards__empty">Showing your most recent {{ count($referrals['referrals']) }} referrals.</p>
            @endif
        @else
            <ul class="acct-rewards__list" aria-label="Discounts on your orders">
                @forelse ($discounts as $order)
                    <li><div><a href="{{ route('account.orders.show', $order) }}"><strong>Order {{ $order->order_number }}</strong></a><small>{{ $order->created_at?->format('d M Y') }}</small></div><div class="acct-rewards__status"><b>−{{ \App\Support\MarketContext::format($order->discount_total, $order->currency) }}</b><span class="acct-rewards__pill">Order discount</span></div></li>
                @empty
                    <li class="acct-rewards__empty">No discounts on your orders yet.</li>
                @endforelse
            </ul>
            @if($discounts->hasPages())
                <div class="acct-rewards__pagination">{{ $discounts->links() }}</div>
            @endif
        @endif
    </section>
</div>
