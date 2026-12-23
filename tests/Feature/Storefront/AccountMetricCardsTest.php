<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountMetricCardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_account_metric_group_renders_the_shared_card(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $this->actingAs($customer, 'web')->withSession([
            EnforceCustomerSessionVersion::SESSION_KEY => (int) $customer->auth_session_version,
        ]);

        $orderCards = [
            'Orders placed' => route('account.orders.index'),
            'Open orders' => route('account.orders.index', ['tab' => 'open']),
            'Action required' => route('account.orders.index', ['tab' => 'actions']),
            'Delivered' => route('account.orders.index', ['tab' => 'delivered']),
        ];
        $groups = [
            'Dashboard' => [route('account.dashboard'), 4, $orderCards],
            'Orders' => [route('account.orders.index'), 4, $orderCards],
            'Artwork Approvals' => [route('account.artwork.index'), 3, [
                'Pending Review' => route('account.artwork.index', ['status' => 'pending_review']),
                'Approved' => route('account.artwork.index', ['status' => 'approved']),
                'Needs Revision' => route('account.artwork.index', ['status' => 'needs_revision']),
            ]],
        ];
        foreach (['account.addresses.index', 'account.payment-methods.index', 'account.bulk-quotes.index'] as $route) {
            // The supplied prototype omits the previous extra metric cards on these pages.
            $this->get(route($route))->assertOk()->assertDontSee('np-account-metric-grid', false);
        }

        foreach ($groups as $page => [$url, $columns, $cards]) {
            $doc = new DOMDocument();
            $doc->loadHTML($this->get($url)->assertOk()->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
            $xpath = new DOMXPath($doc);
            $grids = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " np-account-metric-grid--'.$columns.' ")]');
            $this->assertSame(1, $grids->length, $page.' metric grid');
            $rendered = $xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " np-account-metric-card ")]', $grids->item(0));
            $this->assertSame(count($cards), $rendered->length, $page.' card count');

            $index = 0;
            foreach ($cards as $label => $href) {
                $card = $rendered->item($index++);
                $this->assertSame($label, trim($xpath->query('.//*[contains(@class, "np-account-metric-card__label")]', $card)->item(0)->textContent), $page);
                $this->assertSame(1, $xpath->query('.//*[contains(@class, "np-account-metric-card__value")]', $card)->length, $page.' '.$label);
                $this->assertSame(1, $xpath->query('.//*[contains(@class, "np-account-metric-card__icon")]/*[local-name()="svg"]', $card)->length, $page.' '.$label);
                if ($href) {
                    $this->assertSame('a', $card->nodeName, $page.' '.$label.' is a real link');
                    $this->assertSame($href, $card->getAttribute('href'));
                } else {
                    $this->assertSame('div', $card->nodeName, $page.' '.$label.' is not presented as a link');
                    $this->assertFalse($card->hasAttribute('href'));
                    $this->assertFalse($card->hasAttribute('role'));
                }
            }
        }
    }
}
