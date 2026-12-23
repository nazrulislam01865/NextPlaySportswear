<?php

// Dependency-free contract checks. AccountRewardsReferralsScreenTest separately
// exercises this design with a real authenticated application and isolated DB.
$root = dirname(__DIR__, 2);
$read = fn (string $path): string => file_get_contents($root.'/'.$path);
$controller = $read('app/Http/Controllers/Storefront/Account/AccountController.php');
$routes = $read('routes/web.php');
$partial = $read('resources/views/storefront/account/partials/rewards-overview.blade.php');
$nav = $read('app/Services/Storefront/CustomerAccountService.php');
$css = $read('resources/css/account-prototype-rewards.css');
$js = $read('resources/js/storefront.js');
$checks = [
    'legacy reward and referral URLs' => str_contains($routes, "Route::get('/rewards'") && str_contains($routes, "Route::get('/refer-a-friend'"),
    'authenticated data sources' => str_contains($controller, 'rewardsPage($request->user())') && str_contains($controller, 'referralsPage($request->user())'),
    'one sidebar destination for both URLs' => substr_count($nav, "'label' => 'Rewards & Referrals'") === 1 && str_contains($nav, "'also' => ['account.referrals']"),
    'one shared account frame' => str_contains($read('resources/views/components/storefront/account/rewards/page.blade.php'), '<x-storefront.account.frame'),
    'account-bound discount query' => str_contains($controller, '$request->user()->orders()') && str_contains($controller, "where('discount_total', '>', 0)"),
    'no global coupon listing' => ! str_contains($controller, 'Coupon::') && ! str_contains($partial, 'Coupon::'),
    'programme and checkout settings' => str_contains($partial, "\$referrals['enabled']") && str_contains($partial, "\$rewards['programme_active']") && str_contains($partial, "config('storefront.checkout_enabled')"),
    'live balance and progress' => str_contains($partial, "\$rewards['available_rewards']") && str_contains($partial, "\$rewards['progress_percent']"),
    'usable tab links' => str_contains($partial, "route('account.rewards')") && str_contains($partial, "route('account.referrals')") && str_contains($partial, "'tab' => 'discounts'"),
    'customer-only history and blank states' => str_contains($partial, 'No reward activity yet.') && str_contains($partial, 'You have not referred anyone yet.') && str_contains($partial, 'No discounts on your orders yet.'),
    'no mock account or link' => ! preg_match('/example\.com|Jamie Morgan|NPS-JAMIE-UK/i', $partial),
    'terms email native share and clipboard' => str_contains($partial, "route('terms')") && str_contains($partial, 'email_share_url') && str_contains($partial, '@click="shareLink"') && str_contains($partial, '@click="copyLink"'),
    'reusable sharing behaviour' => str_contains($partial, 'referralShareActions(') && str_contains($js, 'navigator.share') && str_contains($js, 'navigator.clipboard'),
    'semantic shared design tokens' => str_contains($partial, 'acct-button acct-button--navy') && str_contains($partial, 'acct-panel') && str_contains($css, 'var(--acct-body)') && str_contains($css, 'var(--acct-accent)'),
];
foreach (['rewards','referrals'] as $entry) {
    $wrapper = $read('resources/views/storefront/account/'.$entry.'.blade.php');
    $checks[$entry.' has combined design'] = str_contains($wrapper, 'title="Rewards & Referrals"') && str_contains($wrapper, "include('storefront.account.partials.rewards-overview')") && str_contains($wrapper, '<x-storefront.account.rewards.page');
}
$failed = array_keys(array_filter($checks, fn ($ok) => ! $ok));
if ($failed) {
    fwrite(STDERR, "Account rewards prototype regression failed: ".implode(', ', $failed)."\n");
    exit(1);
}
echo "Account rewards prototype regression passed (".count($checks)." checks).\n";
