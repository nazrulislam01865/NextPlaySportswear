<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Services\Catalog\CategoryTreeService;
use App\Services\Storefront\CategoryCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CategoryLoadingBudgetTest extends TestCase
{
    use RefreshDatabase;
    protected function usesLegacyUsdStorefrontFixture(): bool { return false; }

    private function category(string $name, ?Category $parent=null, array $extra=[]): Category
    {
        return Category::query()->create($extra+[
            'parent_id'=>$parent?->id,'name'=>$name,'slug'=>Str::slug($name),'display_type'=>'collection',
            'category_type'=>'standard','page_template'=>'product_grid','status'=>'active','is_active'=>true,
            'is_visible_in_catalog'=>true,'is_visible_in_menu'=>true,'description'=>$name.' fixture','description_html'=>str_repeat('unused category content ',200),
            'schema_json'=>['description'=>str_repeat('unused schema ',200)],'image_url'=>'/images/category-placeholder.svg','image_alt'=>$name,'cta_label'=>'View Category',
        ]);
    }

    private function product(Category $category, int $i): Product
    {
        return Product::query()->create([
            'category_id'=>$category->id,'name'=>'Page product '.$i,'slug'=>'page-product-'.$i,'sku'=>'PAGE-'.$i,
            'status'=>'active','is_active'=>true,'currency'=>'GBP','base_price'=>10,'minimum_quantity'=>1,'sort_order'=>$i,
        ]);
    }

    public function test_directory_only_hydrates_navigation_metadata_without_changing_branch_counts_or_card_order(): void
    {
        $root=$this->category('Uniforms');
        $leaf=$this->category('Team jerseys',$root);
        $hidden=$this->category('Hidden uniforms',$root,['is_visible_in_catalog'=>false]);
        $sport=$this->category('Basketball',null,['category_type'=>'sport']);
        $this->product($leaf,1);
        $this->product($hidden,2);
        $this->product($sport,3);
        app(CategoryTreeService::class)->flushCache();

        $catalog=app(CategoryCatalogService::class);
        $index=$catalog->categoryExplorer($catalog->explorerSports([$sport->id],true));
        self::assertSame(['Uniforms'],array_column($index['products'],'title'));
        self::assertSame(1,$index['products'][0]['category_count']);
        self::assertArrayHasKey('image',$index['products'][0]);
        self::assertSame('Team jerseys',$index['products'][0]['terms'][0]['title']);

        DB::enableQueryLog(); DB::flushQueryLog();
        $directory=$catalog->categoryExplorer($catalog->explorerSports([$sport->id],false),$root);
        self::assertSame($index['directory_count'],$directory['directory_count']);
        self::assertSame($index['products'][0]['id'],$directory['products'][0]['id']);
        self::assertSame($index['sports'][0]['category_count'],$directory['sports'][0]['category_count']);
        self::assertArrayNotHasKey('image',$directory['products'][0]);
        self::assertArrayNotHasKey('image',$directory['sports'][0]);
        self::assertSame(1,$directory['selected_count']);
        self::assertSame('Team jerseys',$directory['groups'][0]['entries'][0]['title']);
        $treeQueries=collect(DB::getQueryLog())->pluck('query')->filter(
            fn ($sql)=>str_contains($sql,'from "categories"')&&str_contains($sql,'order by "sort_order"')
        );
        self::assertNotEmpty($treeQueries);
        foreach ($treeQueries as $sql) {
            self::assertStringNotContainsString('select *',$sql);
            self::assertStringNotContainsString('description_html',$sql);
            self::assertStringNotContainsString('schema_json',$sql);
            self::assertStringNotContainsString('thumbnail_path',$sql);
        }
    }

    public function test_category_and_subcategory_fetch_only_the_requested_sql_product_page(): void
    {
        config(['catalog.category_page_size'=>3]);
        $root=$this->category('Team apparel');$leaf=$this->category('Team jerseys',$root);
        for ($i=1;$i<=8;$i++) $this->product($leaf,$i);
        app(CategoryTreeService::class)->flushCache();
        foreach ([$root,$leaf] as $category) {
            DB::enableQueryLog(); DB::flushQueryLog();
            $response=$this->withHeader('X-Storefront-Partial','product-results')->get(route('categories.show',['slug'=>$category->slug,'page'=>2]));
            $response->assertOk()->assertViewHas('products',fn ($products)=>$products->total()===8
                && $products->count()===3 && $products->currentPage()===2
                && collect($products->items())->pluck('slug')->all()===['page-product-4','page-product-5','page-product-6']);
            self::assertTrue(collect(DB::getQueryLog())->pluck('query')->contains(
                fn ($sql)=>str_contains(strtolower($sql),'limit 3 offset 3') && str_contains($sql,'"products".*')
            ));
        }
    }
}
