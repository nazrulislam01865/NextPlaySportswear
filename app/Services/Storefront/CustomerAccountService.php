<?php

namespace App\Services\Storefront;

use App\Models\User;
use App\Services\Referrals\ReferralOfferService;
use App\Services\Rewards\RewardService;
use App\Support\MarketContext;

class CustomerAccountService
{
    public function __construct(
        private readonly ReferralOfferService $referrals,
        private readonly RewardService $rewards,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function dashboard(User $user): array
    {
        $stats = $this->stats($user);

        return [
            'summary' => $this->identity($user),
            'stats' => $stats,
            'cards' => $this->cards(),
            'quickSteps' => $this->quickSteps(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function profileOptions(): array
    {
        return [
            'sports' => [
                'basketball' => 'Basketball',
                'baseball' => 'Baseball',
                'football' => 'Football',
                'soccer' => 'Soccer',
                'volleyball' => 'Volleyball',
                'hockey' => 'Hockey',
                'cheerleading' => 'Cheerleading',
                'training' => 'Training / gym wear',
                'other' => 'Other / multiple sports',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function addressBook(User $user): array
    {
        $addresses = $user->customerAddresses()
            ->orderByDesc('is_default')
            ->latest()
            ->get();

        return [
            'addresses' => $addresses,
            'total' => $addresses->count(),
            'default' => $addresses->firstWhere('is_default', true),
            'types' => [
                'shipping' => 'Shipping Address',
                'billing' => 'Billing Address',
                'both' => 'Billing & Shipping',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function paymentWallet(User $user): array
    {
        $paymentMethods = $user->customerPaymentMethods()
            ->orderByDesc('is_default')
            ->latest()
            ->get();

        return [
            'paymentMethods' => $paymentMethods,
            'total' => $paymentMethods->count(),
            'default' => $paymentMethods->firstWhere('is_default', true),
            'expiryYears' => range((int) now()->format('Y'), (int) now()->format('Y') + 15),
        ];
    }

    /** @return array<string, mixed> */
    public function sidebarData(User $user): array
    {
        return [
            'summary' => $this->identity($user),
            'stats' => ['action_required' => CustomerOrderActions::countFor($user)],
        ];
    }

    /** @return array<string, mixed> */
    public function rewardsPage(User $user): array
    {
        $data = $this->rewards->pageData($user);
        $data['referral'] = $this->referrals->settings();

        return $data;
    }

    /** @return array<string, mixed> */
    public function referralsPage(User $user): array
    {
        $settings = $this->referrals->settings();
        $currency = $settings['currency'];
        $shareUrl = $settings['enabled'] ? $this->referrals->shareUrl($user) : '';
        $friendReward = (float) $settings['friend_reward_amount'];
        $referrerReward = (float) $settings['referrer_reward_amount'];
        $minimumOrder = (float) $settings['minimum_order'];
        $subject = MarketContext::format($friendReward).' off your first eligible NEXTPLAY order';
        $body = 'Use my NEXTPLAY referral link and get '.MarketContext::format($friendReward).' off your first eligible order of '.MarketContext::format($minimumOrder).' or more: '.$shareUrl;

        $marketReferrals = $user->referralsMade()->where('currency', $currency);
        $referrals = (clone $marketReferrals)
            ->with(['referredUser:id,email', 'order:id,order_number,status,customer_email'])
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(function ($referral): array {
                $email = (string) ($referral->referredUser?->email ?? $referral->order?->customer_email ?? 'Friend');
                return [
                    'friend' => $this->maskEmail($email),
                    'status' => $referral->status,
                    'reward' => $referral->rewarded_at
                        ? MarketContext::format((float) $referral->referrer_reward_amount, $referral->currency).' available'
                        : ($referral->status === 'cancelled'
                            ? 'Not earned — order cancelled'
                            : MarketContext::format((float) $referral->referrer_reward_amount, $referral->currency).' (after paid order completes)'),
                ];
            })
            ->all();

        return [
            'is_example' => false,
            'currency' => $currency,
            'enabled' => (bool) $settings['enabled'],
            'share_url' => $shareUrl,
            'email_share_url' => 'mailto:?subject='.rawurlencode($subject).'&body='.rawurlencode($body),
            'friend_reward_amount' => $friendReward,
            'referrer_reward_amount' => $referrerReward,
            'minimum_order' => $minimumOrder,
            'steps' => [
                ['title' => 'Share your link', 'description' => 'Send your unique link to friends.'],
                ['title' => 'Friend makes first '.MarketContext::format($minimumOrder).'+ eligible purchase', 'description' => 'Your friend gets '.MarketContext::format($friendReward).' off their first eligible order of '.MarketContext::format($minimumOrder).' or more.'],
                ['title' => 'You receive your referral reward', 'description' => 'You get '.MarketContext::format($referrerReward).' to use on a future order after their order is completed.'],
            ],
            'referrals' => $referrals,
            'total_referrals' => count($referrals) < 50 ? count($referrals) : $marketReferrals->count(),
            'questions' => [
                ['question' => 'When do rewards arrive?', 'answer' => 'Referral rewards are added after the referred order is marked completed.'],
                ['question' => 'What orders qualify?', 'answer' => 'Your friend must create a new customer account from your referral and use it once on their first eligible order of '.MarketContext::format($minimumOrder).' or more. Existing customers cannot redeem a referral.'],
            ],
        ];
    }

    private function maskEmail(string $email): string
    {
        if (! str_contains($email, '@')) {
            return $email;
        }

        [$local, $domain] = explode('@', $email, 2);
        $visible = mb_substr($local, 0, min(2, mb_strlen($local)));

        return $visible.'***@'.$domain;
    }

    /**
     * @return list<array{group:string,label:string,href:string,route:string,icon:string,also?:list<string>}>
     */
    public function accountNavigation(): array
    {
        // Group names, destinations and current-page rules are shared by every account screen.
        return [
            ['group' => 'Shopping', 'label' => 'My Orders', 'href' => route('account.orders.index'), 'route' => 'account.orders.*', 'also' => ['account.dashboard', 'account.artwork.*', 'account.returns.*', 'account.downloads.*', 'account.refunds.*', 'account.credit-notes.*'], 'icon' => 'orders'],
            ['group' => 'Shopping', 'label' => 'Bulk Quotes', 'href' => route('account.bulk-quotes.index'), 'route' => 'account.bulk-quotes.*', 'icon' => 'quote'],
            ['group' => 'Shopping', 'label' => 'Rewards & Referrals', 'href' => route('account.rewards'), 'route' => 'account.rewards', 'also' => ['account.referrals'], 'icon' => 'gift'],
            ['group' => 'Account', 'label' => 'Saved Addresses', 'href' => route('account.addresses.index'), 'route' => 'account.addresses.*', 'icon' => 'location'],
            ['group' => 'Account', 'label' => 'Payment Methods', 'href' => route('account.payment-methods.index'), 'route' => 'account.payment-methods.*', 'icon' => 'payment'],
            ['group' => 'Account', 'label' => 'Profile & Security', 'href' => route('account.profile.edit'), 'route' => 'account.profile.*', 'icon' => 'profile'],
            ['group' => 'Help', 'label' => 'Help & Support', 'href' => route('account.support.index'), 'route' => 'account.support.*', 'icon' => 'support'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function identity(User $user): array
    {
        return [
            'name' => $user->name,
            'email' => $user->email,
            'initials' => $this->initials($user->name),
            'membership' => 'Customer account',
            'joined' => optional($user->created_at)->format('M d, Y'),
        ];
    }

    /**
     * @return array<string, int|float|string>
     */
    private function stats(User $user): array
    {
        $orders = $user->orders()
            ->reorder()
            ->selectRaw("COUNT(*) as total_orders")
            ->selectRaw("SUM(CASE WHEN status NOT IN ('completed', 'cancelled') THEN 1 ELSE 0 END) as open_orders")
            ->selectRaw("SUM(CASE WHEN payment_status IN ('pending', 'failed', 'processing') THEN 1 ELSE 0 END) as awaiting_payment")
            ->first();

        $rewardBalance = max(0, $this->rewards->availableBalance($user));

        return [
            'action_required' => CustomerOrderActions::countFor($user),
            'total_orders' => (int) ($orders?->total_orders ?? 0),
            'open_orders' => (int) ($orders?->open_orders ?? 0),
            'awaiting_payment' => (int) ($orders?->awaiting_payment ?? 0),
            'saved_addresses' => $user->customerAddresses()->count(),
            'payment_methods' => $user->customerPaymentMethods()->count(),
            'reward_balance' => $rewardBalance,
            'reward_balance_display' => MarketContext::format($rewardBalance),
        ];
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function cards(): array
    {
        return [
            [
                'key' => 'orders',
                'title' => 'Order History',
                'description' => 'View past orders, track status, and reorder easily.',
                'icon' => 'order-history',
                'tone' => 'blue',
                'href' => route('account.orders.index'),
            ],
            [
                'key' => 'order-center',
                'title' => 'Order Center',
                'description' => 'Create and manage new orders from start to finish.',
                'icon' => 'order-center',
                'tone' => 'orange',
                'href' => route('account.orders.dashboard'),
            ],
            [
                'key' => 'addresses',
                'title' => 'Saved Addresses',
                'description' => 'Manage your billing and shipping addresses.',
                'icon' => 'address',
                'tone' => 'blue',
                'href' => route('account.addresses.index'),
            ],
            [
                'key' => 'payment-methods',
                'title' => 'Payment Methods',
                'description' => 'Manage saved payment methods securely.',
                'icon' => 'payment',
                'tone' => 'green',
                'href' => route('account.payment-methods.index'),
            ],
            [
                'key' => 'profile',
                'title' => 'Profile & Security',
                'description' => 'Update your profile, organization settings and password.',
                'icon' => 'profile',
                'tone' => 'purple',
                'href' => route('account.profile.edit'),
            ],
            [
                'key' => 'support',
                'title' => 'Support',
                'description' => 'Get help with orders, returns, or quote requests.',
                'icon' => 'support',
                'tone' => 'slate',
                'href' => route('contact'),
            ],
        ];
    }

    /**
     * @return array<int, string>
     */
    private function quickSteps(): array
    {
        return [
            'Save your preferred address for faster checkout.',
            'Add a payment method for secure and easy payments.',
            'Keep your profile information up to date.',
        ];
    }


    private function initials(?string $name): string
    {
        $parts = collect(explode(' ', trim((string) $name)))
            ->filter()
            ->take(2)
            ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)));

        return $parts->implode('') ?: 'NP';
    }
}
