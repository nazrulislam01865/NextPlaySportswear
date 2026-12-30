<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\HomepageSection;
use App\Models\Product;
use App\Models\User;
use App\Services\Catalog\CategoryTreeService;
use App\Support\HomepageSectionRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class HomepageAdminStudioControlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]), 'admin');
    }

    public function test_index_only_lists_used_editors_without_deleting_legacy_settings(): void
    {
        $legacy = HomepageSection::updateOrCreate(['key'=>'buyer_paths'], ['name'=>'Saved old buyer paths','items'=>[['title'=>'Retained']], 'is_active'=>true, 'sort_order'=>40]);
        $this->get(route('admin.homepage.sections.index'))->assertOk()
            ->assertSee('Find Your Game')->assertSee('Shop by Category')->assertSee('Your Next Gear')
            ->assertSee('Stay in the Game')->assertDontSee('Saved old buyer paths')->assertDontSee('Not shown');
        $this->get(route('admin.homepage.sections.edit','buyer_paths'))->assertNotFound();
        $this->get(route('admin.homepage.sections.edit','testimonials'))->assertOk();
        $this->assertSame([['title'=>'Retained']], $legacy->fresh()->items);
        foreach (array_keys(HomepageSectionRegistry::STUDIO_SLOTS) as $key) {
            $this->get(route('admin.homepage.sections.edit',$key))->assertOk();
        }
    }

    public function test_manual_choices_and_empty_selection_survive_actual_admin_save(): void
    {
        $one = $this->category('Clubs');
        $two = $this->category('School');
        foreach (['categories','shop_by_sport'] as $key) {
            $edit = route('admin.homepage.sections.edit', $key);
            $this->get($edit)->assertOk()->assertSee('My selected categories, in this order');
            $save = route('admin.homepage.sections.update', $key);
            $this->patch($save, ['title'=>'Our picks', 'primary_label'=>'More gear', 'primary_url'=>'/products', 'items_present'=>'1',
                'settings'=>['selection_mode'=>'manual'], 'items'=>[['category_id'=>$two->id],['category_id'=>$one->id]], 'is_active'=>1])
                ->assertSessionHasNoErrors()->assertRedirect($edit);
            $row = HomepageSection::where('key',$key)->firstOrFail();
            $this->assertSame([$two->id, $one->id], array_column($row->items,'category_id'));
            $this->assertSame('manual', $row->settings['selection_mode']);
            $this->patch($save, ['settings'=>['selection_mode'=>'automatic']])->assertSessionHasNoErrors();
            $this->assertSame($row->items,$row->fresh()->items);
            $this->assertSame('More gear',$row->fresh()->primary_label);
            $this->patch($save, ['settings'=>['selection_mode'=>'manual'],'items_present'=>'1'])->assertSessionHasNoErrors();
            $this->assertSame([], $row->fresh()->items);
            $this->assertSame('manual', $row->fresh()->settings['selection_mode']);
        }
    }

    public function test_gallery_newsletter_and_campaign_slot_content_round_trip(): void
    {
        foreach (['newsletter'=>['email_placeholder'=>'Work email','submit_label'=>'Join us'],
                  'product_gallery'=>['more_label'=>'Browse more']] as $key=>$settings) {
            $this->patch(route('admin.homepage.sections.update',$key), ['title'=>'Custom title', 'settings'=>$settings, 'is_active'=>1])->assertSessionHasNoErrors();
            $row = HomepageSection::where('key',$key)->firstOrFail();
            $this->assertSame('Custom title',$row->title);
            $this->assertSame($settings,array_intersect_key($row->settings,$settings));
            $view = $this->get(route('admin.homepage.sections.edit',$key))->assertOk();
            foreach ($settings as $value) $view->assertSee($value);
            $view->assertDontSee('name="sort_order"',false);
        }
        $this->get(route('admin.homepage.sections.edit','season_campaign'))->assertOk()->assertSee('Campaign cards');
        $items = HomepageSectionRegistry::definition('season_campaign')['items'];
        $items[1] += ['category_id'=>$this->category('Bags')->id, 'url'=>'/products', 'image_url'=>'/images/custom.webp'];
        $items[1]['title'] = 'Custom bag';
        $this->patch(route('admin.homepage.sections.update','season_campaign'),['items'=>$items, 'settings'=>['eyebrow'=>'For your team']])->assertSessionHasNoErrors();
        $row = HomepageSection::where('key','season_campaign')->firstOrFail();
        $this->assertSame('Custom bag',$row->items[1]['title']);
        $this->assertSame('bags',$row->items[1]['id']);
        $this->get(route('admin.homepage.sections.edit','season_campaign'))->assertSee('Custom bag')->assertSee('For your team');
    }

    public function test_invalid_or_duplicate_new_selections_are_rejected_without_mutating_saved_items(): void
    {
        $id = $this->category('Sport')->id;
        $url = route('admin.homepage.sections.update','categories');
        $this->get(route('admin.homepage.sections.edit','categories'));
        $before = HomepageSection::where('key','categories')->firstOrFail()->items;
        $this->patch($url,['items'=>[['category_id'=>$id],['category_id'=>$id]]])->assertSessionHasErrors('items');
        $hidden=$this->category('Hidden',false)->id;
        $this->patch($url,['items'=>[['category_id'=>$hidden]]])->assertSessionHasErrors('items');
        $this->assertSame($before,HomepageSection::where('key','categories')->firstOrFail()->items);
    }

    public function test_shop_by_category_accepts_nine_ordered_choices_and_rejects_a_tenth(): void
    {
        $ids = collect(range(1, 10))->map(fn ($i) => $this->category('Mosaic'.$i)->id)->all();
        $edit = route('admin.homepage.sections.edit','categories');
        $save = route('admin.homepage.sections.update','categories');
        $entries = fn (array $ids) => array_map(fn ($id) => ['category_id'=>$id], $ids);

        $this->get($edit)->assertOk()->assertSee('Choose up to 9 tiles.');
        $selected = array_slice($ids, 0, 9);
        $this->patch($save, ['items'=>$entries($selected), 'settings'=>['selection_mode'=>'manual'], 'is_active'=>1])
            ->assertSessionHasNoErrors()->assertRedirect($edit);
        $section = HomepageSection::where('key','categories')->firstOrFail();
        $this->assertSame($selected, array_column($section->items, 'category_id'));
        $this->get($edit)->assertOk()->assertViewHas('viewSection',
            fn (array $value) => array_column($value['items'], 'category_id') === $selected);

        $reordered = array_reverse($selected);
        $this->patch($save, ['items'=>$entries($reordered), 'items_present'=>1])
            ->assertSessionHasNoErrors()->assertRedirect($edit);
        $this->get($edit)->assertOk()->assertViewHas('viewSection',
            fn (array $value) => array_column($value['items'], 'category_id') === $reordered);
        $storedItems = $section->fresh()->items;

        $this->patch($save, ['items'=>$entries([...$reordered, $ids[9]]), 'title'=>'Uncommitted title',
            'is_active'=>0, 'settings'=>['selection_mode'=>'automatic']])
            ->assertSessionHasErrors('items');
        $this->assertSame($storedItems, $section->fresh()->items);
        $this->assertTrue($section->fresh()->is_active);
        $this->assertSame($section->title, $section->fresh()->title);
        $this->assertSame('manual', $section->fresh()->settings['selection_mode']);

        // Neither visibility nor selection-mode changes should erase the nine saved positions.
        $this->patch($save, ['is_active'=>0, 'settings'=>['selection_mode'=>'automatic']])->assertSessionHasNoErrors();
        $this->assertSame($storedItems, $section->fresh()->items);
        $this->patch($save, ['is_active'=>1, 'settings'=>['selection_mode'=>'manual']])->assertSessionHasNoErrors();
        $this->assertSame($storedItems, $section->fresh()->items);
    }

    public function test_find_your_game_preserves_all_selected_sports_without_the_old_thirty_two_item_cap(): void
    {
        $ids = collect(range(1, 35))->map(fn ($i) => $this->category('Sport'.$i)->id)->all();
        $edit = route('admin.homepage.sections.edit','shop_by_sport');
        $save = route('admin.homepage.sections.update','shop_by_sport');
        $entries = fn (array $ids) => array_map(fn ($id) => ['category_id'=>$id], $ids);

        $this->get($edit)->assertOk()->assertSee('All selected sports appear in Find Your Game')
            ->assertSee('itemLimit: null', false);
        $selected = array_reverse($ids);
        $this->patch($save, ['items'=>$entries($selected), 'settings'=>['selection_mode'=>'manual'], 'is_active'=>1])
            ->assertSessionHasNoErrors()->assertRedirect($edit);
        $section = HomepageSection::where('key','shop_by_sport')->firstOrFail();
        $this->assertSame($selected, array_column($section->items, 'category_id'));
        $this->get($edit)->assertOk()->assertViewHas('viewSection',
            fn (array $value) => array_column($value['items'], 'category_id') === $selected && $value['settings']['selection_mode'] === 'manual');

        // No cap should change the existing rules for reachability or duplicate choices.
        $this->patch($save, ['items'=>$entries([...$selected, $selected[0]])])->assertSessionHasErrors('items');
        $hidden = $this->category('HiddenSport',false);
        $this->patch($save, ['items'=>$entries([...$selected, $hidden->id])])->assertSessionHasErrors('items');
        $this->assertSame($selected, array_column($section->fresh()->items, 'category_id'));
        $this->patch($save, ['settings'=>['selection_mode'=>'automatic']])->assertSessionHasNoErrors();
        $this->assertSame($selected, array_column($section->fresh()->items, 'category_id'));
        $this->patch($save, ['settings'=>['selection_mode'=>'manual'],'items'=>$entries($ids)])
            ->assertSessionHasNoErrors()->assertRedirect($edit);
        $this->get($edit)->assertOk()->assertViewHas('viewSection',
            fn (array $value) => array_column($value['items'], 'category_id') === $ids && $value['settings']['selection_mode'] === 'manual');
    }

    public function test_browse_categories_sport_editor_accepts_exact_ordered_choices_at_any_depth(): void
    {
        $basketball = $this->category('ExplorerBasketball', true, ['category_type'=>'sport']);
        $football = $this->category('ExplorerFootball', true, ['category_type'=>'sport']);
        $rugby = $this->category('ExplorerRugby', true, ['category_type'=>'sport']);
        $child = $this->category('ExplorerBasketballFan', true, ['category_type'=>'sport','parent_id'=>$basketball->id]);
        $standard = $this->category('ExplorerJerseys');
        $deep = $this->category('Soccer Kits', true, ['category_type'=>'standard','parent_id'=>$child->id]);
        $hidden = $this->category('ExplorerHiddenSport', false, ['category_type'=>'sport']);
        foreach ([$basketball, $football, $rugby, $child, $standard, $deep] as $category) {
            $product = Product::query()->create([
                'category_id'=>$category->id, 'name'=>$category->name.' Product',
                'slug'=>$category->slug.'-product', 'sku'=>'EXPLORER-'.$category->id,
                'status'=>'active','is_active'=>true,'base_price'=>10,'currency'=>'GBP','minimum_quantity'=>1,
            ]);
            $product->categories()->attach($category->id, ['is_primary'=>true,'is_featured'=>false,'sort_order'=>0]);
        }
        app(CategoryTreeService::class)->flushCache();
        $entries = fn (array $ids) => array_map(fn ($id) => ['category_id'=>$id], $ids);
        $legacyItems = $entries([$child->id,$basketball->id,$standard->id]);
        $this->patch(route('admin.homepage.sections.update','shop_by_sport'), [
            'settings'=>['selection_mode'=>'manual'], 'items'=>$legacyItems, 'is_active'=>1,
        ])->assertSessionHasNoErrors();
        $key = HomepageSectionRegistry::CATEGORY_EXPLORER_SPORTS;
        $edit = route('admin.homepage.sections.edit',$key);
        $save = route('admin.homepage.sections.update',$key);
        $home = route('home');
        $browse = route('categories.index');
        $homeSports = array_column($this->get($home)->assertOk()->viewData('sports'), 'id');
        $this->get($browse)->assertOk()->assertViewHas('explorer',
            fn (array $value) => array_column($value['sports'], 'id') === [$child->id,$basketball->id,$standard->id]);

        $this->get(route('admin.homepage.sections.index'))->assertOk()
            ->assertSee('Browse Categories — Shop by Sport')
            ->assertViewHas('sections', fn ($sections) => !collect($sections)->contains('key', $key));
        $this->get($edit)->assertOk()->assertSee('Show Shop by Sport on Browse Categories')
            ->assertSee('Use Find Your Game')->assertDontSee('An empty manual list shows no tiles.')
            ->assertViewHas('viewSection', fn ($value) => $value['items'] === [] && $value['settings']['selection_mode'] === 'automatic')
            ->assertSee('Search category, subcategory, or sub-subcategory...')
            ->assertSee('Sub-subcategories')
            ->assertViewHas('categoryOptions', fn ($options) => array_diff([$basketball->id,$football->id,$rugby->id,$child->id,$standard->id,$deep->id], array_column($options,'id')) === []
                && !in_array($hidden->id, array_column($options,'id')));
        $this->assertFalse(HomepageSection::query()->where('key',$key)->exists(), 'Opening the editor must not publish a new configuration.');

        $order = [$rugby->id,$deep->id,$standard->id,$football->id];
        $this->patch($save,['items'=>$entries($order),'settings'=>['selection_mode'=>'manual'],'is_active'=>1])
            ->assertSessionHasNoErrors()->assertRedirect($edit);
        $row = HomepageSection::where('key',$key)->firstOrFail();
        $this->get($edit)->assertOk()->assertViewHas('viewSection',
            fn ($value) => array_column($value['items'],'category_id') === $order);
        $this->get($browse)->assertOk()->assertViewHas('explorer', fn ($value) => array_column($value['sports'],'id') === $order);
        $this->get($home)->assertOk()->assertViewHas('sports', fn ($value) => array_column($value,'id') === $homeSports);
        $this->assertSame($legacyItems, HomepageSection::where('key','shop_by_sport')->firstOrFail()->items);
        $changedHomepage = [$basketball->id,$football->id];
        $this->patch(route('admin.homepage.sections.update','shop_by_sport'),[
            'settings'=>['selection_mode'=>'manual'], 'items'=>$entries($changedHomepage),
        ])->assertSessionHasNoErrors();
        $this->get($browse)->assertOk()->assertViewHas('explorer', fn ($value) => array_column($value['sports'],'id') === $order);
        foreach ([$hidden->id,$rugby->id] as $invalid) {
            $this->patch($save, ['items'=>$entries([...$order,$invalid])])->assertSessionHasErrors('items');
        }
        $this->assertSame($order,array_column($row->fresh()->items,'category_id'));
        $this->patch($save,['settings'=>['selection_mode'=>'automatic']])->assertSessionHasNoErrors();
        $this->get($browse)->assertOk()->assertViewHas('explorer',fn ($value) => array_column($value['sports'],'id') === $changedHomepage);
        $this->assertSame($order,array_column($row->fresh()->items,'category_id'));
        $this->patch($save,['settings'=>['selection_mode'=>'automatic'],'is_active'=>0])->assertSessionHasNoErrors();
        $this->assertSame($order,array_column($row->fresh()->items,'category_id'));
        $this->get($browse)->assertOk()->assertViewHas('explorer',fn ($value) => $value['sports'] === []);
        $this->patch($save,['settings'=>['selection_mode'=>'manual'],'is_active'=>1])->assertSessionHasNoErrors();
        $this->get($browse)->assertOk()->assertViewHas('explorer',fn ($value) => array_column($value['sports'],'id') === $order);
        $this->patch($save,['settings'=>['selection_mode'=>'manual'],'items_present'=>1])->assertSessionHasNoErrors();
        $this->get($browse)->assertOk()->assertViewHas('explorer',fn ($value) => array_column($value['sports'],'id') === $changedHomepage);
        $this->assertSame([], $row->fresh()->items);
        $latestHomepage = [$football->id,$child->id,$rugby->id,$standard->id,$basketball->id];
        $this->patch(route('admin.homepage.sections.update','shop_by_sport'),[
            'settings'=>['selection_mode'=>'manual'], 'items'=>$entries($latestHomepage),
        ])->assertSessionHasNoErrors();
        $this->get($browse)->assertOk()->assertViewHas('explorer',
            fn ($value) => array_column($value['sports'],'id') === $latestHomepage);
        $this->get($home)->assertOk()->assertViewHas('sports', fn ($value) => array_column($value,'id') === $latestHomepage);
        $this->assertSame([], $row->fresh()->items, 'Inheritance must not snapshot homepage choices.');

        // A single nested homepage selection is inherited exactly.
        $this->patch(route('admin.homepage.sections.update','shop_by_sport'),[
            'settings'=>['selection_mode'=>'manual'], 'items'=>$entries([$deep->id]),
        ])->assertSessionHasNoErrors();
        $this->get($home)->assertOk()->assertViewHas('sports', fn ($value) => array_column($value,'id') === [$deep->id]);
        $this->get($browse)->assertOk()->assertViewHas('explorer', fn ($value) => array_column($value['sports'],'id') === [$deep->id]);

        // Nonempty explicit selections must never silently turn into inherited
        // homepage picks when those categories are subsequently hidden.
        $this->patch($save,['items'=>$entries([$child->id]),'settings'=>['selection_mode'=>'manual']])->assertSessionHasNoErrors();
        $this->get($browse)->assertOk()->assertViewHas('explorer', fn ($value) => array_column($value['sports'],'id') === [$child->id]);
        $this->patch(route('admin.homepage.sections.update','shop_by_sport'),[
            'settings'=>['selection_mode'=>'manual'], 'items'=>$entries([$football->id]),
        ])->assertSessionHasNoErrors();
        $child->update(['is_visible_in_catalog'=>false]);
        $this->get($browse)->assertOk()->assertViewHas('explorer', fn ($value) => $value['sports'] === []);
        $this->assertSame([$child->id], array_column($row->fresh()->items,'category_id'));
    }

    public function test_both_banner_settings_still_save_without_reseting_an_unsubmitted_hero_slider(): void
    {
        $this->get(route('admin.homepage.sections.edit','hero'))->assertOk();
        $hero=HomepageSection::where('key','hero')->firstOrFail();
        $slides=$hero->hero_slides;
        $oldItems=$hero->items;
        $this->patch(route('admin.homepage.sections.update','hero'),[
            'title'=>'New hero heading', 'sort_order'=>6, 'is_active'=>1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('New hero heading',$hero->fresh()->title);
        $this->assertSame($slides,$hero->fresh()->hero_slides);
        $this->assertSame($oldItems,$hero->fresh()->items);
        $this->patch(route('admin.homepage.sections.update','slider'), ['sort_order'=>4,'is_active'=>0])->assertSessionHasNoErrors();
        $this->assertFalse(HomepageSection::where('key','slider')->firstOrFail()->is_active);
        $this->assertSame(4,HomepageSection::where('key','slider')->firstOrFail()->sort_order);
    }

    public function test_explicit_legacy_wording_is_not_overwritten_by_the_prototype_default(): void
    {
        $this->patch(route('admin.homepage.sections.update','featured_products'), ['title'=>'Featured Products','is_active'=>1])->assertSessionHasNoErrors();
        $section=HomepageSection::where('key','featured_products')->firstOrFail();
        $this->assertSame('Featured Products',HomepageSectionRegistry::mergeForView('featured_products',$section)['title']);
    }

    public function test_obsolete_kit_background_is_not_offered_and_its_saved_media_is_not_destroyed(): void
    {
        $row=HomepageSection::updateOrCreate(['key'=>'best_selling_gear'], ['name'=>'Saved kit','is_active'=>true,'sort_order'=>105,
            'image_url'=>'/images/merchant-kit.webp','settings'=>['background_color'=>'#112233']]);
        $this->get(route('admin.homepage.sections.edit','best_selling_gear'))->assertOk()
            ->assertDontSee('name="settings[background_color]"',false)->assertDontSee('name="image_file"',false);
        $this->patch(route('admin.homepage.sections.update','best_selling_gear'),['title'=>'Team kit','settings'=>['selection_mode'=>'manual'],'items_present'=>1])->assertSessionHasNoErrors();
        $this->assertSame('/images/merchant-kit.webp',$row->fresh()->image_url);
        $this->assertSame('#112233',$row->fresh()->settings['background_color']);
    }

    private function category(string $name, bool $active = true, array $extra = []): Category
    {
        return Category::create($extra+['name'=>$name, 'slug'=>strtolower($name), 'is_active'=>$active,
            'description'=>'Test category', 'image_alt'=>'Category', 'image_url'=>'/images/category-placeholder.svg', 'is_visible_in_catalog'=>$active, 'status'=>$active?'active':'draft']);
    }
}
