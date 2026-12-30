<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Services\Catalog\CategoryTreeService;
use Database\Seeders\CatalogNavigationSeeder;
use Database\Seeders\CategorySeeder;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontCategoryTest extends TestCase
{
    use RefreshDatabase;

    // The current demo catalogue is authored in GBP, matching the actual master default.
    protected function usesLegacyUsdStorefrontFixture(): bool { return false; }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([
            CategorySeeder::class,
            ProductSeeder::class,
            CatalogNavigationSeeder::class,
        ]);
    }

    public function test_category_index_is_database_driven(): void
    {
        $this->get(route('categories.index'))
            ->assertOk()
            ->assertSee('Browse categories')
            ->assertSee('Shop by product')
            ->assertSee('Custom Team Uniforms')
            ->assertDontSee('Quick navigation')
            ->assertDontSee('Choose a main category to browse its subcategories and product categories.')
            ->assertDontSee('All product groups')
            ->assertDontSee('Select a main category above to see its subcategories and product categories, or view every group below.')
            ->assertDontSee('Category Shopping Questions')
            ->assertSee('Need help finding the right kit?')
            ->assertSee('action="'.route('products.index').'"', false)
            ->assertSee('name="q"', false)
            ->assertSee('href="'.route('categories.index',['view'=>'directory']).'"', false)
            ->assertSee('id="category-directory"', false)
            ->assertSee(route('quote.request'), false)
            ->assertSee(route('categories.directory', 'team-uniforms'), false);
    }

    public function test_category_index_hides_zero_product_branches(): void
    {
        $parent = Category::query()->where('slug', 'team-uniforms')->firstOrFail();

        Category::query()->create([
            'parent_id' => $parent->id,
            'name' => 'Empty Storefront Category',
            'slug' => 'empty-storefront-category',
            'image_url' => '/images/category-placeholder.svg',
            'image_alt' => 'Category placeholder',
            'display_type' => 'collection',
            'category_type' => 'standard',
            'page_template' => 'product_grid',
            'status' => 'active',
            'description' => 'This category intentionally has no products.',
            'is_active' => true,
            'is_visible_in_catalog' => true,
            'is_visible_in_menu' => true,
            'sort_order' => 999,
        ]);

        Category::query()->create([
            'name' => 'Empty Root Category',
            'slug' => 'empty-root-category',
            'image_url' => '/images/category-placeholder.svg',
            'image_alt' => 'Category placeholder',
            'display_type' => 'collection',
            'category_type' => 'standard',
            'page_template' => 'product_grid',
            'status' => 'active',
            'description' => 'This root intentionally has no products or subcategories.',
            'is_active' => true,
            'is_visible_in_catalog' => true,
            'is_visible_in_menu' => true,
            'sort_order' => 999,
        ]);

        app(CategoryTreeService::class)->flushCache();

        $this->get(route('categories.index'))
            ->assertOk()
            ->assertViewHas('explorer', function (array $explorer): bool {
                $products = collect($explorer['products']);

                return ! $products->contains('title', 'Empty Root Category')
                    && ! $products->pluck('terms')->flatten(1)->contains('title', 'Empty Storefront Category');
            });
    }

    public function test_category_index_summarizes_real_product_branches_in_catalog_order(): void
    {
        $overview = $this->get(route('categories.index'))
            ->assertOk()
            ->assertViewHas('explorer', fn (array $explorer): bool =>
                array_column($explorer['products'], 'title') === [
                    'Custom Team Uniforms', 'Custom Jerseys', 'Apparel', 'Accessories',
                ]
                && $explorer['products'][0]['terms'] === [
                    ['title' => 'Baseball Uniforms', 'url' => route('categories.show', 'baseball-uniforms')],
                    ['title' => 'Soccer Kits', 'url' => route('categories.show', 'soccer-kits')],
                ]
                && $explorer['products'][0]['category_count'] === 2
                && $explorer['products'][1]['category_count'] === 2
            )
            ->assertSee('Football Jerseys')
            ->assertSee('Basketball Jerseys')
            ->assertSee('<a href="'.route('categories.show', 'baseball-uniforms').'">Baseball Uniforms</a>', false);
        $directory=$this->get(route('categories.index',['view'=>'directory']))->assertOk()->assertViewIs('storefront.categories.az-directory')->viewData('explorer');
        self::assertSame($overview->viewData('explorer')['directory_count'],$directory['selected_count']);
        self::assertSame($directory['selected_count'],collect($directory['groups'])->sum(fn ($group)=>count($group['entries'])));
    }

    public function test_category_index_uses_visible_stocked_sport_children_and_category_counts(): void
    {
        $sport = Category::query()->where('slug', 'basketball')->firstOrFail();
        $product = Product::query()->where('sku', 'NPS-JER-PRO-001')->firstOrFail();
        $child = $sport->children()->create([
            'name' => 'Basketball Match Jerseys',
            'short_title' => 'Match Jerseys',
            'slug' => 'basketball-match-jerseys',
            'description' => 'Test basketball category.',
            'image_url' => '/images/category-placeholder.svg',
            'image_alt' => 'Category placeholder',
            'status' => 'active',
            'is_active' => true,
            'is_visible_in_catalog' => true,
        ]);
        $hidden = $sport->children()->create([
            'name' => 'Hidden Basketball Branch',
            'slug' => 'hidden-basketball-branch',
            'description' => 'Test basketball category.',
            'image_url' => '/images/category-placeholder.svg',
            'image_alt' => 'Category placeholder',
            'status' => 'active',
            'is_active' => true,
            'is_visible_in_catalog' => false,
        ]);
        $product->categories()->attach([$child->id, $hidden->id]);
        Product::query()->where('slug', 'custom-embroidered-cap')->firstOrFail()
            ->categories()->attach($child->id);
        app(CategoryTreeService::class)->flushCache();

        $expected = array_column($this->get(route('home'))->assertOk()->viewData('sports'), 'id');
        $this->get(route('categories.index'))
            ->assertOk()
            ->assertViewHas('explorer', function (array $explorer) use ($expected, $sport, $child): bool {
                $basketball = collect($explorer['sports'])->firstWhere('id', $sport->id);
                return array_column($explorer['sports'], 'id') === $expected
                    && ($basketball['category_count'] ?? null) === 1
                    && $basketball['children'] === [[
                        'title' => 'Match Jerseys',
                        'url' => route('categories.show', $child->slug),
                    ]];
            })
            ->assertSee('Shop by sport')
            ->assertSee(route('categories.show', $child->slug), false)
            ->assertDontSee('aria-label="Browse Basketball Match Jerseys categories"', false)
            ->assertDontSee('Hidden Basketball Branch');
    }

    public function test_sport_directory_and_index_include_all_visible_stocked_descendants(): void
    {
        $sport = Category::query()->where('slug', 'basketball')->firstOrFail();
        $product = Product::query()->where('sku', 'NPS-JER-PRO-001')->firstOrFail();
        $group = $sport->children()->create([
            'name' => 'Match uniforms',
            'slug' => 'basketball-match-uniforms',
            'description' => 'Match uniforms for basketball.',
            'image_url' => '/images/category-placeholder.svg',
            'image_alt' => 'Match uniforms',
            'status' => 'active',
            'is_active' => true,
            'is_visible_in_catalog' => true,
        ]);
        $names = ['Shorts', 'Jerseys', 'Full Kits', 'Reversible Shorts', 'Warmups', 'Reversible Jerseys'];
        foreach ($names as $sort => $name) {
            $child = $group->children()->create([
                'name' => 'Basketball '.$name,
                'slug' => 'basketball-directory-'.str($name)->slug(),
                'description' => 'Basketball '.$name,
                'image_url' => '/images/category-placeholder.svg',
                'image_alt' => $name,
                'status' => 'active',
                'is_active' => true,
                'is_visible_in_catalog' => true,
                'sort_order' => $sort,
            ]);
            $product->categories()->attach($child->id);
        }
        app(CategoryTreeService::class)->flushCache();

        $url = route('categories.directory', $sport->slug);
        $last = route('categories.show', 'basketball-directory-reversible-jerseys');

        $this->get(route('categories.index'))
            ->assertOk()
            ->assertSee($url, false)
            ->assertSee($last, false)
            ->assertViewHas('explorer', fn (array $explorer): bool => count(collect($explorer['sports'])->firstWhere('id', $sport->id)['children'] ?? []) === 6);

        $this->get($url)
            ->assertOk()
            ->assertViewIs('storefront.categories.directory')
            ->assertViewHas('explorer', fn (array $explorer): bool =>
                $explorer['selected_count'] === 6
                && $explorer['groups'][0]['title'] === 'Match uniforms'
                && $explorer['groups'][0]['url'] === route('categories.directory', $group->slug)
                && $explorer['groups'][0]['entries'][5]['url'] === $last
                && $explorer['groups'][0]['entries'][5]['product_count'] === 1
            )
            ->assertSee('6 categories')
            ->assertSee('View products')
            ->assertSee('class="np-catalog-sort" data-storefront-selects', false)
            ->assertSee('css/nextplay-select-ui.css', false)
            ->assertSee('js/bulk-quote-selects.js', false)
            ->assertSee('Recommended order')
            ->assertSee($last, false);

        $this->get(route('categories.directory', ['slug' => $sport->slug, 'order' => 'name-asc']))
            ->assertOk()
            ->assertViewHas('explorer', fn (array $explorer): bool =>
                $explorer['groups'][0]['entries'][0]['title'] === 'Basketball Full Kits'
            );

        $this->get($last)
            ->assertOk()
            ->assertViewIs('storefront.categories.show')
            ->assertSee($product->name);
    }

    public function test_product_directory_keeps_the_existing_product_listing_available(): void
    {
        $this->get(route('categories.directory', 'team-uniforms'))
            ->assertOk()
            ->assertViewIs('storefront.categories.directory')
            ->assertSee('2 categories')
            ->assertSee(route('categories.show', 'team-uniforms'), false)
            ->assertSee(route('categories.show', 'baseball-uniforms'), false)
            ->assertSee(route('categories.show', 'soccer-kits'), false);
    }

    public function test_parent_category_aggregates_products_from_reachable_descendants(): void
    {
        $this->get(route('categories.show', 'team-uniforms'))
            ->assertOk()
            ->assertSee('Baseball Uniform Set for Teams')
            ->assertSee('Sublimated Soccer Kit')
            ->assertDontSee('Custom Team Hoodie');
    }

    public function test_category_page_exposes_only_admin_enabled_facets(): void
    {
        $this->get(route('categories.show', 'custom-jerseys'))
            ->assertOk()
            ->assertSee('Color Family')
            ->assertSee('Product Size')
            ->assertSee('Production Time')
            ->assertSee('Free Setup');
    }

    public function test_attribute_filter_is_applied_through_catalog_assignments(): void
    {
        $this->get(route('categories.show', [
            'slug' => 'custom-jerseys',
            'attributes' => ['color' => ['navy']],
        ]))
            ->assertOk()
            ->assertSee('Custom Pro Team Jersey')
            ->assertSee('Custom Football Jersey with Name &amp; Number', false);
    }

    public function test_active_child_is_not_reachable_beneath_an_inactive_parent(): void
    {
        Category::query()->where('slug', 'custom-jerseys')->update([
            'status' => 'inactive',
            'is_active' => false,
        ]);
        app(CategoryTreeService::class)->flushCache();

        $this->get(route('categories.show', 'football-jerseys'))->assertNotFound();
    }

    public function test_products_support_multiple_categories_with_one_primary_assignment(): void
    {
        $product = Product::query()->where('sku', 'NPS-JER-PRO-001')->firstOrFail();
        $primary = $product->categories()->wherePivot('is_primary', true)->first();

        $this->assertGreaterThanOrEqual(1, $product->categories()->count());
        $this->assertNotNull($primary);
        $this->assertSame('basketball-jerseys', $primary->slug);
        $product->categories->each(fn (Category $category) => $this->assertTrue($category->isLeaf()));
    }

    public function test_invalid_filter_values_are_rejected(): void
    {
        $this->get(route('categories.show', [
            'slug' => 'football-jerseys',
            'sort' => 'unsafe-sort',
        ]))
            ->assertRedirect()
            ->assertSessionHasErrors('sort');
    }

    public function test_unknown_category_returns_not_found(): void
    {
        $this->get('/category/not-a-category')->assertNotFound();
    }
}
