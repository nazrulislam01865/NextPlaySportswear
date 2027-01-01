<x-layouts.admin title="Rewards Programme" eyebrow="Commerce" subtitle="Control the customer rewards and refer-a-friend values shown across the storefront.">
    @php
        $markets = ['USD' => 'United States', 'GBP' => 'United Kingdom'];
        $labels = [
            'default_progress_target' => 'Default progress target',
            'default_reward_amount' => 'Default next reward',
            'referral_friend_reward_amount' => 'GIVE amount (friend)',
            'referral_referrer_reward_amount' => 'GET amount (referrer)',
            'referral_minimum_order' => 'Minimum friend order',
        ];
    @endphp
    <div class="np-commerce-rewards grid gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
        <form method="POST" action="{{ route('admin.reward-program.update') }}" class="np-commerce-rewards__form rounded-3xl border border-slate-200 bg-white p-6 shadow-card">
            @csrf
            @method('PUT')

            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 pb-5">
                <div>
                    <h2 class="text-xl font-black text-brand-ink">Rewards settings</h2>
                    <p class="mt-1 text-sm text-slate-500">Enter amounts in each market’s own currency. No exchange rate is used.</p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <label class="flex items-center gap-3 rounded-2xl bg-slate-50 px-4 py-3 text-sm font-black text-slate-700">
                        <input type="hidden" name="is_active" value="0" @disabled(!$canManageRewards)>
                        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $settings->is_active)) @disabled(!$canManageRewards)>
                        Rewards active
                    </label>
                    <label class="flex items-center gap-3 rounded-2xl bg-slate-50 px-4 py-3 text-sm font-black text-slate-700">
                        <input type="hidden" name="referral_enabled" value="0" @disabled(!$canManageRewards)>
                        <input type="checkbox" name="referral_enabled" value="1" @checked(old('referral_enabled', $settings->referral_enabled)) @disabled(!$canManageRewards)>
                        Referral active
                    </label>
                </div>
            </div>

            @foreach ($markets as $code => $market)
                @php $amounts = $settings->forCurrency($code); @endphp
                <fieldset class="mt-6 border-t border-slate-100 pt-4">
                    <legend class="text-xl font-black text-brand-ink">{{ $market }} ({{ $code }})</legend>
                    <p class="mt-1 text-sm text-slate-500">
                        {{ $code === 'GBP' ? 'Set all five UK values, or leave them all blank for no UK offer. Zero is a valid bonus.' : 'These are the existing US programme values.' }}
                    </p>
                    <div class="mt-4 grid gap-5 md:grid-cols-2">
                        @foreach ($labels as $field => $label)
                            @php
                                $name = $code === 'USD' ? $field : "regional_amounts[GBP][$field]";
                                $key = $code === 'USD' ? $field : "regional_amounts.GBP.$field";
                            @endphp
                            <label class="block text-sm font-black text-slate-700">{{ $label }} ({{ $code }})
                                <input class="admin-input" type="number" step="0.01" min="{{ $field === 'default_progress_target' ? '0.01' : '0' }}" max="999999.99"
                                    name="{{ $name }}" value="{{ old($key, $amounts[$field] ?? '') }}" @required($code === 'USD') @disabled(!$canManageRewards)>
                                @error($key)<span class="block text-xs text-red-700">{{ $message }}</span>@enderror
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
            @if($canManageRewards)
                <div class="mt-7 flex justify-end"><button class="btn btn-red" type="submit">Save rewards settings</button></div>
            @endif
        </form>

        <aside class="np-commerce-rewards__summary rounded-3xl border border-slate-200 bg-white p-6 shadow-card">
            <p class="text-[length:var(--np-type-micro)] font-black uppercase tracking-[.18em] text-slate-400">Current customer-facing offers</p>
            @foreach ($markets as $code => $market)
                @php $amounts = $settings->forCurrency($code); @endphp
                <h2 class="mt-4 text-sm font-black text-brand-ink">{{ $market }} ({{ $code }})</h2>
                @if ($amounts && $settings->is_active && $settings->referral_enabled)
                    <p class="mt-1 text-lg font-bold text-brand-ink">Give {{ \App\Support\MarketContext::format($amounts['referral_friend_reward_amount'], $code) }}. Get {{ \App\Support\MarketContext::format($amounts['referral_referrer_reward_amount'], $code) }}.</p>
                    <p class="mt-1 text-sm text-slate-600">Minimum eligible first order: {{ \App\Support\MarketContext::format($amounts['referral_minimum_order'], $code) }}.</p>
                @else
                    <p class="mt-1 text-sm text-slate-600">No active referral offer in this market.</p>
                @endif
            @endforeach
            <p class="mt-4 rounded-2xl bg-slate-50 p-4 text-sm font-bold leading-6 text-slate-600">Individual reward balances and progress controls are available from each customer record.</p>
        </aside>
    </div>
</x-layouts.admin>
