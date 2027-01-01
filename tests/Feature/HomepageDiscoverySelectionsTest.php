<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\HomepageSection;
use App\Models\Product;
use App\Services\Storefront\HomepageSectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class HomepageDiscoverySelectionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Cache::flush();
    }

    public function test_legacy_and_manual_lists_respect_exact_order_real_category_media_and_visibility(): void
    {
        $basket = $this->category('basketball-uniforms', ['short_title' => 'City Hoops', 'thumbnail_path' => 'homepage/hoops-custom.webp']);
        $soccer = $this->category('soccer-uniforms', ['short_title' => 'City Football']);
        $baseball = $this->category('baseball-uniforms', ['short_title' => 'City Baseball']);
        $apparel = $this->category('apparel', ['thumbnail_path' => 'homepage/apparel-custom.webp']);
        $bags = $this->category('sports-bags');
        $hidden = $this->category('hidden-choice', ['is_visible_in_catalog' => false]);
        $unused = $this->category('accessories', ['is_featured' => true]);
        $this->saveSection('shop_by_sport', [
            ['category_id' => $baseball->id, 'label' => 'View Category'], ['category_id' => $hidden->id],
            ['category_id' => $soccer->id], ['category_id' => $basket->id],
        ]); // Existing installations did not have selection_mode.
        $this->saveSection('categories', [
            ['category_id' => $bags->id], ['category_id' => $apparel->id],
            ['category_id' => $hidden->id], ['category_id' => $bags->id],
        ], 'manual');

        $home = $this->get(route('home'))->assertOk();
        $sports = $home->viewData('sports');
        $categories = $home->viewData('categories');
        $this->assertSame([$baseball->id, $soccer->id, $basket->id], array_column($sports, 'id'));
        // Category-linked cards render the canonical category name; existing
        // custom short titles remain stored, not silently overwritten.
        $this->assertSame([$baseball->name, $soccer->name, $basket->name], array_column($sports, 'display_title'));
        $this->assertSame(['City Baseball', 'City Football', 'City Hoops'], [
            $baseball->refresh()->short_title, $soccer->refresh()->short_title, $basket->refresh()->short_title,
        ]);
        $this->assertStringContainsString('homepage/hoops-custom.webp', $sports[2]['presentation_image']);
        $this->assertSame('View Category', $sports[0]['editor_label']);
        $this->assertArrayNotHasKey('editor_label', $sports[1]);
        $this->assertSame([$bags->id, $apparel->id], array_column($categories, 'id'));
        $this->assertNotContains($unused->id, array_column($categories, 'id'));
        $this->assertStringContainsString('homepage/apparel-custom.webp', $categories[1]['presentation_image']);
        $this->assertStringEndsWith('eec8756a73d0.webp', $categories[0]['presentation_image']);
        $home->assertSee('homepage/apparel-custom.webp')->assertSee($baseball->name);
    }

    public function test_explicit_manual_empty_does_not_restore_defaults_or_hidden_picks(): void
    {
        $this->category('accessories', ['is_featured' => true]);
        $this->category('basketball-uniforms', ['category_type' => 'sport']);
        $hidden = $this->category('hidden-pick', ['status' => 'draft']);
        $this->saveSection('shop_by_sport', [], 'manual');
        $this->saveSection('categories', [['category_id' => $hidden->id]], 'manual');
        $this->saveSection('best_selling_gear', [], 'manual');

        $home = $this->get(route('home'))->assertOk();
        foreach (['sports', 'categories', 'kitCategories'] as $payload) {
            $this->assertSame([], $home->viewData($payload));
        }
    }

    public function test_cached_manual_cards_stop_rendering_when_category_is_unpublished(): void
    {
        $choice = $this->category('private-later', ['short_title' => 'Private Later']);
        $picks = [['category_id' => $choice->id]];
        $this->saveSection('shop_by_sport', $picks, 'manual');
        $this->saveSection('categories', $picks, 'manual');
        $warm = $this->get(route('home'))->assertOk();
        $this->assertSame([$choice->id], array_column($warm->viewData('sports'), 'id'));
        $this->assertSame([$choice->id], array_column($warm->viewData('categories'), 'id'));
        // Also covers schedules/imports that change visibility without a form cache flush.
        Category::query()->whereKey($choice->id)->update(['is_visible_in_catalog' => false]);
        $after = $this->get(route('home'))->assertOk();
        $this->assertSame([], $after->viewData('sports'));
        $this->assertSame([], $after->viewData('categories'));
    }

    public function test_automatic_mode_uses_reference_slots_then_featured_catalog_without_using_dormant_picks(): void
    {
        $curated = $this->category('sports-uniforms', ['thumbnail_path' => 'homepage/catalog-thumb.webp']);
        $fallback = $this->category('local-training', ['is_featured' => true, 'thumbnail_path' => 'homepage/training-custom.webp']);
        $unused = $this->category('retained-manual-choice');
        $sport = $this->category('baseball-uniforms', ['category_type' => 'sport']);
        $rows = [['category_id' => $unused->id]];
        $this->saveSection('categories', $rows, 'automatic');
        $this->saveSection('shop_by_sport', $rows, 'automatic');

        $home = $this->get(route('home'))->assertOk();
        $categories = $home->viewData('categories');
        $this->assertSame([$curated->id, $fallback->id], array_column($categories, 'id'));
        $this->assertStringEndsWith('591dfcfbdcc6.webp', $categories[0]['presentation_image']);
        $this->assertStringEndsWith('homepage/training-custom.webp', $categories[1]['presentation_image']);
        $this->assertSame([$sport->id], array_column($home->viewData('sports'), 'id'));
        $this->assertSame($sport->name, $home->viewData('sports')[0]['display_title']);
    }

    public function test_manual_seven_eight_and_nine_tiles_display_actual_categories_in_saved_order(): void
    {
        $ids = [];
        foreach (range(1, 10) as $index) {
            $ids[] = $this->category('real-category-'.$index, ['thumbnail_url' => '/images/category-'.$index.'.webp'])->id;
        }
        foreach ([7, 8, 9] as $count) {
            $selected = array_reverse(array_slice($ids, 0, $count));
            $this->saveSection('categories', array_map(fn ($id) => ['category_id' => $id], $selected), 'manual');
            $response = $this->get(route('home'))->assertOk();
            $this->assertSame($selected, array_column($response->viewData('categories'), 'id'));
            $html = $response->getContent();
            $this->assertStringContainsString('np-discovery__categories--'.$count, $html);
            $this->assertSame($count, substr_count($html, 'class="np-discovery__category"'));
            $this->assertStringNotContainsString('/images/category-10.webp', $html);
        }
    }

    public function test_automatic_preserves_seven_editorial_slots_and_appends_at_most_two_real_featured_categories(): void
    {
        $slugs = ['sports-uniforms', 'performance-apparel', 'headwear', 'accessories', 'bags', 'drinkware', 'fan-event-gear'];
        $slots = [];
        foreach (array_reverse($slugs) as $slug) {
            $slots[$slug] = $this->category($slug, ['is_featured' => true])->id;
        }
        $third = $this->category('extra-third', ['is_featured' => true, 'sort_order' => 30]);
        $second = $this->category('extra-second', ['is_featured' => true, 'sort_order' => 20]);
        $first = $this->category('extra-first', ['is_featured' => true, 'sort_order' => 10]);
        $hidden = $this->category('extra-hidden', ['is_featured' => true, 'is_visible_in_catalog' => false, 'sort_order' => 1]);
        $this->category('extra-unfeatured', ['is_featured' => false, 'sort_order' => 2]);
        $this->saveSection('categories', [], 'automatic');

        $response = $this->get(route('home'))->assertOk();
        $expected = array_merge(array_map(fn ($slug) => $slots[$slug], $slugs), [$first->id, $second->id]);
        $this->assertSame($expected, array_column($response->viewData('categories'), 'id'));
        $this->assertSame(9, count($response->viewData('categories')));
        $this->assertNotContains($hidden->id, array_column($response->viewData('categories'), 'id'));
        $this->assertNotContains($third->id, array_column($response->viewData('categories'), 'id'));
        $response->assertSee('np-discovery__categories--9', false);
    }

    public function test_manual_sports_are_not_truncated_to_three_thirty_two_or_forty_eight(): void
    {
        $created = [];
        foreach (range(1, 52) as $index) {
            $created[] = $this->category('sport-choice-'.$index, ['category_type' => 'sport'])->id;
        }
        $hidden = $this->category('hidden-sport', ['category_type' => 'sport', 'is_visible_in_catalog' => false]);
        $unused = $this->category('unselected-sport', ['category_type' => 'sport']);
        $selected = array_reverse($created);
        $picks = $selected;
        array_splice($picks, 10, 0, [$hidden->id, 9999999, $selected[5]]);
        $this->saveSection('shop_by_sport', array_map(fn ($id) => ['category_id' => $id], $picks), 'manual');

        $home = $this->get(route('home'))->assertOk();
        $sports = $home->viewData('sports');
        $this->assertSame($selected, array_column($sports, 'id'));
        $this->assertNotContains($unused->id, array_column($sports, 'id'));
        $this->assertSame(52, substr_count($home->getContent(), 'class="np-discovery__sport"'));
        $this->assertSame(route('home.category-preview', ['slug'=>'sport-choice-1', 'view'=>'sport']), $sports[51]['sport_preview_url']);
        $this->assertArrayNotHasKey('children', $sports[51]);
        $this->assertArrayNotHasKey('children', $sports[0]);
    }

    public function test_automatic_sports_include_every_actual_root_and_keep_the_reference_rank_first(): void
    {
        $chosen = [];
        foreach (range(1, 35) as $index) {
            $chosen[] = $this->category('sport-auto-'.$index, ['category_type' => 'sport', 'sort_order' => $index])->id;
        }
        $basket = $this->category('basketball-uniforms', ['category_type' => 'sport', 'sort_order' => 100]);
        $unused = $this->category('unrelated-category', ['category_type' => 'collection']);
        $hidden = $this->category('hidden-auto-sport', ['category_type' => 'sport', 'is_active' => false]);
        $this->saveSection('shop_by_sport', [['category_id' => $unused->id]], 'automatic');
        $home = $this->get(route('home'))->assertOk();
        $ids = array_column($home->viewData('sports'), 'id');
        $this->assertSame(array_merge([$basket->id], $chosen), $ids);
        $this->assertNotContains($hidden->id, $ids);
        $this->assertNotContains($unused->id, $ids);
    }

    public function test_sport_preview_only_returns_reachable_stocked_children_on_demand(): void
    {
        $sport = $this->category('late-listed-sport', ['category_type' => 'sport']);
        $child = $this->category('real-sport-child', ['parent_id' => $sport->id, 'thumbnail_url'=>'/images/late-sport-child.webp']);
        $empty = $this->category('empty-sport-child', ['parent_id' => $sport->id]);
        $hidden = $this->category('hidden-sport-child', ['parent_id' => $sport->id, 'is_visible_in_catalog' => false]);
        $outside = $this->category('unrelated-child');
        foreach ([$child, $hidden, $outside] as $category) {
            Product::query()->create(['name' => $category->slug.' product', 'slug' => $category->slug.'-product',
                'sku' => strtoupper($category->slug), 'currency' => 'USD', 'base_price' => 25, 'status' => 'active',
                'is_active' => true, 'minimum_quantity' => 1, 'published_at' => now()->subMinute(),
                'category_id' => $category->id]);
        }
        $this->saveSection('shop_by_sport', [['category_id' => $sport->id]], 'manual');
        $home = $this->get(route('home'))->assertOk();
        $record = $home->viewData('sports')[0];
        $this->assertSame(1, $record['product_count']);
        $this->assertArrayNotHasKey('children', $record);
        $this->getJson($record['sport_preview_url'])->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(1, 'items')->assertJsonPath('items.0.url', route('categories.show',$child->slug))
            ->assertJsonPath('items.0.image','/images/late-sport-child.webp')
            ->assertJsonPath('items.0.product_count',1);
        $this->getJson(route('home.category-preview', ['slug' => $empty->slug, 'view' => 'sport']))->assertOk()->assertJsonCount(0,'items');
        $this->getJson(route('home.category-preview', ['slug' => $hidden->slug, 'view' => 'sport']))->assertNotFound();
        // Existing product-preview callers retain their original response contract.
        $this->getJson(route('home.category-preview', ['slug' => $child->slug]))->assertOk()->assertJsonCount(1,'items')
            ->assertJsonPath('items.0.title', $child->slug.' product');
    }

    public function test_kit_editorial_overrides_and_campaign_category_picks_are_applied_without_changing_other_sections(): void
    {
        $bag = $this->category('bags');
        $alternate = $this->category('merch-promo');
        $hidden = $this->category('hidden-promo', ['is_active' => false]);
        $this->category('drinkware');
        $this->saveSection('best_selling_gear', [[
            'category_id' => $bag->id, 'title' => 'Custom Kit', 'image_path' => 'homepage/kit-upload.webp',
            'image_alt' => 'Our kit', 'description' => 'For the squad', 'url' => '/bulk-quote',
        ]], 'manual');
        $this->saveSection('season_campaign', [
            ['category_id' => $alternate->id], ['category_id' => $hidden->id],
        ]);
        $home = $this->get(route('home'))->assertOk();
        $kit = $home->viewData('kitCategories')[0];
        $this->assertSame('Custom Kit', $kit['display_title']);
        $this->assertSame('Our kit', $kit['alt']);
        $this->assertSame('For the squad', $kit['description']);
        $this->assertSame('/bulk-quote', $kit['url']);
        $this->assertNull($kit['preview_url']);
        $this->assertStringEndsWith('homepage/kit-upload.webp', $kit['presentation_image']);
        $this->assertSame($alternate->id, $home->viewData('campaignCards')['drinkware']['id']);
        $this->assertNull($home->viewData('campaignCards')['bags']);
    }

    private function category(string $slug, array $overrides = []): Category
    {
        return Category::query()->create(array_replace([
            'name' => ucfirst($slug), 'slug' => $slug, 'status' => 'active', 'category_type' => 'standard',
            'description' => 'Published catalogue', 'image_url' => '/images/category-placeholder.svg', 'image_alt' => $slug,
            'is_active' => true, 'is_visible_in_catalog' => true,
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
