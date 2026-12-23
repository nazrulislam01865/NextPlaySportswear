<?php

namespace Tests\Feature;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AccountStorefrontChromeTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_member_storefronts_and_private_account_share_one_global_header_and_footer(): void
    {
        $this->assertChrome(route('privacy'), false, false);
        $this->get(route('account.orders.index'))->assertRedirect(route('login'));

        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $this->withSession([EnforceCustomerSessionVersion::SESSION_KEY => (int) $customer->auth_session_version])
            ->actingAs($customer, 'web');

        $this->assertChrome(route('privacy'), true, false);
        $this->assertChrome(route('account.orders.index'), true, true);
        $this->assertChrome(route('account.profile.edit'), true, true);
    }

    private function assertChrome(string $url, bool $signedIn, bool $account): void
    {
        $html = $this->get($url)->assertOk()->getContent();
        $dom = new DOMDocument();
        $this->assertTrue($dom->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING));
        $xpath = new DOMXPath($dom);
        foreach ([
            "//body/header[@aria-label='Site header']/div[@aria-label='Store utility links']",
            "//body/header[@aria-label='Site header']",
            "//body/footer",
            "//body/footer//a[@href='".route('accessibility')."']",
        ] as $selector) {
            $this->assertCount(1, $xpath->query($selector), $url.' '.$selector);
        }

        $this->assertGreaterThan(0, $xpath->query("//body/header//*[@data-header-search]")->length, $url);
        $action = $signedIn ? 'customer_account_menu' : 'login_menu';
        $this->assertGreaterThan(0, $xpath->query("//body/header//*[@data-header-analytics-label='".$action."']")->length, $url);
        $this->assertSame($account ? 1 : 0, $xpath->query("//main[@id='main-content']//*[@data-account-controls]")->length, $url);
        $this->assertCount(0, $xpath->query("//*[@class='acct-footer acct-wrap' or @class='acct-topbar']"), $url);
    }
}
