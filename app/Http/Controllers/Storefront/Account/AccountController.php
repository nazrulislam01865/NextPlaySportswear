<?php

namespace App\Http\Controllers\Storefront\Account;

use App\Http\Controllers\Controller;
use App\Services\Storefront\CustomerAccountService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function __construct(private readonly CustomerAccountService $accountService)
    {
    }

    public function index(Request $request, OrderCenterController $orders): View
    {
        // The account home and the orders links must display the same customer-scoped workspace.
        return $orders->index($request);
    }

    public function rewards(Request $request): View
    {
        return $this->rewardsAndReferrals($request);
    }

    public function referrals(Request $request): View
    {
        return $this->rewardsAndReferrals($request, true);
    }

    private function rewardsAndReferrals(Request $request, bool $referralEntry = false): View
    {
        $requestedTab = $request->query('tab');
        $tab = $referralEntry ? 'referrals' : (in_array($requestedTab, ['activity', 'discounts'], true) ? $requestedTab : 'activity');

        return view('storefront.account.'.($referralEntry ? 'referrals' : 'rewards'), [
            'seo' => $this->seo('Rewards & Referrals | NextPlay Sportswear'),
            'rewards' => $this->accountService->rewardsPage($request->user()),
            'referrals' => $this->accountService->referralsPage($request->user()),
            'discounts' => $tab === 'discounts' ? $request->user()->orders()
                ->where('discount_total', '>', 0)
                ->latest('id')->paginate(15, ['id', 'order_number', 'currency', 'discount_total', 'created_at'])
                ->appends(['tab' => 'discounts'])->fragment('reward-history') : null,
            'tab' => $tab,
            'account' => $this->accountService->sidebarData($request->user()),
            'navigation' => $this->accountService->accountNavigation(),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function seo(string $title): array
    {
        return [
            'title' => $title,
            'description' => 'Manage your NextPlay Sportswear profile, orders, delivery details, returns, downloads, and support.',
            'robots' => 'noindex, nofollow',
        ];
    }
}
