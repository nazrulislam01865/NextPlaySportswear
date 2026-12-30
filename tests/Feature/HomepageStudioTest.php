<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\HomepageSection;
use App\Models\Product;
use App\Services\Storefront\HomepageSectionService;
use App\Support\HomepageSectionRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

final class HomepageStudioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Cache::flush();
    }

    public function test_home_preserves_protected_banners_then_renders_editable_slots_in_design_order(): void
    {
        $this->category('accessories');
        $this->get(route('home'))->assertOk()->assertSeeInOrder([
            'Find your game.', 'Shop by category.', 'Your next gear.', 'home-campaign-title',
            'From design to game day.', 'home-team-title', 'Complete your kit.', 'More than just sportswear.',
            'Good to know.', 'Shipping &amp; Delivery', 'Stay in the game.',
        ], false);
    }

    public function test_gear_uses_real_disjoint_pages_and_filters_featured_and_unpublished(): void
    {
        foreach (range(1, 23) as $i) $this->product("Featured item {$i}", "featured-{$i}", true);
        $this->product('Ordinary item', 'ordinary', false);
        $this->product('Unpublished item', 'private', true, false);
        $first = $this->getJson(route('home.gear',['gear'=>'featured']))->assertOk()->assertJsonPath('nextPage',2)->json('html');
        $next = $this->getJson(route('home.gear',['gear'=>'featured','gear_page'=>2]))->assertOk()->assertJsonPath('nextPage',null)->json('html');
        $this->assertSame(8,substr_count($first,'data-product-card '));
        $this->assertSame(15,substr_count($next,'data-product-card '));
        $this->assertStringNotContainsString('Ordinary item', $first.$next);
        $this->assertStringNotContainsString('Unpublished item', $first.$next);
        $this->getJson(route('home.gear',['gear'=>'invalid']))->assertUnprocessable();
        $this->getJson(route('home.gear',['gear'=>'latest','gear_page'=>1000000]))->assertUnprocessable();
    }

    public function test_disabled_gear_cannot_be_read_and_legacy_admin_copy_and_links_are_preserved(): void
    {
        $default = HomepageSectionRegistry::definition('faq');
        $settings = $default['settings'];
        $settings['quick_help_cards'] = array_slice($settings['quick_help_cards'], 0, 4);
        $settings['quick_help_cards'][0]['title'] = 'Merchant fit guide';
        HomepageSection::query()->create(['key'=>'faq','name'=>'FAQ','title'=>'Merchant FAQ','settings'=>$settings,'is_active'=>true,'sort_order'=>1]);
        HomepageSection::query()->create(['key'=>'featured_products','name'=>'Featured','is_active'=>false,'sort_order'=>3]);
        app(HomepageSectionService::class)->flushCache();
        $this->getJson(route('home.gear',['gear'=>'featured']))->assertNotFound();
        $this->get(route('home'))->assertOk()->assertSee('Merchant FAQ')->assertSee('Merchant fit guide')->assertSee('Shipping & Delivery');
    }

    public function test_preview_resolves_only_real_reachable_categories_and_published_products(): void
    {
        $active = $this->category('bags');
        $this->category('private-cat', false);
        $this->product('Visible bag','visible-bag')->forceFill(['category_id'=>$active->id])->save();
        $this->product('Unreleased bag','unreleased',false,false)->forceFill(['category_id'=>$active->id])->save();
        $this->getJson(route('home.category-preview','bags'))->assertOk()->assertJsonCount(1,'items')->assertJsonPath('items.0.title','Visible bag');
        $this->getJson(route('home.category-preview','private-cat'))->assertNotFound();
    }

    public function test_homepage_browsing_does_not_consume_the_newsletter_write_limit(): void
    {
        $this->category('bags');
        foreach (range(1, 4) as $index) {
            $this->getJson(route('home.gear', ['gear' => 'featured']))->assertOk();
            $this->getJson(route('home.category-preview', 'bags'))->assertOk();
        }

        foreach (range(1, 6) as $index) {
            $this->postJson(route('newsletter.store'), [
                'email' => "homepage-throttle-{$index}@example.test",
                'source' => 'homepage-before-footer',
            ])->assertCreated();
        }
        $this->postJson(route('newsletter.store'), [
            'email' => 'homepage-throttle-blocked@example.test',
            'source' => 'homepage-before-footer',
        ])->assertStatus(429);
        $this->assertDatabaseCount('newsletter_subscribers', 6);
        $this->getJson(route('home.gear', ['gear' => 'latest']))->assertOk();
        $this->getJson(route('home.category-preview', 'bags'))->assertOk();
    }

    private function category(string $slug, bool $active = true): Category
    {
        return Category::query()->create(['name'=>ucfirst($slug), 'slug'=>$slug, 'is_active'=>$active,
            'status'=>$active ? 'active' : 'draft', 'is_visible_in_catalog'=>$active,
            'description'=>'Catalog category', 'image_url'=>'/images/category-placeholder.svg', 'image_alt'=>'Category']);
    }

    private function product(string $name, string $slug, bool $featured = false, bool $active = true): Product
    {
        return Product::query()->create(['name'=>$name, 'slug'=>$slug,'sku'=>strtoupper($slug),
            'currency'=>'GBP','base_price'=>25,'status'=>$active?'active':'draft','is_active'=>$active,'is_featured'=>$featured,
            'minimum_quantity'=>1, 'published_at'=>now()->subMinute()]);
    }
}
