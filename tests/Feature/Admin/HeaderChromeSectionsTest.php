<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\Storefront\HeaderChromeFields;
use App\Services\Storefront\HeaderTopbarService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HeaderChromeSectionsTest extends TestCase
{
    use RefreshDatabase;

    protected function usesLegacyUsdStorefrontFixture(): bool { return false; }

    public function test_header_sections_save_and_render_including_mobile_and_account_state(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]), 'admin');
        $edit = route('admin.header-topbar-settings.edit');
        $this->get($edit)->assertOk()->assertDontSee('name="follow_label"', false);
        $changes = [
            'main' => ['header_mobile_search_placeholder' => 'Find kits in compact header', 'header_search_label' => 'Find products', 'header_search_placeholder' => 'Search our kits'],
            'utility' => ['utility_help_label' => 'Ask the team', 'region_title' => 'Select your store', 'region_note' => 'Baskets belong to their own market.'],
            'drawer' => ['drawer_search_placeholder' => 'Find kits on mobile', 'drawer_contact_label' => 'Message the store'],
            'account' => ['account_title' => 'Your team account', 'account_signin_label' => 'Customer login'],
            'cart' => ['cart_title' => 'Your kit bag', 'cart_empty_text' => 'No items in the bag.', 'cart_start_label' => 'Choose teamwear'],
            'wishlist' => ['wishlist_title' => 'Your favourites', 'wishlist_empty_text' => 'No saved teamwear.'],
            'navigation' => ['nav_sale_label' => 'Current deals'],
        ];
        foreach ($changes as $id => $patch) {
            $fields = HeaderChromeFields::sections()[$id]['fields'];
            $payload = array_replace(array_map(fn ($f) => $f['default'], $fields), $patch);
            $this->put(route('admin.header-topbar-settings.update'), ['section' => $id]+$payload)
                ->assertSessionHasNoErrors()->assertRedirect();
        }
        $this->get($edit)->assertOk()->assertSee('Ask the team')->assertSee('Your kit bag');
        $page = $this->get(route('faq'))->assertOk();
        foreach ($changes as $patch) {
            foreach ($patch as $caption) $page->assertSee($caption);
        }
        $page->assertSee('data-header-action="account"', false)
            ->assertSee('data-region-form', false)->assertSee('data-wishlist-header-link', false);
        $signedIn = User::factory()->create();
        $this->actingAs($signedIn, 'web')->get(route('faq'))->assertOk()->assertSee('Your team account')
            ->assertSee('action="'.route('logout').'"', false)->assertDontSee('Customer login');
    }

    public function test_hiding_header_actions_preserves_product_wishlist_context_and_other_sections(): void
    {
        $service = app(HeaderTopbarService::class);
        $service->update(['account_action_enabled' => false, 'cart_action_enabled' => false, 'wishlist_action_enabled' => false,
            'utility_help_enabled' => false, 'region_enabled' => false, 'nav_enabled' => false], null);
        $page = $this->get(route('faq'))->assertOk();
        $page->assertDontSee('id="nav-account-popover"', false)->assertDontSee('id="nav-cart-popover"', false)
            ->assertDontSee('id="nav-wishlist-popover"', false)->assertDontSee('data-nph-nav', false)
            ->assertDontSee('id="np-store-region"', false)->assertDontSee('id="np-drawer-region"', false)
            ->assertSee('data-wishlist-status-endpoint=', false)->assertSee('data-header-main-row', false)
            ->assertSee('data-header-search', false);
    }
}
