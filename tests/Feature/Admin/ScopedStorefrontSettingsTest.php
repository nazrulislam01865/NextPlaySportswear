<?php

namespace Tests\Feature\Admin;

use App\Models\StorefrontPageSetting;
use App\Models\User;
use App\Services\Storefront\HeaderTopbarService;
use App\Support\AdminRbac;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ScopedStorefrontSettingsTest extends TestCase
{
    // Use real outer commits; the project guard enforces an isolated SQLite :memory: DB.
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
    }

    protected function usesLegacyUsdStorefrontFixture(): bool { return false; }

    public function test_an_actual_section_form_updates_its_storefront_content_without_losing_sibling_or_older_settings(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin, 'admin');
        StorefrontPageSetting::create([
            'page_key' => HeaderTopbarService::PAGE_KEY,
            'content' => ['previous_version_only' => ['retain'], 'footer_copyright' => 'My existing footer',
                'whatsapp_enabled' => false, 'account_title' => 'My team account'],
        ]);
        $this->get(route('home'))->assertOk(); // warm the storefront cache
        $page = $this->get(route('admin.header-topbar-settings.edit'))->assertOk();
        $dom = new DOMDocument();
        $dom->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xp = new DOMXPath($dom);
        $inputs = $xp->query('//form[.//input[@name="section" and @value="topbar"]]//input[@name]');
        $fields = [];
        foreach ($inputs as $input) {
            if ($input->getAttribute('type') !== 'checkbox' || $input->hasAttribute('checked')) {
                $fields[$input->getAttribute('name')] = $input->getAttribute('value');
            }
        }
        $this->assertArrayHasKey('announcement_text', $fields);
        $this->assertArrayNotHasKey('follow_label', $fields);
        $fields['announcement_text'] = 'New fully editable announcement';
        // Even an over-posted recognized key must not leak across section boundaries.
        $fields['footer_copyright'] = 'Wrong form';
        $this->put(route('admin.header-topbar-settings.update'), $fields)
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.header-topbar-settings.edit'));
        $this->get(route('home'))->assertOk()->assertSee('New fully editable announcement')->assertSee('My existing footer');
        $this->get(route('admin.header-topbar-settings.edit'))->assertOk()->assertSee('New fully editable announcement');
        $saved = StorefrontPageSetting::where('page_key', HeaderTopbarService::PAGE_KEY)->firstOrFail()->content;
        $this->assertSame(['retain'], $saved['previous_version_only']);
        $this->assertSame('My team account', $saved['account_title']);
        $this->assertFalse($saved['whatsapp_enabled']);
    }

    public function test_section_names_are_checked_and_footer_routes_enforce_existing_permissions(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin, 'admin')->put(route('admin.header-topbar-settings.update'),
            ['section' => 'not-a-section', 'announcement_text' => 'Wrong'])->assertSessionHasErrors('section');
        $this->assertDatabaseMissing('storefront_page_settings', ['page_key' => HeaderTopbarService::PAGE_KEY]);
        $this->assertSame('header_topbar.view', AdminRbac::permissionForRoute('admin.footer-settings.edit', request()));
        $this->assertSame('header_topbar.manage', AdminRbac::permissionForRoute('admin.footer-settings.update', request()));
        $staff = User::factory()->create(['role'=>'support_agent', 'is_active'=>true]);
        $this->actingAs($staff, 'admin')->put(route('admin.footer-settings.update'), ['section'=>'brand'])->assertForbidden();
    }

    public function test_a_rolled_back_section_save_does_not_publish_or_evict_the_committed_settings(): void
    {
        $service = app(HeaderTopbarService::class);
        $service->mergeSettings(['announcement_text' => 'Before'], null);
        $this->assertSame('Before', $service->settings()['announcement_text']);
        $generation = Cache::get(HeaderTopbarService::GENERATION_KEY);
        $key = HeaderTopbarService::CACHE_KEY.'.saved.'.$generation;
        DB::beginTransaction();
        try {
            $service->mergeSettings(['announcement_text' => 'Temporary'], null);
            $this->assertSame('Temporary', $service->settings()['announcement_text']);
            $this->assertSame('Before', Cache::get($key)['announcement_text']);
        } finally {
            DB::rollBack();
        }
        $this->assertSame('Before', $service->settings()['announcement_text']);
        $this->assertSame('Before', Cache::get($key)['announcement_text']);
        $this->assertSame($generation, Cache::get(HeaderTopbarService::GENERATION_KEY));
    }

    public function test_delayed_reader_cannot_republish_old_header_settings_under_the_new_generation(): void
    {
        $service = app(HeaderTopbarService::class);
        $service->mergeSettings(['announcement_text' => 'Before'], null);
        $this->assertSame('Before', $service->settings()['announcement_text']);
        $previous = Cache::get(HeaderTopbarService::GENERATION_KEY);
        $oldKey = HeaderTopbarService::CACHE_KEY.'.saved.'.$previous;
        Cache::memo()->forget($oldKey);

        // The DB has returned a reader's old result, but its cache callback has not
        // finished. Let the writer commit precisely at this point before the
        // reader publishes. No threads or wall-clock assumptions are needed.
        $writerCommitted = false;
        DB::listen(function ($query) use ($service, &$writerCommitted): void {
            if (! $writerCommitted && str_contains($query->sql, 'select "content" from "storefront_page_settings"')) {
                $writerCommitted = true;
                $service->mergeSettings(['announcement_text' => 'After'], null);
            }
        });
        $this->assertSame('Before', $service->settings()['announcement_text']);
        $this->assertTrue($writerCommitted);
        $next = Cache::get(HeaderTopbarService::GENERATION_KEY);
        $this->assertNotSame($previous, $next);
        $this->assertSame('Before', Cache::get($oldKey)['announcement_text']);
        $this->assertSame('After', $service->settings()['announcement_text']);

        // Eviction cannot resurrect either old payload. Forget through the scoped memo
        // too, which simulates the next request observing the evicted pointer.
        Cache::memo()->forget(HeaderTopbarService::GENERATION_KEY);
        $this->assertSame('After', $service->settings()['announcement_text']);
        $reinitialised = Cache::get(HeaderTopbarService::GENERATION_KEY);
        $this->assertNotSame($previous, $reinitialised);
        $this->assertNotSame($next, $reinitialised);
    }
}
