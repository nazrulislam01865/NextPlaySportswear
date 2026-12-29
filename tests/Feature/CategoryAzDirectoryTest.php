<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Services\Catalog\CategoryTreeService;
use App\Services\Storefront\CategoryCatalogService;
use App\Support\MarketContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CategoryAzDirectoryTest extends TestCase
{
    use RefreshDatabase;
    protected function usesLegacyUsdStorefrontFixture(): bool { return false; }

    private function category(string $name, ?Category $parent=null, array $extra=[]): Category
    {
        return Category::query()->create($extra+[
            'parent_id'=>$parent?->id,'name'=>$name,'slug'=>Str::slug($name),'display_type'=>'collection',
            'category_type'=>'standard','page_template'=>'product_grid','status'=>'active','is_active'=>true,
            'is_visible_in_catalog'=>true,'is_visible_in_menu'=>true,'description'=>$name,'description_html'=>str_repeat('unused content ',100),
            'schema_json'=>['description'=>'unused'],'image_url'=>'/images/category-placeholder.svg','image_alt'=>$name,'cta_label'=>'View category',
        ]);
    }

    private function product(string $name,Category $leaf,?Category $legacyRoot=null,bool $pivot=true,array $extra=[]): Product
    {
        $product=Product::query()->create($extra+[
            'category_id'=>$legacyRoot?->id ?? $leaf->id,'subcategory_id'=>$legacyRoot ? $leaf->id : null,
            'name'=>$name,'slug'=>Str::slug($name),'sku'=>'AZ-'.Str::upper(Str::slug($name)),
            'status'=>'active','is_active'=>true,'base_price'=>10,'currency'=>'GBP','minimum_quantity'=>1,
        ]);
        if($pivot) $product->categories()->attach($leaf->id,['is_primary'=>true,'is_featured'=>false,'sort_order'=>0]);
        return $product;
    }

    public function test_global_bookmark_lists_actual_assignments_once_natural_groups_and_reachable_only(): void
    {
        $compat=$this->category('Compatibility Root');
        $five=$this->category('5-Panel Caps',$compat);
        $six=$this->category('6-Panel Caps',$compat);
        $alpha=$this->category('Alpha Socks',$compat);
        $otherAlpha=$this->category('alpha shoes',$compat);
        $parent=$this->category('Accessories');
        $child=$this->category('Arm Sleeves',$parent);
        $sport=$this->category('Basketball',null,['category_type'=>'sport']);
        $last=$this->category('Zulu Jerseys',$compat);
        $hiddenRoot=$this->category('Hidden Root',null,['is_visible_in_catalog'=>false]);
        $hidden=$this->category('Hidden Leaf',$hiddenRoot);
        $future=$this->category('Future category',null,['published_at'=>now()->addHour()]);
        $draft=$this->category('Draft product category');
        $empty=$this->category('Empty category');

        $this->product('Pivot plus legacy',$five,$compat);
        $this->product('Legacy only',$six,$compat,false);
        $this->product('Socks product',$alpha,$compat);
        $this->product('Shoes product',$otherAlpha,$compat);
        $this->product('Actual parent assignment',$parent);
        $this->product('Child assignment',$child,$parent);
        $this->product('Sport native assignment',$sport);
        // The public catalogue intentionally retains cross-market view-only products.
        $this->product('USD view only',$last,$compat,true,['currency'=>'USD']);
        $this->product('Hidden parent leaf product',$hidden,$hiddenRoot);
        $this->product('Scheduled category product',$future);
        $this->product('Unpublished product',$draft,null,true,['status'=>'draft']);
        $this->product('Scheduled product',$empty,null,true,['published_at'=>now()->addHour()]);
        app(CategoryTreeService::class)->flushCache();

        $url=route('categories.index',['view'=>'directory']);
        $response=$this->get($url)->assertOk()->assertViewIs('storefront.categories.az-directory');
        $explorer=$response->viewData('explorer');
        self::assertSame(8,$explorer['selected_count']);
        self::assertSame(8,$explorer['directory_count']);
        self::assertSame(['5','6','A','B','Z'],array_column($explorer['groups'],'title'));
        self::assertSame(['Accessories','alpha shoes','Alpha Socks','Arm Sleeves'],array_column($explorer['groups'][2]['entries'],'title'));
        $entries=collect($explorer['groups'])->pluck('entries')->flatten(1)->keyBy('title');
        foreach ([$five,$six,$parent,$child,$sport,$last] as $category) {
            self::assertSame(1,$entries[$category->name]['product_count']);
            self::assertSame(route('categories.show',$category->slug),$entries[$category->name]['url']);
        }
        foreach ([$compat,$hiddenRoot,$hidden,$future,$draft,$empty] as $category) self::assertFalse($entries->has($category->name));
        self::assertSame($url,$response->viewData('seo')['canonical']);

        // Overview retains its existing cards, but the shared sidebar count matches the full directory.
        $overview=$this->get(route('categories.index'))->assertOk()->assertViewIs('storefront.categories.index')->viewData('explorer');
        self::assertSame(8,$overview['directory_count']);
        self::assertArrayHasKey('image',$overview['products'][0]);

        // Only this exact view mode may be carried in the local region-switch redirect.
        $this->post(route('shopping-region.select'),['currency'=>'USD','page'=>'categories.index','view'=>'directory'])
            ->assertStatus(303)->assertRedirect($url);
        $this->get($url)->assertOk()->assertViewHas('explorer',fn($value)=>$value['selected_count']===8);
        $this->post(route('shopping-region.select'),['currency'=>'GBP','page'=>'categories.index','view'=>'https://wrong.example/'])
            ->assertStatus(303)->assertRedirect(route('categories.index'));
    }

    public function test_directory_is_unbounded_by_reference_count_and_uses_text_projection(): void
    {
        $root=$this->category('Compatibility group');
        for($i=1;$i<=63;$i++) {
            $leaf=$this->category('Category '.$i,$root);
            $this->product('Fixture '.$i,$leaf,$root,false);
        }
        $catalog=app(CategoryCatalogService::class);
        DB::enableQueryLog();DB::flushQueryLog();
        $explorer=$catalog->categoryExplorer([],alphabetical:true);
        self::assertSame(63,$explorer['selected_count']);
        self::assertSame(['C'],array_column($explorer['groups'],'title'));
        self::assertCount(63,$explorer['groups'][0]['entries']);
        self::assertSame('Category 1',$explorer['groups'][0]['entries'][0]['title']);
        self::assertSame('Category 63',$explorer['groups'][0]['entries'][62]['title']);
        $queries=collect(DB::getQueryLog())->pluck('query');
        self::assertSame(1,$queries->filter(fn($sql)=>str_contains($sql,'directory_aggregate')&&str_contains($sql,'COUNT(DISTINCT'))->count());
        $tree=$queries->first(fn($sql)=>str_contains($sql,'from "categories"')&&str_contains($sql,'order by "sort_order"'));
        self::assertNotNull($tree);
        foreach (['select *','thumbnail_path','description_html','schema_json'] as $extra) self::assertStringNotContainsString($extra,$tree);
    }
}
