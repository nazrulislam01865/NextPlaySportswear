<?php

namespace Tests\Feature\Storefront;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CategoryBannerTextColorsTest extends TestCase
{
    use RefreshDatabase;

    private const COLORS = [
        'banner_heading_color' => '#f6e9d7', 'banner_description_color' => '#15354a',
        'banner_breadcrumb_color' => '#e6f0fc',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]), 'admin');
    }

    private function payload(): array
    {
        return [
            'name' => 'Custom Beanies', 'category_type' => 'standard', 'page_template' => 'product_grid',
            'status' => 'active', 'cta_label' => 'View Category', 'default_product_sort' => 'featured',
            'short_description' => 'Beanies for every team.', 'is_visible_in_catalog' => '1', 'is_visible_in_menu' => '1',
        ];
    }

    public function test_admin_create_then_warm_storefront_update_and_clear_one_color_without_affecting_other_sections(): void
    {
        $this->get(route('admin.categories.create'))->assertOk()->assertSee('Banner text colors');
        $this->post(route('admin.categories.store'), $this->payload() + self::COLORS)->assertRedirect()->assertSessionHasNoErrors();
        $category = Category::query()->where('slug', 'custom-beanies')->firstOrFail();
        $this->assertDatabaseHas('categories', ['id' => $category->id] + self::COLORS);
        $page = route('categories.show', $category->slug);
        foreach (range(1, 2) as $_) {
            $this->get($page)->assertOk()->assertSee('--np-category-banner-heading: #f6e9d7;')
                ->assertSee('--np-category-banner-description: #15354a;')->assertSee('--np-category-banner-breadcrumb: #e6f0fc;');
        }
        $edit = $this->get(route('admin.categories.edit', $category))->assertOk();
        foreach (self::COLORS as $field => $color) {
            $edit->assertSee('name="'.$field.'"', false)->assertSee('value="'.$color.'"', false);
        }
        // Older forms/API clients omit these optional fields: retain authored choices.
        $this->put(route('admin.categories.update', $category), $this->payload())->assertSessionHasNoErrors();
        $this->assertDatabaseHas('categories', ['id' => $category->id] + self::COLORS);
        $this->put(route('admin.categories.update', $category), $this->payload() + [
            'banner_description_color' => '#21402d', 'banner_breadcrumb_color' => '',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($page)->assertOk()->assertSee('--np-category-banner-heading: #f6e9d7;')
            ->assertSee('--np-category-banner-description: #21402d;')->assertDontSee('data-banner-breadcrumb-color', false);
        $this->assertNull($category->refresh()->banner_breadcrumb_color);
        $this->put(route('admin.categories.update', $category), $this->payload() + array_fill_keys(array_keys(self::COLORS), ''))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->get($page)->assertOk()->assertDontSee('--np-category-banner-heading:')
            ->assertDontSee('--np-category-banner-description:')->assertDontSee('--np-category-banner-breadcrumb:');
    }

    public function test_mobile_shade_is_explicit_and_preserves_colors_on_save_omission_and_clear(): void
    {
        $this->get(route('admin.categories.create'))->assertOk()->assertSee('Mobile banner shade')->assertSee('Theme default (dark overlay)');
        $payload = $this->payload() + self::COLORS + ['banner_url' => 'https://example.test/pale.png'];
        $this->post(route('admin.categories.store'), $payload + ['banner_mobile_shade' => 'off'])->assertSessionHasNoErrors();
        $category = Category::query()->where('slug', 'custom-beanies')->firstOrFail();
        $page = route('categories.show', $category->slug);
        $this->assertSame('off', $category->banner_mobile_shade);
        foreach (range(1, 2) as $_) {
            $this->get($page)->assertOk()->assertSee('data-banner-mobile-shade="off"', false)
                ->assertSee('np-category-hero__shade')->assertSee('--np-category-banner-description: #15354a;');
        }
        $this->get(route('admin.categories.edit', $category))->assertOk()->assertSee('name="banner_mobile_shade"', false);
        $this->put(route('admin.categories.update', $category), $payload)->assertSessionHasNoErrors();
        $this->assertSame('off', $category->refresh()->banner_mobile_shade);
        $this->put(route('admin.categories.update', $category), $payload + ['banner_mobile_shade' => 'transparent;display:none'])
            ->assertSessionHasErrors('banner_mobile_shade');
        $this->assertSame('off', $category->refresh()->banner_mobile_shade);
        $this->put(route('admin.categories.update', $category), $payload + ['banner_mobile_shade' => ''])->assertSessionHasNoErrors();
        $this->assertNull($category->refresh()->banner_mobile_shade);
        $this->get($page)->assertOk()->assertDontSee('data-banner-mobile-shade="off"', false)->assertSee('np-category-hero__shade')
            ->assertSee('--np-category-banner-description: #15354a;');
    }

    public function test_additive_migration_preserves_preexisting_category_records_and_defaults(): void
    {
        $migration = require database_path('migrations/2027_01_02_104000_add_category_banner_text_colors.php');
        $this->post(route('admin.categories.store'), $this->payload())->assertSessionHasNoErrors();
        $category = Category::query()->where('slug', 'custom-beanies')->firstOrFail();

        // Simulate upgrading the existing pre-release schema, with an existing category.
        $migration->down();
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('categories', 'banner_mobile_shade'));
        $migration->up();

        $category->refresh();
        $this->assertSame('Custom Beanies', $category->name);
        $this->assertNull($category->banner_heading_color);
        $this->assertNull($category->banner_description_color);
        $this->assertNull($category->banner_breadcrumb_color);
        $this->assertNull($category->banner_mobile_shade);
        $this->get(route('categories.show', $category->slug))->assertOk()->assertDontSee('data-banner-mobile-shade="off"', false);
    }

    public function test_default_contrast_is_local_and_excludes_explicit_editorial_colors(): void
    {
        $payload = $this->payload() + ['banner_url' => 'https://example.test/light.jpg'];
        $this->post(route('admin.categories.store'), $payload)->assertSessionHasNoErrors();
        $category = Category::query()->where('slug','custom-beanies')->firstOrFail();
        $route = route('categories.show', $category->slug);
        $this->get($route)->assertOk()->assertSee('np-category-hero__content mt-8 max-w-3xl np-category-banner-contrast', false)
            ->assertSee('np-category-hero__breadcrumb flex flex-wrap gap-2 text-xs font-bold text-blue-100 np-category-banner-contrast-text', false);
        $this->put(route('admin.categories.update', $category), $payload + ['banner_heading_color' => '#123456'])->assertSessionHasNoErrors();
        $this->get($route)->assertOk()->assertSee('--np-category-banner-heading: #123456;')
            ->assertDontSee('np-category-hero__title nps-type-h1 np-category-banner-contrast-text', false)
            ->assertSee('np-category-hero__description np-category-lead mt-5 np-category-banner-contrast-text', false)
            ->assertDontSee('np-category-hero__content mt-8 max-w-3xl np-category-banner-contrast', false);
        $this->put(route('admin.categories.update', $category), $payload + self::COLORS + ['banner_mobile_shade' => 'off'])->assertSessionHasNoErrors();
        $this->get($route)->assertOk()->assertDontSee('np-category-banner-contrast', false)->assertSee('data-banner-mobile-shade="off"', false);
        $this->put(route('admin.categories.update', $category), $this->payload() + [
            'remove_banner' => '1', 'banner_color' => '#ffffff',
            'banner_heading_color' => '', 'banner_description_color' => '', 'banner_breadcrumb_color' => '',
        ])->assertSessionHasNoErrors();
        $this->get($route)->assertOk()->assertSee('data-banner-color-only', false)->assertSee('np-category-banner-contrast', false);
    }

    public function test_rejects_invalid_colors_without_partial_writes_or_css_injection(): void
    {
        $this->post(route('admin.categories.store'), $this->payload())->assertSessionHasNoErrors();
        $category = Category::query()->where('slug', 'custom-beanies')->firstOrFail();
        $this->put(route('admin.categories.update', $category), $this->payload() + [
            'banner_heading_color' => 'red', 'banner_description_color' => '#fff;display:none', 'banner_breadcrumb_color' => ['#fefefe'],
        ])->assertSessionHasErrors(array_keys(self::COLORS));
        $this->assertDatabaseHas('categories', ['id' => $category->id] + array_fill_keys(array_keys(self::COLORS), null));
    }
}
