<?php

namespace Tests\Feature\Admin;

use App\Models\StorefrontPageSetting;
use App\Models\User;
use App\Services\Storefront\HeaderTopbarService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class HeaderTopbarSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function usesLegacyUsdStorefrontFixture(): bool { return false; }

    protected function setUp(): void
    {
        parent::setUp();
        Cache::forget(HeaderTopbarService::CACHE_KEY);
    }

    /** @return array<string, mixed> */
    private function payload(array $overrides = []): array
    {
        return array_replace(app(HeaderTopbarService::class)->defaults(), $overrides);
    }

    public function test_super_admin_can_open_editor_and_see_it_in_storefront_settings_sidebar(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.header-topbar-settings.edit'))
            ->assertOk()
            ->assertSee('Storefront Settings')
            ->assertSee('Header &amp; Top Bar Settings', false)
            ->assertSee('Save Top Bar Settings');
    }

    public function test_saved_settings_update_the_real_storefront_topbar_and_clear_cache(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $service = app(HeaderTopbarService::class);
        $service->settings(); // Warm cache before updating.

        $this->actingAs($admin, 'admin')
            ->put(route('admin.header-topbar-settings.update'), $this->payload([
                'announcement_text' => 'TEAM KITS • MADE TO WIN',
                'track_order_label' => 'Order Status',
                'whatsapp_label' => 'Chat with Us',
                'whatsapp_number' => '+8801700000000',
                'whatsapp_url' => '',
                'instagram_enabled' => false,
                'facebook_url' => 'https://www.facebook.com/nextplay-test',
                'background_color' => '#123456',
                'text_color' => '#F1E2D3',
                'links_gap_px' => 14,
            ]))
            ->assertRedirect(route('admin.header-topbar-settings.edit'))
            ->assertSessionHasNoErrors();

        $this->assertSame('TEAM KITS • MADE TO WIN', $service->settings()['announcement_text']);
        $this->assertDatabaseHas('storefront_page_settings', ['page_key' => HeaderTopbarService::PAGE_KEY]);

        $html = Blade::render('<x-storefront.topbar />');
        $this->assertStringContainsString('TEAM KITS', $html);
        $this->assertStringContainsString('Order Status', $html);
        // Support links still use their saved settings in the existing drawer, not in the market selector.
        $drawer = Blade::render('<x-storefront.header />');
        $this->assertStringContainsString('Chat with Us', $drawer);
        $this->assertStringContainsString('https://wa.me/8801700000000', $drawer);
        $this->assertStringContainsString('https://www.facebook.com/nextplay-test', $drawer);
        $this->assertStringContainsString('background: #123456;', $html);
        $this->assertStringContainsString('color: #F1E2D3;', $html);
        $this->assertStringContainsString('--np-utility-gap: 14px;', $html);
        Cache::forget(HeaderTopbarService::CACHE_KEY);
        $saved = app(HeaderTopbarService::class)->settings();
        $this->assertSame('#123456', $saved['background_color']);
        $this->assertSame('#F1E2D3', $saved['text_color']);
        $this->assertSame(14, $saved['links_gap_px']);
        $this->assertStringNotContainsString('data-header-analytics-label="instagram"', $html);
    }

    public function test_visibility_switches_hide_selected_elements_without_hiding_other_links(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        $this->actingAs($admin, 'admin')
            ->put(route('admin.header-topbar-settings.update'), $this->payload([
                'announcement_enabled' => false,
                'whatsapp_enabled' => false,
                'facebook_enabled' => false,
                'instagram_enabled' => false,
                'youtube_enabled' => false,
                'tiktok_enabled' => false,
            ]))->assertSessionHasNoErrors();

        $html = Blade::render('<x-storefront.topbar />');
        $this->assertStringContainsString('np-utility-bar', $html);
        $this->assertStringContainsString('Track Order', $html);
        $this->assertStringNotContainsString('np-utility-marquee-track', $html);
        $this->assertStringNotContainsString('np-whatsapp-link', $html);
        $this->assertStringNotContainsString('np-social-links', $html);
    }

    public function test_master_switch_hides_the_entire_header_bar(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        $this->actingAs($admin, 'admin')
            ->put(route('admin.header-topbar-settings.update'), $this->payload(['bar_enabled' => false]))
            ->assertSessionHasNoErrors();

        $this->assertStringNotContainsString('np-utility-bar', Blade::render('<x-storefront.topbar />'));
        $this->get(route('faq'))->assertOk()->assertDontSee('id="np-drawer-region"', false);
    }

    public function test_utility_shows_configured_store_information_and_real_help_and_shipping_destinations(): void
    {
        config(['storefront.area_served' => 'Sample area', 'payments.gateways.stripe.currency' => 'USD']);
        $html = Blade::render('<x-storefront.topbar />');
        $this->assertStringContainsString('Custom Sportswear &amp; Teamwear', $html);
        $this->assertStringNotContainsString('Service area:', $html);
        $this->assertStringNotContainsString('Configured payment currency:', $html);
        $this->assertStringContainsString('Your cart is saved separately for each region.', $html);
        $this->assertStringContainsString('UK · GBP', $html);
        $this->assertStringContainsString('United States · USD', $html);
        $this->assertStringContainsString('United Kingdom · GBP', $html);
        $dom = new \DOMDocument;
        $dom->loadHTML('<meta charset="utf-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $this->assertEquals(1, $xpath->evaluate('count(//li[@aria-disabled="true" and contains(., "United States") and contains(., "Unavailable")])'));
        $this->assertEquals(1, $xpath->evaluate('count(//li[@aria-current="true" and contains(., "United Kingdom")])'));
        $this->assertEquals(1, $xpath->evaluate('count(//details[@id="np-store-region"]//form[@method="POST"])'));
        $this->assertEquals(0, $xpath->evaluate('count(//details[@id="np-store-region"]//button[@value="USD"])'));
        $this->assertStringNotContainsString('US · USD', $html);
        $this->assertStringContainsString('href="'.route('faq').'"', $html);
        $this->assertStringContainsString('href="'.route('shipping').'"', $html);
        $this->assertStringContainsString('id="np-store-region"', $html);
        $this->assertStringNotContainsString('https://wa.me/10000000000', $html);
    }

    public function test_changing_only_gateway_currency_never_advertises_an_active_gbp_store(): void
    {
        config(['payments.gateways.stripe.currency' => 'GBP']);
        $html = Blade::render('<x-storefront.topbar />');
        $this->assertStringContainsString('United Kingdom · GBP', $html);
        // Changing the gateway does not change the shopper's selection or publish any prices.
        $this->assertStringContainsString('UK · GBP', $html);
        $this->assertStringNotContainsString('value="USD"', $html);
        $this->assertStringNotContainsString('US · USD', $html);
    }

    public function test_managed_shipping_destination_and_visibility_are_preserved_in_the_utility_bar(): void
    {
        $menu = \App\Models\Menu::query()->create([
            'name' => 'Main', 'slug' => 'main', 'location' => 'header-primary', 'is_active' => true,
        ]);
        $shipping = $menu->allItems()->create([
            'label' => 'Freight information', 'link_type' => 'custom', 'url' => '/delivery-help',
            'target' => '_blank', 'css_class' => 'np-shipping-action', 'is_active' => true, 'sort_order' => 10,
        ]);
        $navigation = app(\App\Services\Catalog\NavigationService::class);
        $navigation->flushCache();
        $html = Blade::render('<x-storefront.topbar />');
        $this->assertStringContainsString('Freight information', $html);
        $this->assertStringContainsString('href="/delivery-help"', $html);
        $this->assertStringContainsString('rel="noopener noreferrer"', $html);

        $shipping->update(['is_active' => false]);
        $navigation->flushCache();
        $this->assertStringNotContainsString('href="/delivery-help"', Blade::render('<x-storefront.topbar />'));
    }

    public function test_invalid_or_unsafe_links_and_colors_are_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        $this->actingAs($admin, 'admin')
            ->put(route('admin.header-topbar-settings.update'), $this->payload([
                'instagram_url' => 'javascript:alert(1)',
                'background_color' => 'red;position:fixed',
            ]))
            ->assertSessionHasErrors(['instagram_url', 'background_color']);

        $this->assertDatabaseMissing('storefront_page_settings', ['page_key' => HeaderTopbarService::PAGE_KEY]);
    }

    public function test_users_without_manage_permission_cannot_write_topbar_settings(): void
    {
        $viewer = User::factory()->create(['role' => 'support_agent', 'is_active' => true]);

        $this->actingAs($viewer, 'admin')
            ->put(route('admin.header-topbar-settings.update'), $this->payload())
            ->assertForbidden();

        $this->assertDatabaseMissing('storefront_page_settings', ['page_key' => HeaderTopbarService::PAGE_KEY]);
    }

    public function test_announcement_marquee_renders_by_default_with_fixed_links_outside_it(): void
    {
        $html = Blade::render('<x-storefront.topbar />');

        $this->assertStringContainsString('data-np-marquee', $html);
        $this->assertStringContainsString('data-np-marquee-speed="45"', $html);
        // Seamless loop: the text is present twice, the clone hidden from assistive tech.
        $this->assertSame(2, substr_count($html, 'np-nav-utility__marquee-item"'));
        $this->assertStringContainsString('aria-hidden="true"><span class="np-nav-utility__marquee-item">', $html);
        $this->assertGreaterThan(
            strpos($html, 'data-np-marquee'),
            strpos($html, 'np-nav-utility__links'),
            'Track Order, Shipping, Help and region controls must stay outside the marquee.'
        );
        $dom = new \DOMDocument;
        $dom->loadHTML('<meta charset="utf-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $this->assertEquals(0, $xpath->evaluate('count(//*[@data-np-marquee]//a)'));
        $this->assertEquals(0, $xpath->evaluate('count(//*[@data-np-marquee]//details)'));
    }

    public function test_admin_can_disable_marquee_and_change_speed(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        $this->actingAs($admin, 'admin')
            ->put(route('admin.header-topbar-settings.update'), $this->payload([
                'announcement_text' => 'COMING SOON',
                'announcement_marquee_speed' => 80,
            ]))->assertSessionHasNoErrors();
        $html = Blade::render('<x-storefront.topbar />');
        $this->assertStringContainsString('data-np-marquee-speed="80"', $html);

        $this->actingAs($admin, 'admin')
            ->put(route('admin.header-topbar-settings.update'), $this->payload([
                'announcement_text' => 'COMING SOON',
                'announcement_marquee_enabled' => false,
            ]))->assertSessionHasNoErrors();
        $html = Blade::render('<x-storefront.topbar />');
        $this->assertStringNotContainsString('data-np-marquee', $html);
        $this->assertStringContainsString('<span class="np-nav-utility__title">COMING SOON</span>', $html);
    }

    public function test_marquee_speed_is_validated_and_bad_stored_values_fall_back_safely(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);

        foreach ([0, 5, 9999, 'fast'] as $bad) {
            $this->actingAs($admin, 'admin')
                ->put(route('admin.header-topbar-settings.update'), $this->payload(['announcement_marquee_speed' => $bad]))
                ->assertSessionHasErrors('announcement_marquee_speed');
        }

        $service = app(HeaderTopbarService::class);
        $this->assertSame(45, $service->marqueeSpeed(['announcement_marquee_speed' => 'garbage']));
        $this->assertSame(150, $service->marqueeSpeed(['announcement_marquee_speed' => 100000]));
        $this->assertSame(15, $service->marqueeSpeed(['announcement_marquee_speed' => -3]));
    }

    public function test_header_without_saved_settings_keeps_the_default_announcement(): void
    {
        $this->assertDatabaseMissing('storefront_page_settings', ['page_key' => HeaderTopbarService::PAGE_KEY]);
        $this->assertStringContainsString('Custom Sportswear &amp; Teamwear', Blade::render('<x-storefront.topbar />'));
    }

    public function test_header_markup_exposes_the_navigation_row_the_scroll_script_keeps_sticky(): void
    {
        $html = Blade::render('<x-storefront.header />');

        $this->assertStringContainsString('data-np-header-chrome', $html);
        $this->assertStringContainsString('data-nph-nav', $html);
        $this->assertStringContainsString('np-utility-bar', $html);
    }
}
