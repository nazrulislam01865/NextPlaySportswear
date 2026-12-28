<?php

namespace Tests\Feature\Admin;

use App\Models\StorefrontBrandingSetting;
use App\Models\StorefrontPageSetting;
use App\Models\User;
use App\Services\Storefront\FooterSocialLinksService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FooterSocialLinksTest extends TestCase
{
    use RefreshDatabase;

    private const LINKS = [
        'facebook' => 'https://www.facebook.com/storefront-test',
        'linkedin' => 'https://www.linkedin.com/company/storefront-test/',
        'instagram' => 'https://www.instagram.com/storefront-test/',
    ];

    private function editor(): User
    {
        return User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
    }

    private function payload(array $links): array
    {
        $fields = [];
        foreach ($links as $network => $url) {
            $fields['footer_'.$network.'_url'] = $url;
        }
        return $fields;
    }

    private function footerLinks(string $html): array
    {
        $dom = new \DOMDocument;
        $dom->loadHTML('<meta charset="utf-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $nodes = $xpath->query('//footer//nav[@aria-label="Follow us on social media"]/a');
        $links = [];
        $order = 0;
        foreach ($nodes as $node) {
            $this->assertSame('_blank', $node->getAttribute('target'));
            $this->assertSame('noopener noreferrer', $node->getAttribute('rel'));
            $this->assertStringContainsString('opens in a new tab', $node->getAttribute('aria-label'));
            $network = array_search($node->getAttribute('title'), FooterSocialLinksService::NETWORKS, true);
            $this->assertNotFalse($network);
            $this->assertEquals(1, $xpath->evaluate('count(./img[@aria-hidden="true" and @alt="" and @src="'.asset('images/social/'.$network.'.svg').'"])', $node));
            $this->assertFileExists(public_path('images/social/'.$network.'.svg'));
            $this->assertStringNotContainsString(' border', ' '.$node->getAttribute('class'));
            $this->assertEquals(1, $xpath->evaluate('count(../preceding-sibling::a[1])', $node), 'Social links must be within the branding column below the logo.');
            $links[$network] = $node->getAttribute('href');
            $order++;
        }
        $this->assertEquals(count($links), $order);
        return $links;
    }

    public function test_admin_settings_persist_and_render_in_the_shared_storefront_footer(): void
    {
        config([
            'storefront.social.facebook' => 'https://www.facebook.com/configured-default',
            'storefront.social.instagram' => 'https://www.instagram.com/configured-default/',
        ]);

        config([
            'flowtrack.enabled' => true,
            'flowtrack.base_url' => 'https://flowtrack-test.invalid',
            'flowtrack.token' => 'synthetic-test-token',
            'flowtrack.catalog_events_enabled' => false,
        ]);
        Http::fake();

        $admin = $this->editor();
        $defaults = app(FooterSocialLinksService::class)->settings(); // Warm cache.
        $this->assertSame('', $defaults['linkedin']);
        $this->assertSame('https://www.facebook.com/configured-default', $defaults['facebook']);

        Storage::fake('public');
        Storage::disk('public')->put('branding/footer.png', 'existing');
        $branding = StorefrontBrandingSetting::query()->create(['footer_logo_path' => 'branding/footer.png']);

        $this->actingAs($admin, 'admin')->get(route('admin.storefront-branding.edit'))
            ->assertOk()->assertSee('Footer Social Links')
            ->assertSee('name="footer_facebook_url"', false)
            ->assertSee('name="footer_linkedin_url"', false)
            ->assertSee('name="footer_instagram_url"', false);

        $this->put(route('admin.storefront-branding.update'), $this->payload(self::LINKS))
            ->assertRedirect(route('admin.storefront-branding.edit'))->assertSessionHasNoErrors();

        $record = StorefrontPageSetting::query()->where('page_key', FooterSocialLinksService::PAGE_KEY)->sole();
        $this->assertSame(self::LINKS, $record->content);
        $this->assertEquals($admin->id, $record->updated_by);
        $this->assertSame(self::LINKS, app(FooterSocialLinksService::class)->settings());
        $this->assertSame('branding/footer.png', $branding->fresh()->footer_logo_path);
        Storage::disk('public')->assertExists('branding/footer.png');
        Http::assertNothingSent();

        $this->get(route('admin.storefront-branding.edit'))->assertOk()->assertSee(self::LINKS['linkedin']);
        auth('admin')->logout();
        foreach (['home', 'about', 'contact'] as $page) {
            $response = $this->get(route($page))->assertOk();
            $this->assertSame(self::LINKS, $this->footerLinks($response->getContent()));
        }
    }

    public function test_blanking_a_link_hides_it_without_falling_back_or_touching_other_links(): void
    {
        config([
            'storefront.social.facebook' => 'https://www.facebook.com/configured-default',
            'storefront.social.instagram' => 'https://www.instagram.com/configured-default/',
        ]);

        $admin = $this->editor();
        $this->actingAs($admin, 'admin')->put(route('admin.storefront-branding.update'), $this->payload(self::LINKS))->assertSessionHasNoErrors();
        $this->put(route('admin.storefront-branding.update'), ['footer_facebook_url' => ''])->assertSessionHasNoErrors();
        $record = StorefrontPageSetting::query()->where('page_key', FooterSocialLinksService::PAGE_KEY)->sole();
        $this->assertSame('', $record->content['facebook']);
        $this->assertSame(self::LINKS['linkedin'], $record->content['linkedin']);

        auth('admin')->logout();
        $response = $this->get(route('home'))->assertOk();
        $this->assertSame(array_diff_key(self::LINKS, ['facebook' => true]), $this->footerLinks($response->getContent()));

        $this->actingAs($admin, 'admin')->put(route('admin.storefront-branding.update'), $this->payload(['facebook' => '', 'linkedin' => '', 'instagram' => '']))->assertSessionHasNoErrors();

        auth('admin')->logout();
        $this->get(route('home'))->assertOk()->assertDontSee('aria-label="Follow us on social media"', false);
    }

    public function test_default_links_are_safe_and_linkedin_never_gets_an_invented_profile(): void
    {
        config([
            'storefront.social.facebook' => 'https://www.facebook.com/current-brand',
            'storefront.social.instagram' => 'https://www.instagram.com/current-brand/',
            'storefront.social.linkedin' => '',
        ]);
        $response = $this->get(route('home'))->assertOk();
        $this->assertSame([
            'facebook' => 'https://www.facebook.com/current-brand',
            'instagram' => 'https://www.instagram.com/current-brand/',
        ], $this->footerLinks($response->getContent()));

        StorefrontPageSetting::query()->create([
            'page_key' => FooterSocialLinksService::PAGE_KEY,
            'title' => 'Footer Social Links',
            'content' => ['facebook' => 'javascript:alert(1)', 'linkedin' => 'https://linkedin.com.evil.invalid/company/example', 'instagram' => '/wrong-host'],
        ]);
        \Illuminate\Support\Facades\Cache::flush(); // Isolated test cache.
        $this->get(route('home'))->assertOk()->assertDontSee('aria-label="Follow us on social media"', false);
    }

    public function test_unsafe_or_mismatched_urls_are_rejected_before_writing(): void
    {
        $this->actingAs($this->editor(), 'admin');
        foreach ([
            'javascript:alert(1)', 'https://evil.invalid', 'https://www.facebook.com.evil.invalid/',
            'https://evil.invalid@facebook.com/', 'https://facebook.com@evil.invalid/',
            'https://facebook.com:8080/test', '//facebook.com/test', '/profile', 'http://facebook.com/test',
            'https://facebook.com\\@evil.invalid', "https://www.facebook.com/test\nother",
        ] as $unsafe) {
            $this->put(route('admin.storefront-branding.update'), array_replace($this->payload(self::LINKS), [
                'footer_facebook_url' => $unsafe,
            ]))->assertSessionHasErrors('footer_facebook_url');
        }
        $this->put(route('admin.storefront-branding.update'), ['footer_linkedin_url' => self::LINKS['instagram']])->assertSessionHasErrors('footer_linkedin_url');
        $this->assertDatabaseMissing('storefront_page_settings', ['page_key' => FooterSocialLinksService::PAGE_KEY]);
    }

    public function test_validation_returns_to_branding_even_after_a_background_notification_poll(): void
    {
        $this->actingAs($this->editor(), 'admin')
            ->put(route('admin.storefront-branding.update'), $this->payload(self::LINKS))
            ->assertSessionHasNoErrors();

        $this->get(route('admin.notifications.feed'))->assertOk();
        $this->from(route('admin.notifications.feed'))
            ->put(route('admin.storefront-branding.update'), ['footer_linkedin_url' => 'https://example.invalid/not-linkedin'])
            ->assertRedirect(route('admin.storefront-branding.edit'))
            ->assertSessionHasErrors('footer_linkedin_url');
        $this->assertSame(self::LINKS, app(FooterSocialLinksService::class)->settings());
    }

    public function test_view_permission_does_not_allow_a_footer_link_change(): void
    {
        $role = DB::table('admin_roles')->where('slug', 'content_manager')->value('id');
        $permission = DB::table('admin_permissions')->where('key', 'storefront_branding.manage')->value('id');
        DB::table('admin_role_permissions')->where('role_id', $role)->where('permission_id', $permission)->update(['allowed' => false]);
        $viewer = User::factory()->create(['role' => 'content_manager', 'is_active' => true]);

        $this->actingAs($viewer, 'admin')->get(route('admin.storefront-branding.edit'))
            ->assertOk()->assertSee('Footer Social Links')
            ->assertSee('id="footer_linkedin_url"', false);
        $this->put(route('admin.storefront-branding.update'), $this->payload(self::LINKS))->assertForbidden();
        $this->assertDatabaseMissing('storefront_page_settings', ['page_key' => FooterSocialLinksService::PAGE_KEY]);
    }
}
