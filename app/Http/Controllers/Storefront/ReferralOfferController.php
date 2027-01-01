<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Services\Referrals\ReferralOfferService;
use App\Support\MarketContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class ReferralOfferController extends Controller
{
    public function __construct(private readonly ReferralOfferService $referrals)
    {
    }

    public function show(string $token): View|RedirectResponse
    {
        $currency = $this->referrals->linkCurrency($token);
        if ($currency !== null && $currency !== MarketContext::current()
            && in_array($currency, MarketContext::availableCurrencies(), true)
            && $this->referrals->settings($currency)['enabled']) {
            // Respect the active cart. Region changes require an explicit POST.
            return view('storefront.referral.switch-region', [
                'token' => $token, 'currency' => $currency,
                'label' => MarketContext::markets()[$currency]['label'],
                'seo' => ['title' => 'Referral shopping region | NextPlay Sportswear', 'robots' => 'noindex, nofollow'],
            ]);
        }
        $offer = $this->referrals->activate($token);

        if (! is_array($offer)) {
            return redirect()->route('home')->withErrors(['referral' => 'This referral link is invalid or is not available for this account or shopping region.']);
        }

        return view('storefront.referral.offer', [
            'offer' => $offer,
            'seo' => [
                'title' => 'Your '.MarketContext::format($offer['reward_amount'], $currency).' Referral Offer | NextPlay Sportswear',
                'description' => 'Your NEXTPLAY referral offer is linked to this visit and will be applied when an eligible first order reaches the required spend.',
                'robots' => 'noindex, nofollow',
            ],
        ]);
    }

    public function switchRegion(string $token): RedirectResponse
    {
        $currency = $this->referrals->linkCurrency($token);
        if ($currency === null || ! in_array($currency, MarketContext::availableCurrencies(), true)
            || ! $this->referrals->settings($currency)['enabled']) {
            return redirect()->route('home')->withErrors(['referral' => 'This referral offer is not available.']);
        }
        MarketContext::select($currency);

        return redirect()->route('referral.offer', $token, 303);
    }
}
