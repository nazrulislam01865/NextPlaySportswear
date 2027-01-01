<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\HomepageSection;
use App\Models\Product;
use App\Models\User;
use App\Services\Storefront\HomepageSectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** A category rename in the admin must reach every homepage selection that points at it. */
final class CategoryRenameSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Cache::flush();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]), 'admin');
    }

    public function test_renamed_category_updates_find_your_game_and_shop_by_category_despite_stored_copies(): void
    {
        $sport = $this->category('basketball-2', 'Basketball', ['category_type' => 'sport', 'short_title' => 'Basketball']);
        $mosaic = $this->category('bags', 'Bags');
        $product = Product::query()->create([
            'category_id' => $sport->id,
            'name' => 'Team Training Bag',
            'slug' => 'team-training-bag',
            'sku' => 'TEST-RENAME-001',
            'status' => 'active',
            'base_price' => 12,
            'currency' => 'USD',
            'minimum_quantity' => 1,
            'is_active' => true,
        ]);
        $product->categories()->attach([
            $sport->id => ['is_primary' => true, 'is_featured' => false, 'sort_order' => 11],
            $mosaic->id => ['is_primary' => false, 'is_featured' => true, 'sort_order' => 29],
        ]);
        $assignments = DB::table('category_product')->where('product_id', $product->id)
            ->orderBy('category_id')->get()->all();

        // Older saves kept a hidden copy of the category name in these items.
        $this->saveSection('shop_by_sport', [['category_id' => $sport->id, 'title' => 'Basketball', 'label' => 'Shop hoops']]);
        $this->saveSection('categories', [['category_id' => $mosaic->id, 'title' => 'Bags', 'image_alt' => 'Bags']]);
        $sectionItems = HomepageSection::query()->whereIn('key', ['shop_by_sport', 'categories'])
            ->orderBy('key')->pluck('items', 'key')->all();
        // Seed the actual storefront cache, including the inherited sports listing.
        $warmHome = $this->get(route('home'))->assertOk()->assertSee('Basketball')->assertSee('Bags');
        $this->assertSame([$sport->id], array_column($warmHome->viewData('sports'), 'id'));
        $this->assertSame([$mosaic->id], array_column($warmHome->viewData('categories'), 'id'));
        $this->assertSame([$sport->id], array_column(
            $this->get(route('categories.index'))->assertOk()->viewData('explorer')['sports'], 'id'
        ));

        $this->renameCategory($sport, 'Hoops Gear');
        $this->renameCategory($mosaic, 'Team Bags');

        $home = $this->get(route('home'))->assertOk();
        $sports = $home->viewData('sports');
        $this->assertSame([$sport->id], array_column($sports, 'id'));
        $this->assertSame([$mosaic->id], array_column($home->viewData('categories'), 'id'));
        $this->assertSame('Hoops Gear', $sports[0]['display_title']);
        $this->assertSame('Shop hoops', $sports[0]['editor_label'], 'Editorial labels are not category copies.');
        $this->assertSame('Team Bags', $home->viewData('categories')[0]['display_title']);
        $this->assertSame('Team Bags', $home->viewData('categories')[0]['alt']);
        $home->assertSee('Hoops Gear')->assertSee('Team Bags');
        $explorer = $this->get(route('categories.index'))->assertOk()->viewData('explorer')['sports'];
        $this->assertSame([$sport->id], array_column($explorer, 'id'));
        $this->assertSame(['Hoops Gear'], array_column($explorer, 'title'));

        $this->assertEquals($assignments, DB::table('category_product')->where('product_id', $product->id)
            ->orderBy('category_id')->get()->all());
        $this->assertSame($sport->id, (int) $product->fresh()->category_id);
        $this->assertSame($sectionItems, HomepageSection::query()->whereIn('key', ['shop_by_sport', 'categories'])
            ->orderBy('key')->pluck('items', 'key')->all());

        $sport->refresh();
        $this->assertSame('Hoops Gear', $sport->short_title);
        $this->assertSame('Hoops Gear', $sport->image_alt);
    }

    public function test_customised_short_title_survives_a_rename(): void
    {
        $sport = $this->category('soccer-x', 'Soccer', ['category_type' => 'sport', 'short_title' => 'Football']);
        $this->saveSection('shop_by_sport', [['category_id' => $sport->id]], 'manual');
        $this->assertSame('Soccer', $this->get(route('home'))->assertOk()->viewData('sports')[0]['display_title']);
        $this->renameCategory($sport, 'Soccer Uniforms');
        $this->assertSame('Football', $sport->refresh()->short_title);
        $this->assertSame('Soccer Uniforms', $this->get(route('home'))->assertOk()->viewData('sports')[0]['display_title']);
    }

    public function test_kit_section_keeps_its_explicit_editable_title(): void
    {
        $bag = $this->category('bags', 'Bags');
        $this->saveSection('best_selling_gear', [['category_id' => $bag->id, 'title' => 'Custom Kit']], 'manual');
        $this->assertSame('Custom Kit', $this->get(route('home'))->assertOk()->viewData('kitCategories')[0]['display_title']);
        $this->renameCategory($bag, 'Team Bags');
        $this->assertSame('Custom Kit', $this->get(route('home'))->assertOk()->viewData('kitCategories')[0]['display_title']);
    }

    public function test_editor_names_saved_picks_that_are_hidden_and_keeps_them_out_of_the_picker(): void
    {
        $parent = $this->category('baseball', 'Baseball');
        $hidden = $this->category('baseball-coaches-gear', 'Baseball Coaches Gear', [
            'parent_id' => $parent->id, 'is_visible_in_catalog' => false,
        ]);
        $this->saveSection('shop_by_sport', [['category_id' => $hidden->id]], 'manual');

        $options = collect($this->get(route('admin.homepage.sections.edit', 'shop_by_sport'))->assertOk()->viewData('categoryOptions'));
        $row = $options->firstWhere('id', $hidden->id);
        $this->assertNotNull($row);
        $this->assertSame('Baseball Coaches Gear', $row['display_label']);
        $this->assertSame('Baseball › Baseball Coaches Gear', $row['path']);
        $this->assertFalse($row['selectable']);
        $this->assertTrue($options->firstWhere('id', $parent->id)['selectable']);
    }

    private function renameCategory(Category $category, string $name): void
    {
        $category->refresh();
        $this->put(route('admin.categories.update', $category), [
            'name' => $name,
            'slug' => $category->slug,
            'parent_id' => $category->parent_id,
            'category_type' => $category->category_type,
            'page_template' => 'product_grid',
            'status' => 'active',
            'cta_label' => 'View Category',
            'default_product_sort' => 'featured',
            'short_title' => $category->short_title,
            'image_alt' => $category->image_alt,
            'thumbnail_alt' => $category->thumbnail_alt,
            'is_visible_in_catalog' => '1',
            'is_visible_in_menu' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();
    }

    private function category(string $slug, string $name, array $overrides = []): Category
    {
        return Category::query()->create(array_replace([
            'name' => $name, 'slug' => $slug, 'status' => 'active', 'category_type' => 'standard',
            'description' => 'Published catalogue', 'image_url' => '/images/category-placeholder.svg',
            'image_alt' => $name, 'thumbnail_alt' => $name,
            'is_active' => true, 'is_visible_in_catalog' => true, 'is_visible_in_menu' => true,
        ], $overrides));
    }

    private function saveSection(string $key, array $rows, ?string $mode = null): void
    {
        HomepageSection::query()->updateOrCreate(['key' => $key], [
            'name' => $key, 'items' => $rows, 'settings' => $mode === null ? [] : ['selection_mode' => $mode],
            'is_active' => true, 'sort_order' => 30,
        ]);
        app(HomepageSectionService::class)->flushCache();
    }
}
