<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\User;
use App\Services\Storefront\CustomerAccountService;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountSidebarPresentationTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_account_sidebar_destination_has_one_shared_heading_and_breadcrumb(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $this->actingAs($customer, 'web')->withSession([
            EnforceCustomerSessionVersion::SESSION_KEY => (int) $customer->auth_session_version,
        ]);
        $items = app(CustomerAccountService::class)->accountNavigation();
        $this->assertSame(['My Orders', 'Bulk Quotes', 'Rewards & Referrals', 'Saved Addresses', 'Payment Methods', 'Profile & Security', 'Help & Support'], array_column($items, 'label'));
        foreach ($items as $item) {
            $html = $this->get($item['href'])->assertOk()->getContent();
            $doc = new DOMDocument();
            $doc->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
            $xpath = new DOMXPath($doc);
            foreach (['//main//h1', '//main//h1[@id="account-page-title"]', '//main//nav[@aria-label="Breadcrumb"]', '//main//nav[@aria-label="Breadcrumb"]/*[@aria-current="page"]'] as $query) {
                $this->assertSame(1, $xpath->query($query)->length, $item['label'].' '.$query);
            }
        }
        // The prototype restores the existing authenticated management shortcut.
        $this->get(route('account.payment-methods.index'))->assertOk();
    }
}
