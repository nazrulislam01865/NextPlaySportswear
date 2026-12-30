<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\HomepageSection;
use App\Models\Product;
use App\Services\Storefront\HomepageSectionService;
use App\Support\HomepageSectionRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CategoryExplorerIndependentSportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Cache::flush();
    }

    public function test_explorer_inherits_only_the_visible_homepage_picks_until_explicitly_configured(): void
    {
        $basket = $this->category('basketball-root', ['category_type'=>'sport']);
        $baseball = $this->category('baseball-root', ['category_type'=>'sport']);
        $fan = $this->category('basketball-fan-jerseys', ['name'=>'Basketball Fan Jerseys', 'category_type'=>'sport', 'parent_id'=>$basket->id]);
        $this->product($fan);
        $normal = $this->category('training-wear');
        $hidden = $this->category('hidden-root', ['category_type'=>'sport', 'is_visible_in_catalog'=>false]);
        $legacy = $this->save('shop_by_sport', [$baseball->id,$normal->id,$hidden->id,$basket->id]);
        $initial = $legacy->items;

        $page = $this->get(route('categories.index'))->assertOk();
        $sports = $page->viewData('explorer')['sports'];
        $this->assertSame([$baseball->id,$normal->id,$basket->id], array_column($sports,'id'));
        $this->assertSame([0,0,1], array_column($sports,'category_count'));
        $this->assertSame([['title'=>$fan->name, 'url'=>route('categories.show',$fan->slug)]], $sports[2]['children']);
        $page->assertSee('href="'.route('categories.show',$fan->slug).'"', false)
            ->assertDontSee('aria-label="Browse Basketball Fan Jerseys categories"', false)
            ->assertDontSee('href="'.route('categories.directory',$fan->slug).'"', false);
        $this->assertDatabaseMissing('homepage_sections',['key'=>HomepageSectionRegistry::CATEGORY_EXPLORER_SPORTS]);
        $this->assertSame($initial,$legacy->fresh()->items);

        $saved = $this->save(HomepageSectionRegistry::CATEGORY_EXPLORER_SPORTS, [$basket->id,$fan->id,$normal->id,$hidden->id]);
        $overview = $this->get(route('categories.index'))->assertOk()->viewData('explorer');
        $this->assertSame([$basket->id,$fan->id,$normal->id],array_column($overview['sports'],'id'));
        $this->assertSame($initial,$legacy->fresh()->items);

        // Independent nonempty choices stay fixed while the homepage changes.
        $this->save('shop_by_sport', [$baseball->id]);
        $this->assertSame([$basket->id,$fan->id,$normal->id], array_column($this->get(route('categories.index'))->assertOk()->viewData('explorer')['sports'], 'id'));
        // Removing selections is intentionally a dynamic homepage fallback.
        $saved->update(['items'=>[]]);
        $this->assertSame([$baseball->id], array_column($this->get(route('categories.index'))->assertOk()->viewData('explorer')['sports'], 'id'));
        $this->save('shop_by_sport', [$basket->id,$fan->id,$baseball->id]);
        $this->assertSame([$basket->id,$fan->id,$baseball->id], array_column($this->get(route('categories.index'))->assertOk()->viewData('explorer')['sports'], 'id'));
        // Inherit mode ignores dormant saved choices. A nonempty manual list
        // remains authoritative even when its saved categories become unavailable.
        $saved->update(['items'=>[['category_id'=>$baseball->id]],'settings'=>['selection_mode'=>'automatic']]);
        $this->assertSame([$basket->id,$fan->id,$baseball->id], array_column($this->get(route('categories.index'))->assertOk()->viewData('explorer')['sports'], 'id'));
        $saved->update(['items'=>[['category_id'=>$fan->id]],'settings'=>['selection_mode'=>'manual']]);
        $this->assertSame([$fan->id], array_column($this->get(route('categories.index'))->assertOk()->viewData('explorer')['sports'], 'id'));
        $saved->update(['items'=>[['category_id'=>$hidden->id]]]);
        $this->assertSame([], $this->get(route('categories.index'))->assertOk()->viewData('explorer')['sports']);
        $saved->update(['items'=>[['category_id'=>$baseball->id]],'is_active'=>false]);
        $this->assertSame([], $this->get(route('categories.index'))->assertOk()->viewData('explorer')['sports']);

        // Homepage's ordered choices remain unchanged by the independent editor.
        app(HomepageSectionService::class)->flushCache();
        $this->assertSame([$basket->id,$fan->id,$baseball->id],
            array_column($this->get(route('home'))->assertOk()->viewData('sports'),'id'));
        $saved->update(['items'=>[],'is_active'=>true]);
        $this->save('shop_by_sport', []);
        $this->assertSame([], $this->get(route('categories.index'))->assertOk()->viewData('explorer')['sports']);
        HomepageSection::where('key','shop_by_sport')->update(['is_active'=>false]);
        app(HomepageSectionService::class)->flushCache();
        $this->assertSame([], $this->get(route('categories.index'))->assertOk()->viewData('explorer')['sports']);
    }

    public function test_more_than_forty_eight_manual_picks_include_explicitly_selected_children_in_order(): void
    {
        $roots = [];
        foreach (range(1, 52) as $i) {
            $roots[]=$this->category('selectable-sport-'.$i,['category_type'=>'sport','thumbnail_url'=>'/images/sport-'.$i.'.webp'])->id;
        }
        $hidden = $this->category('hidden-sport',['category_type'=>'sport','is_active'=>false]);
        $child = $this->category('sport-child',['category_type'=>'sport','parent_id'=>$roots[0]]);
        $unused = $this->category('unused-sport',['category_type'=>'sport']);
        $expected = array_reverse($roots);
        $picks = $expected;
        array_splice($picks, 10, 0, [$child->id,$hidden->id,9999999,$expected[5]]);
        array_splice($expected, 10, 0, [$child->id]);
        $this->save(HomepageSectionRegistry::CATEGORY_EXPLORER_SPORTS, $picks);

        $response = $this->get(route('categories.index'))->assertOk();
        $sports = $response->viewData('explorer')['sports'];
        $this->assertSame($expected,array_column($sports,'id'));
        $this->assertNotContains($unused->id,array_column($sports,'id'));
        $this->assertSame(53,substr_count($response->getContent(),'class="explorer-sport-card np-sport-card-interaction"'));
        $this->assertSame(route('categories.directory','selectable-sport-1'),$sports[52]['url']);
        $this->assertSame('/images/sport-1.webp',$sports[52]['image']);
    }

    public function test_single_child_and_automatic_home_picks_keep_directory_policy(): void
    {
        $sport = $this->category('soccer',['category_type'=>'sport','sort_order'=>5]);
        $sportChild = $this->category('soccer-kits',['name'=>'Soccer Kits','category_type'=>'standard','parent_id'=>$sport->id]);
        $emptySport = $this->category('empty-sport',['category_type'=>'sport']);
        $otherSport = $this->category('select-baseball',['category_type'=>'sport','sort_order'=>10]);
        $this->product($sportChild);
        $this->product($otherSport);
        // Merchant-selected Soccer Kits is a category beneath Soccer. It
        // must appear exactly once, rather than vanish or add its parent.
        $home = $this->save('shop_by_sport', [$sportChild->id]);
        $page = $this->get(route('categories.index'))->assertOk();
        $this->assertSame([$sportChild->id], array_column($page->viewData('explorer')['sports'], 'id'));
        $page->assertSee('aria-label="Browse Soccer Kits categories"', false)
            ->assertDontSee('aria-label="Browse Soccer categories"', false);
        $this->assertSame([$sportChild->id], array_column($this->get(route('home'))->assertOk()->viewData('sports'), 'id'));
        $home->update(['settings'=>['selection_mode'=>'automatic']]);
        app(HomepageSectionService::class)->flushCache();
        $root = $this->category('product-root',['category_type'=>'collection','sort_order'=>1,'thumbnail_url'=>'/images/actual-root.webp']);
        $direct = $this->category('direct-stocked-root',['category_type'=>'collection','sort_order'=>2]);
        $this->product($direct);
        $emptyRoot = $this->category('empty-root',['category_type'=>'collection']);
        $terms = [];
        foreach (range(1,7) as $i) {
            $term = $this->category('product-term-'.$i,['parent_id'=>$root->id,'sort_order'=>$i]);
            $this->product($term);
            $terms[]=['title'=>$term->name,'url'=>route('categories.show',$term->slug)];
        }
        $this->category('empty-subcat',['parent_id'=>$root->id]);
        $hidden = $this->category('hidden-subcat',['parent_id'=>$root->id,'is_visible_in_catalog'=>false]);
        $this->product($hidden);

        DB::enableQueryLog(); DB::flushQueryLog();
        $response=$this->get(route('categories.index'))->assertOk();
        $explorer=$response->viewData('explorer');
        $expected = array_column($this->get(route('home'))->assertOk()->viewData('sports'), 'id');
        $this->assertSame($expected,array_column($explorer['sports'],'id'));
        $this->assertContains($emptySport->id,$expected);
        $soccer = collect($explorer['sports'])->firstWhere('id',$sport->id);
        $this->assertSame([['title'=>$sportChild->name,'url'=>route('categories.show',$sportChild->slug)]],$soccer['children']);
        $this->assertSame([$root->id,$direct->id],array_column($explorer['products'],'id'));
        $this->assertSame($terms,$explorer['products'][0]['terms']);
        $this->assertSame(7,$explorer['products'][0]['category_count']);
        $this->assertSame('/images/actual-root.webp',$explorer['products'][0]['image']);
        $this->assertSame([], $explorer['products'][1]['terms']);
        $this->assertSame(1, $explorer['products'][1]['category_count']);
        $queries=collect(DB::getQueryLog())->pluck('query');
        $this->assertSame(1,$queries->filter(fn ($sql)=>str_contains($sql,'directory_aggregate') && str_contains($sql,'COUNT(DISTINCT'))->count());
        $tree=$queries->first(fn ($sql)=>str_contains($sql,'select "id", "parent_id", "name", "short_title", "slug", "category_type" from "categories"') && str_contains($sql,'order by "sort_order"'));
        $this->assertNotNull($tree);
        $this->assertStringNotContainsString('thumbnail_path',$tree);

        // The original alphabetical directory represents actual stocked
        // assignments; the category detail / directory URL contract is untouched.
        $directory=$this->get(route('categories.index',['view'=>'directory']))->assertOk()->viewData('explorer');
        $this->assertSame($explorer['directory_count'],$directory['selected_count']);
        $flat=collect($directory['groups'])->pluck('entries')->flatten(1)->pluck('title');
        $this->assertContains($sportChild->name,$flat);
        foreach ([$emptySport,$emptyRoot,$hidden] as $category) $this->assertNotContains($category->name,$flat);
        $this->get(route('categories.show',$sportChild->slug))->assertOk();
        $this->get(route('categories.directory',$root->slug))->assertOk();
    }

    private function category(string $slug,array $overrides=[]): Category
    {
        return Category::query()->create(array_replace([
            'name'=>ucfirst($slug),'slug'=>$slug,'status'=>'active','category_type'=>'standard',
            'description'=>'Stock category','image_url'=>'/images/category-placeholder.svg','image_alt'=>$slug,
            'is_active'=>true,'is_visible_in_catalog'=>true,
        ],$overrides));
    }

    private function product(Category $category): Product
    {
        return Product::query()->create([
            'name'=>$category->name.' product','slug'=>$category->slug.'-product','sku'=>strtoupper($category->slug),
            'currency'=>'USD','base_price'=>25,'status'=>'active','is_active'=>true,'minimum_quantity'=>1,
            'published_at'=>now()->subMinute(),'category_id'=>$category->id,
        ]);
    }

    private function save(string $key,array $ids): HomepageSection
    {
        $record=HomepageSection::query()->updateOrCreate(['key'=>$key],[
            'name'=>$key,'items'=>array_map(fn($id)=>['category_id'=>$id],$ids),
            'settings'=>['selection_mode'=>'manual'],'is_active'=>true,'sort_order'=>10,
        ]);
        app(HomepageSectionService::class)->flushCache();
        return $record;
    }
}
