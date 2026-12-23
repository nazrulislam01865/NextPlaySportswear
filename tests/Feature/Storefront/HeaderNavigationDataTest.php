<?php

namespace Tests\Feature\Storefront;

use App\Models\Category;
use App\Models\Menu;
use App\Services\Catalog\NavigationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HeaderNavigationDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_header_projects_only_real_catalog_sections_and_uses_each_categorys_own_media(): void
    {
        $menu = $this->menu();
        $this->routeItem($menu, 'Home', 'home', 1);
        $this->routeItem($menu, 'Our collections', 'categories.index', 2);
        $this->routeItem($menu, 'Browse all', 'products.index', 3);
        $this->routeItem($menu, 'Get a quote', 'quote.request', 4);

        $sport = $this->category('qa-cycling', ['category_type' => 'sport', 'image_url' => '/media/cycling.png']);
        $this->category('qa-jerseys', ['parent_id' => $sport->id, 'thumbnail_url' => '/media/jerseys.png']);
        $this->category('qa-outerwear', ['banner_path' => 'category-images/winter.jpg']);
        $this->category('qa-coming', ['published_at' => now()->addDay()]);
        $this->category('qa-missing');
        $this->category('qa-withheld', ['is_visible_in_menu' => false]);
        $hidden = $this->category('qa-unlisted', ['is_visible_in_catalog' => false]);
        $orphan = $this->category('qa-hidden-child', ['parent_id' => $hidden->id, 'image_url' => '/media/hidden.jpg']);
        $menu->allItems()->create(['label' => 'Not for sale', 'link_type' => 'category', 'category_id' => $orphan->id,
            'is_active' => true, 'sort_order' => 0]);

        $service = app(NavigationService::class);
        $service->flushCache();
        $configured = $service->items('header-primary')->pluck('label');
        $this->assertTrue($configured->contains('Our collections'));
        $nav = $service->storefrontMenus()['header_navigation'];
        $this->assertFalse($nav->contains('label', 'Not for sale'));
        $this->assertSame(['Home', 'Shop by Sport', 'qa-missing', 'qa-outerwear', 'Browse all', 'Sale', 'Get a quote'], $nav->pluck('label')->all());
        $group = $nav->firstWhere('label', 'Shop by Sport');
        $this->assertSame('/categories#sports', $group->resolvedUrl());
        $sportItem = $group->childrenRecursive->sole();
        $this->assertSame('qa-cycling', $sportItem->category);
        $this->assertStringEndsWith('/media/cycling.png', $sportItem->image_url);
        $leaf = $sportItem->childrenRecursive->sole();
        $this->assertSame(route('categories.show', 'qa-jerseys'), $leaf->resolvedUrl());
        $this->assertStringEndsWith('/media/jerseys.png', $leaf->image_url);
        $this->assertStringEndsWith('/media/category-images/winter.jpg', $nav->firstWhere('label', 'qa-outerwear')->image_url);
        $this->assertNull($nav->firstWhere('label', 'qa-missing')->image_url);
        $this->assertSame($nav, $service->headerNavigation());
    }

    public function test_configured_links_do_not_require_invented_prototype_groups_or_an_image_per_link_query(): void
    {
        $menu = $this->menu();
        $root = $this->category('qa-root', ['image_url' => '/media/root.jpg']);
        $this->routeItem($menu, 'Home', 'home', 1);
        $menu->allItems()->create(['label' => 'Selected category', 'link_type' => 'category', 'category_id' => $root->id,
            'is_active' => true, 'sort_order' => 2]);
        $menu->allItems()->create(['label' => 'Care guide', 'link_type' => 'custom', 'url' => '/care-guide', 'target' => '_blank',
            'is_active' => true, 'sort_order' => 3]);

        $service = app(NavigationService::class);
        $service->flushCache();
        DB::enableQueryLog();
        $projected = $service->storefrontMenus()['header_navigation'];
        $queries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains(strtolower($q['query']), 'from "categories"'));
        $this->assertCount(1, $queries);
        $this->assertSame(['Home', 'Selected category', 'Care guide', 'Sale'], $projected->pluck('label')->all());
        $card = $projected->firstWhere('label', 'Selected category');
        $this->assertSame(route('categories.show', 'qa-root'), $card->resolvedUrl());
        $this->assertStringEndsWith('/media/root.jpg', $card->image_url);
        $custom = $projected->firstWhere('label', 'Care guide');
        $this->assertSame('_blank', $custom->target);
        $this->assertSame('/care-guide', $custom->resolvedUrl());
        $this->assertNull($custom->image_url);
        DB::flushQueryLog();
        $service->storefrontMenus();
        $this->assertCount(0, DB::getQueryLog());
    }

    public function test_refreshing_a_category_updates_the_menu_photo_without_leaking_the_previous_asset(): void
    {
        $category = $this->category('qa-refresh', ['thumbnail_url' => '/media/old.png']);
        $service = app(NavigationService::class);
        $this->assertStringEndsWith('/media/old.png', $service->headerNavigation()->firstWhere('category', 'qa-refresh')->image_url);
        $category->update(['thumbnail_url' => '/media/new.png']);
        $service->flushCache();
        $this->assertStringEndsWith('/media/new.png', $service->headerNavigation()->firstWhere('category', 'qa-refresh')->image_url);
        $category->update(['is_active' => false]);
        $service->flushCache();
        $this->assertFalse($service->headerNavigation()->contains('category', 'qa-refresh'));
    }

    public function test_a_projected_category_opens_its_real_storefront_page_and_a_draft_remains_unavailable(): void
    {
        $this->category('qa-click', ['menu_label' => 'Storefront Check']);
        $this->category('qa-draft', ['status' => 'draft', 'is_active' => false]);
        $nav = app(NavigationService::class)->headerNavigation();
        $visible = $nav->firstWhere('category', 'qa-click');
        $this->assertNotNull($visible);
        $this->get($visible->resolvedUrl())->assertOk()->assertSee('Storefront Check');
        $this->assertFalse($nav->contains('category', 'qa-draft'));
        $this->get(route('categories.show', 'qa-draft'))->assertNotFound();
    }

    public function test_exact_custom_sale_destination_is_displayed_once_without_losing_merchant_links(): void
    {
        $menu = $this->menu();
        $this->routeItem($menu, 'Products', 'products.index', 1);
        $shop = $menu->allItems()->create(['label' => 'Store offers', 'link_type' => 'custom', 'url' => '/sale',
            'target' => '_blank', 'is_active' => true, 'sort_order' => 2]);
        $menu->allItems()->create(['parent_id' => $shop->id, 'label' => 'Sale guide', 'link_type' => 'custom',
            'url' => '/offers-guide', 'is_active' => true]);
        foreach (['/sale?featured=1', '/sale-extras', 'https://example.org/sale'] as $index => $url) {
            $menu->allItems()->create(['label' => 'Offer '.$index, 'link_type' => 'custom', 'url' => $url,
                'is_active' => true, 'sort_order' => $index + 3]);
        }
        $service = app(NavigationService::class);
        $nav = $service->headerNavigation();
        $this->assertSame(['Products', 'Store offers', 'Offer 0', 'Offer 1', 'Offer 2'], $nav->pluck('label')->all());
        $sale = $nav->where('route_name', 'sale.index')->sole();
        $this->assertSame('_blank', $sale->target);
        $this->assertSame(route('sale.index'), $sale->resolvedUrl());
        $this->assertSame('/offers-guide', $sale->childrenRecursive->sole()->resolvedUrl());
        $this->assertSame(['/sale?featured=1', '/sale-extras', 'https://example.org/sale'],
            $nav->where('link_type', 'custom')->map(fn ($i) => $i->resolvedUrl())->values()->all());

        $this->routeItem($menu, 'Featured sale', 'sale.index', 9);
        $service->flushCache();
        $nav = $service->headerNavigation();
        $this->assertCount(5, $nav);
        $this->assertSame('Featured sale', $nav->get(1)->label);
        $this->assertSame('/offers-guide', $nav->get(1)->childrenRecursive->sole()->resolvedUrl());
    }

    private function menu(): Menu
    {
        return Menu::query()->create(['name' => 'Navigation', 'slug' => 'qa-navigation', 'location' => 'header-primary', 'is_active' => true]);
    }

    private function routeItem(Menu $menu, string $label, string $route, int $order): void
    {
        $menu->allItems()->create(['label' => $label, 'link_type' => 'route', 'route_name' => $route, 'sort_order' => $order, 'is_active' => true]);
    }

    private function category(string $slug, array $overrides = []): Category
    {
        return Category::query()->create(array_merge(['name' => $slug, 'slug' => $slug, 'description' => '', 'image_alt' => '',
            'image_url' => '', 'status' => 'active', 'is_active' => true, 'is_visible_in_menu' => true, 'is_visible_in_catalog' => true], $overrides));
    }
}
