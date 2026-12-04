<?php
namespace Tests\Feature;

use App\Http\Controllers\Storefront\CartController;
use App\Models\MediaDesignGroup;
use App\Models\MediaLibraryImage;
use App\Models\Product;
use App\Models\User;
use App\Support\ExistingDesigns;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ExistingDesignGalleryTest extends TestCase
{
    use RefreshDatabase;
    protected function beforeRefreshingDatabase(): void
    {
        if (!app()->environment('testing') || config('database.default')!=='sqlite' || config('database.connections.sqlite.database')!==':memory:' || filled(config('database.connections.sqlite.url'))) throw new \RuntimeException('Refusing to refresh a non-memory test database.');
    }
    private function image(int $n, ?int $group=null, bool $published=true): MediaLibraryImage
    {
        return MediaLibraryImage::query()->create(['name'=>'Design '.$n,'alt_text'=>'Jersey design '.$n,'path'=>'media-library/test/'.$n.'.png','mime_type'=>'image/png','is_design'=>true,'design_published'=>$published,'design_group_id'=>$group,'design_slug'=>'design-'.$n,'category'=>'products','source'=>'upload']);
    }
    private function product(array $assignments): Product
    {
        return Product::query()->create(['name'=>'Design test','sku'=>'DESIGN-TEST','slug'=>'design-test','status'=>'active','is_active'=>true,'base_price'=>10,'currency'=>'USD','minimum_quantity'=>1,'artwork_upload_enabled'=>true,'existing_designs'=>$assignments]);
    }
    public function test_group_and_individual_assignments_are_deduplicated_and_paged(): void
    {
        $group=MediaDesignGroup::create(['name'=>'Team designs','slug'=>'team-designs','published'=>true]);
        $images=collect(range(1,12))->map(fn($n)=>$this->image($n,$group->id));
        $hidden=$this->image(13,$group->id,false); $unassigned=$this->image(14);
        $draft=MediaDesignGroup::create(['name'=>'Draft','slug'=>'draft','published'=>false]);
        $draftImage=$this->image(15,$draft->id);
        $product=$this->product(['images'=>[$images->first()->id],'groups'=>[$group->id,$draft->id]]);
        $first=$this->getJson(route('products.existing-designs',$product->slug))->assertOk()->assertJsonCount(9,'data')->assertJsonPath('next_page',2);
        $second=$this->getJson(route('products.existing-designs', ['slug'=>$product->slug,'page'=>2]))->assertOk()->assertJsonCount(3,'data')->assertJsonPath('next_page',null);
        $ids=collect($first->json('data'))->merge($second->json('data'))->pluck('id');
        $this->assertCount(12,$ids->unique());
        $this->assertFalse($ids->contains($hidden->id)); $this->assertFalse($ids->contains($unassigned->id)); $this->assertFalse($ids->contains($draftImage->id));
        $this->getJson(route('products.existing-designs',['slug'=>$product->slug,'type'=>'groups']))->assertOk()->assertJsonCount(1,'data');
        $this->getJson(route('products.existing-designs',['slug'=>$product->slug,'group'=>$group->id,'q'=>'Design 12']))->assertOk()->assertJsonCount(1,'data');
        $product->update(['artwork_upload_enabled'=>false]);
        $this->getJson(route('products.existing-designs',$product->slug))->assertNotFound();
    }
    public function test_admin_updates_central_records_and_limits_group_covers(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'super_admin','is_active'=>true]),'admin');
        $group=$this->postJson(route('admin.media-library.designs.store'),['name'=>'Team','slug'=>'team','published'=>true])->assertOk()->json('data.id');
        $images=collect(range(1,11))->map(fn($n)=>$this->image($n,$group));
        $image=$images->first();
        Storage::fake('public'); Storage::disk('public')->put($image->path, 'test image bytes');
        $this->patchJson(route('admin.media-library.designs.update',$image),['name'=>'Renamed','alt_text'=>'Blue jersey','description'=>'Reusable design','slug'=>'renamed','tags'=>'team, jersey','published'=>true,'group_id'=>$group])->assertOk()->assertJsonPath('data.name','Renamed');
        $this->assertDatabaseHas('media_library_images',['id'=>$image->id,'name'=>'Renamed','design_group_id'=>$group,'alt_text'=>'Blue jersey']);
        $this->getJson(route('admin.media-library.designs.index',['type'=>'groups']))->assertOk()->assertJsonCount(3,'data.0.covers')->assertJsonPath('data.0.count',11);
        $this->getJson(route('admin.media-library.designs.index',['type'=>'images']))->assertOk()->assertJsonCount(9,'data');
        $this->getJson(route('admin.media-library.designs.index',['type'=>'groups','summary'=>1]))->assertOk()->assertJsonMissingPath('data.0.covers');
        $this->assertSame(['images'=>[$image->id],'groups'=>[$group]],ExistingDesigns::validateAssignments(json_encode(['images'=>[$image->id],'groups'=>[$group]])));
        $this->expectException(ValidationException::class); ExistingDesigns::validateAssignments('{"images":[999999]}');
    }
    public function test_design_upload_stores_per_image_metadata_and_group_membership(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['role'=>'super_admin','is_active'=>true]),'admin');
        $group=MediaDesignGroup::create(['name'=>'Team jerseys','slug'=>'team-jerseys','published'=>false]);
        $pixel=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jf1sAAAAASUVORK5CYII=');
        $result=$this->post(route('admin.media-library.store'),[
            'is_design'=>'1','category'=>'products','design_group_id'=>$group->id,
            'files'=>[\Illuminate\Http\UploadedFile::fake()->createWithContent('blue.png',$pixel),\Illuminate\Http\UploadedFile::fake()->createWithContent('red.png',$pixel)],
            'metadata'=>[['title'=>'Blue jersey','alt_text'=>'Blue team jersey','description'=>'Blue design','caption'=>'Front view','tags'=>'Jersey, Blue'],['title'=>'Red jersey','alt_text'=>'Red team jersey','tags'=>'Jersey, Red']],
        ],['Accept'=>'application/json'])->assertCreated()->assertJsonCount(2,'data');
        $image=MediaLibraryImage::findOrFail($result->json('data.0.id'));
        $this->assertDatabaseHas('media_library_images',['id'=>$image->id,'name'=>'Blue jersey','alt_text'=>'Blue team jersey','description'=>'Blue design','caption'=>'Front view','design_tags'=>'Jersey, Blue','design_group_id'=>$group->id,'is_design'=>true,'design_published'=>false]);
        $this->assertDatabaseHas('media_library_images',['id'=>$result->json('data.1.id'),'name'=>'Red jersey','design_tags'=>'Jersey, Red','design_group_id'=>$group->id]);
        $this->patchJson(route('admin.media-library.designs.update',$image),['name'=>'Blue jersey','alt_text'=>'Blue team jersey','slug'=>$image->design_slug,'published'=>false,'caption'=>'Updated caption','group_id'=>$group->id])->assertOk()->assertJsonPath('data.caption','Updated caption');
        $this->assertDatabaseHas('media_library_images',['id'=>$image->id,'caption'=>'Updated caption']);
    }
    public function test_cart_copies_only_assigned_published_designs_to_private_artwork_storage(): void
    {
        Storage::fake('public'); Storage::fake('local');
        $image=$this->image(1); $other=$this->image(2);
        Storage::disk('public')->put($image->path,'original artwork bytes');
        $product=['artwork_upload'=>['enabled'=>true,'required'=>true,'max_files'=>1],'existing_designs'=>['images'=>[$image->id],'groups'=>[]]];
        $controller=app(CartController::class); $method=new \ReflectionMethod($controller,'prepareArtworkPayload');
        $request=Request::create('/cart/items','POST',['configuration_json'=>json_encode(['artwork_mode'=>'existing','existing_design_id'=>$image->id])]);
        $request->setLaravelSession(app('session')->driver());
        $result=$method->invoke($controller,$request,$product);
        $this->assertCount(1,$result['files']); $this->assertSame($image->id,$result['files'][0]['gallery_design_id']);
        $this->assertSame('original artwork bytes',Storage::disk('local')->get($result['files'][0]['path']));
        Storage::disk('public')->assertExists($image->path);
        $request->merge(['configuration_json'=>json_encode(['artwork_mode'=>'existing','existing_design_id'=>$other->id])]);
        $this->expectException(ValidationException::class); $method->invoke($controller,$request,$product);
    }
}
