<?php

namespace Tests\Feature\Storefront;

use App\Models\Category;
use App\Models\Menu;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use App\Services\Catalog\NavigationService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SharedNavigationSnapshotTest extends TestCase
{
    // Use a fresh in-memory DB without RefreshDatabase's wrapping transaction
    // so we can assert the real outer commit, rollback and cross-request cache.
    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->configureStorefrontDefaultFixture();
    }

    private function category(string $slug, array $attributes = []): Category
    {
        return Category::create(array_merge([
            'name' => $slug, 'slug' => $slug, 'description' => '', 'image_url' => '', 'image_alt' => '',
            'status' => 'active', 'is_active' => true, 'is_visible_in_catalog' => true, 'is_visible_in_menu' => true,
        ], $attributes));
    }

    private function menu(): Menu
    {
        return Menu::create(['name' => 'Navigation', 'slug' => 'qa-nav', 'location' => 'header-primary', 'is_active' => true]);
    }

    /** A new request-scoped instance, but the same shared cache store. */
    private function fresh(): NavigationService
    {
        $this->app->forgetInstance(NavigationService::class);
        return app(NavigationService::class);
    }

    public function test_public_snapshot_is_reused_between_requests_and_expires_on_committed_menu_and_media_changes(): void
    {
        $menu = $this->menu();
        $item = $menu->allItems()->create(['label' => 'Departments', 'route_name' => 'categories.index', 'link_type' => 'route', 'is_active' => true]);
        $cat = $this->category('qa-shirt', ['thumbnail_url' => '/media/shirt.jpg']);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $first = $this->fresh()->storefrontMenus()['header_navigation'];
        $this->assertSame('Departments', $first->firstWhere('route_name', 'categories.index')->label);
        $this->assertStringEndsWith('/media/shirt.jpg', $first->firstWhere('category', 'qa-shirt')->image_url);
        $this->assertCount(4, DB::getQueryLog(), 'Cold cache: menus, items, category media and next publication boundary.');
        $this->travel(2)->days();
        DB::flushQueryLog();
        $warm = $this->fresh()->storefrontMenus()['header_navigation'];
        $this->assertCount(0, DB::getQueryLog());
        $this->assertEquals($first, $warm);

        $revision = Cache::get('catalog.navigation.v14.revision');
        DB::beginTransaction();
        $item->update(['label' => 'New departments']);
        $cat->update(['thumbnail_url' => '/media/new.jpg']);
        $this->assertSame($revision, Cache::get('catalog.navigation.v14.revision'));
        DB::rollBack();
        $this->assertSame($revision, Cache::get('catalog.navigation.v14.revision'));
        $this->assertSame('Departments', $this->fresh()->headerNavigation()->firstWhere('route_name', 'categories.index')->label);

        DB::transaction(function () use ($item, $cat) {
            $item->refresh()->update(['label' => 'Edited departments']);
            $cat->refresh()->update(['thumbnail_url' => '/media/edited.jpg']);
        });
        $this->assertNotSame($revision, Cache::get('catalog.navigation.v14.revision'));
        $changed = $this->fresh()->headerNavigation();
        $this->assertSame('Edited departments', $changed->firstWhere('route_name', 'categories.index')->label);
        $this->assertStringEndsWith('/media/edited.jpg', $changed->firstWhere('category', 'qa-shirt')->image_url);

        $cat->update(['is_visible_in_menu' => false]);
        $this->assertFalse($this->fresh()->headerNavigation()->contains('category', 'qa-shirt'));
        $item->delete();
        $this->assertFalse($this->fresh()->headerNavigation()->contains('route_name', 'categories.index'));
    }

    public function test_real_admin_bulk_import_and_unrelated_product_changes_handle_the_shared_snapshot(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $cat = $this->category('qa-fixture');
        $this->assertTrue($this->fresh()->headerNavigation()->contains('category', 'qa-fixture'));
        $this->actingAs($admin, 'admin');
        foreach (['hide_from_menu' => false, 'show_in_menu' => true] as $action => $visible) {
            $this->post(route('admin.categories.bulk'), ['category_ids' => [$cat->id], 'action' => $action])
                ->assertRedirect()->assertSessionHasNoErrors();
            $this->assertSame($visible, $this->fresh()->headerNavigation()->contains('category', 'qa-fixture'));
        }
        $file = UploadedFile::fake()->createWithContent('menu.csv', "name,slug,status,menu_label\nImported,imported,active,New collection\n");
        $this->post(route('admin.categories.import'), ['category_csv' => $file])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('New collection', $this->fresh()->headerNavigation()->firstWhere('category', 'imported')->label);

        $revision = Cache::get('catalog.navigation.v14.revision');
        $product = Product::create([
            'currency' => 'USD',
            'name' => 'New shirt', 'slug' => 'new-shirt', 'sku' => 'QA-MENU-ONE',
            'status' => 'active', 'is_active' => true, 'base_price' => 20,
        ]);
        $product->update(['base_price' => 35]);
        $this->assertSame($revision, Cache::get('catalog.navigation.v14.revision'));
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->fresh()->storefrontMenus();
        $this->assertCount(0, DB::getQueryLog(), 'Unrelated price and product edits must not invalidate public navigation.');
    }

    public function test_scheduled_publication_invalidates_without_an_admin_write_and_private_media_is_not_cached(): void
    {
        $this->freezeSecond();
        $this->category('launch', ['published_at' => now()->addMinute()]);
        $this->category('omit-expiring-image', ['thumbnail_url' => 'https://images.example.test/pic.jpg?X-Amz-Signature=test-signature-marker']);
        $this->category('omit-local-signature', ['thumbnail_url' => 'http://localhost/media/restricted.jpg?signature=local-test-marker']);
        $this->category('omit-credentials', ['thumbnail_url' => 'https://demo:example@images.example.test/pic.jpg']);
        $first = $this->fresh()->headerNavigation();
        $this->assertFalse($first->contains('category', 'launch'));
        $this->assertNull($first->firstWhere('category', 'omit-expiring-image')->image_url);
        $this->assertNull($first->firstWhere('category', 'omit-credentials')->image_url);
        $this->assertNull($first->firstWhere('category', 'omit-local-signature')->image_url);
        $this->assertStringNotContainsString('test-signature-marker', json_encode(Cache::get('catalog.navigation.v14.public-menus')));
        $this->travel(61)->seconds();
        $this->assertTrue($this->fresh()->headerNavigation()->contains('category', 'launch'));
    }

    public function test_outdated_build_cannot_be_used_after_invalidation_and_uncommitted_rows_are_never_shared(): void
    {
        $item = $this->category('public');
        $this->fresh()->headerNavigation();
        $old = Cache::get('catalog.navigation.v14.public-menus');
        $item->update(['is_active' => false]);
        Cache::forever('catalog.navigation.v14.public-menus', $old); // delayed writer finishing on the old revision
        $this->assertFalse($this->fresh()->headerNavigation()->contains('category', 'public'));

        Cache::forget('catalog.navigation.v14.public-menus');
        DB::beginTransaction();
        $this->category('uncommitted');
        $this->assertTrue($this->fresh()->headerNavigation()->contains('category', 'uncommitted'));
        $this->assertNull(Cache::get('catalog.navigation.v14.public-menus'));
        DB::rollBack();
        $this->assertFalse($this->fresh()->headerNavigation()->contains('category', 'uncommitted'));
    }
}
