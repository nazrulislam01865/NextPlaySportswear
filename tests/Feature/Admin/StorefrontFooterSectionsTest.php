<?php

namespace Tests\Feature\Admin;

use App\Models\Menu;
use App\Models\PaymentMethod;
use App\Models\StorefrontPageSetting;
use App\Models\User;
use App\Services\Catalog\NavigationService;
use App\Services\Storefront\FooterPaymentMethodService;
use App\Services\Storefront\HeaderTopbarService;
use App\Services\Storefront\StorefrontFooterService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class StorefrontFooterSectionsTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]), 'admin');
    }

    private function page(string $route = 'home'): \DOMXPath
    {
        $html = $this->get(route($route))->assertOk()->getContent();
        $doc = new \DOMDocument;
        $doc->loadHTML('<meta charset="utf-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

        return new \DOMXPath($doc);
    }

    public function test_footer_blocks_save_independently_and_reopen_with_legacy_and_other_data_intact(): void
    {
        $this->signIn();
        $record = StorefrontPageSetting::query()->updateOrCreate(['page_key' => HeaderTopbarService::PAGE_KEY], ['title' => 'Header', 'content' => [
            'footer_description' => 'Existing shop description', 'footer_title_shop' => 'Store collections',
            'footer_copyright' => 'Company legacy', 'unrelated_private_setting' => 'retained',
        ]]);
        $this->assertStringContainsString('Existing shop description', $this->page()->evaluate('string(//footer)'));
        $this->get(route('admin.footer-settings.edit'))->assertOk()->assertSee('Existing shop description')->assertSee('Store collections');
        $save = fn ($data) => $this->put(route('admin.footer-settings.update'), $data)->assertSessionHasNoErrors()->assertRedirect(route('admin.footer-settings.edit'));
        $save(['block' => 'brand', 'visible' => 1, 'social' => 1, 'logo' => 0, 'description' => 'New shirt-maker description']);
        $columns = app(StorefrontFooterService::class)->settings()['columns'];
        $columns['items'] = [
            ['title' => 'Published resources', 'source' => '', 'enabled' => 1, 'links' => [['label' => 'Size chart', 'url' => '/size-guide']]],
            ['title' => 'Member news', 'source' => '', 'enabled' => 1, 'links' => [['label' => 'Community', 'url' => '/community']]],
            ['title' => 'Hidden legacy group', 'source' => 'footer_shop', 'enabled' => 0, 'links' => []],
        ];
        $save(['block' => 'columns'] + $columns);
        $bottom = app(StorefrontFooterService::class)->settings()['bottom'];
        $bottom['owner'] = 'Synthetic Sports';
        $bottom['legal'] = [['label' => 'My privacy', 'url' => '/privacy-policy', 'enabled' => 1]];
        $bottom['stripe_countries'] = ['FR', 'bd'];
        $bottom['stripe_more_label'] = 'Business locations';
        PaymentMethod::query()->where('provider', 'stripe')->update(['is_active' => true, 'show_in_footer' => true]);
        app(FooterPaymentMethodService::class)->flush();
        $save(['block' => 'bottom'] + $bottom);
        $this->assertSame('retained', $record->fresh()->content['unrelated_private_setting']);
        $this->assertSame('Existing shop description', $record->fresh()->content['footer_description']);
        $this->get(route('admin.footer-settings.edit'))->assertOk()->assertSee('New shirt-maker description')->assertSee('Published resources')->assertSee('Business locations');
        foreach (['home', 'categories.index'] as $route) {
            $xp = $this->page($route);
            $this->assertSame(['Published resources', 'Member news'], collect($xp->query('//footer//h4'))->map(fn ($el) => $el->textContent)->values()->all());
            $this->assertStringContainsString('New shirt-maker description', $xp->evaluate('string(//footer)'));
            $this->assertStringContainsString('Synthetic Sports', $xp->evaluate('string(//footer)'));
            $this->assertEquals(1, $xp->evaluate('count(//footer//a[normalize-space(.)="My privacy" and @href="/privacy-policy"])'));
            $this->assertEquals(0, $xp->evaluate('count(//footer//a[contains(@aria-label," home")])'));
            $this->assertSame(['fr', 'bd'], collect($xp->query('//footer//*[@data-country-flag]'))->map(fn ($el) => $el->getAttribute('data-country-flag'))->values()->all());
        }
        $columns['items'] = [];
        $save(['block' => 'columns'] + $columns);
        $this->assertEquals(0, $this->page()->evaluate('count(//footer//h4)'));
    }

    public function test_configured_empty_or_inactive_menu_never_resurrects_starter_rows_and_real_menu_links_follow_the_menu(): void
    {
        $this->signIn();
        $menu = Menu::query()->firstOrCreate(['location' => 'footer-company'], ['name' => 'Company menu', 'slug' => 'synthetic-company', 'is_active' => true]);
        $menu->allItems()->delete();
        $menu->update(['is_active' => true]);
        app(NavigationService::class)->flushCache();
        $xp = $this->page();
        $this->assertEquals(0, $xp->evaluate('count(//footer//div[h4="Company"]//li)'));
        $menu->allItems()->create(['label' => 'Published team', 'link_type' => 'custom', 'url' => '/the-team', 'is_active' => true, 'target' => '_self', 'sort_order' => 1]);
        app(NavigationService::class)->flushCache();
        $this->assertEquals(1, $this->page()->evaluate('count(//footer//div[h4="Company"]//a[.="Published team"])'));
        $menu->update(['is_active' => false]);
        app(NavigationService::class)->flushCache();
        $this->assertEquals(0, $this->page()->evaluate('count(//footer//div[h4="Company"]//li)'));
    }

    public function test_bad_links_unknown_countries_and_unprivileged_saves_are_rejected(): void
    {
        $this->signIn();
        $this->get(route('admin.footer-settings.edit'))->assertOk();
        $data = app(StorefrontFooterService::class)->settings()['bottom'];
        $data['legal'] = [['label' => 'Broken', 'url' => '//outside.example', 'enabled' => 1]];
        $data['stripe_countries'] = ['ZZ'];
        $this->put(route('admin.footer-settings.update'), ['block' => 'bottom'] + $data)
            ->assertSessionHasErrors(['legal.0.url', 'stripe_countries.0']);
        $this->assertNotContains('ZZ', app(StorefrontFooterService::class)->settings()['bottom']['stripe_countries']);
        $role = DB::table('admin_roles')->where('slug', 'content_manager')->value('id');
        $permission = DB::table('admin_permissions')->where('key', 'header_topbar.manage')->value('id');
        DB::table('admin_role_permissions')->where('role_id', $role)->where('permission_id', $permission)->update(['allowed' => false]);
        $this->actingAs(User::factory()->create(['role' => 'content_manager', 'is_active' => true]), 'admin')
            ->put(route('admin.footer-settings.update'), ['block' => 'brand', 'visible' => 1, 'logo' => 1, 'social' => 1, 'description' => 'No rights'])
            ->assertForbidden();
    }
}
