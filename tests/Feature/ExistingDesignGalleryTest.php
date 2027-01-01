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
        Storage::fake('public');
        $group=MediaDesignGroup::create(['name'=>'Team designs','slug'=>'team-designs','published'=>true]);
        $images=collect(range(1,12))->map(fn($n)=>$this->image($n,$group->id));
        foreach ($images as $image) Storage::disk('public')->put($image->path,'test image bytes');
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
        $this->getJson(route('products.existing-designs',$product->slug))->assertOk()->assertJsonCount(9,'data');
    }
    public function test_existing_design_visibility_is_automatic_and_assignments_survive(): void
    {
        Storage::fake('public');
        $image = $this->image(203);
        $assignments = ['images'=>[$image->id], 'groups'=>[]];
        $product = $this->product($assignments);
        $product->update(['existing_design_enabled'=>false]); // historical column must not gate this.
        $this->getJson(route('products.existing-designs',$product->slug))->assertOk()->assertJsonCount(0,'data');
        $this->withoutVite();
        $this->get(route('products.show',$product->slug))->assertOk()->assertDontSee('@click="setArtworkMode(\'existing\')"',false);
        Storage::disk('public')->put($image->path,'test image bytes');
        $this->getJson(route('products.existing-designs',$product->slug))->assertOk()->assertJsonPath('data.0.id',$image->id);
        $this->get(route('products.show',$product->slug))->assertOk()->assertSee('@click="setArtworkMode(\'existing\')"',false);
        $image->update(['design_published'=>false]);
        $this->getJson(route('products.existing-designs',$product->slug))->assertOk()->assertJsonCount(0,'data');
        $this->get(route('products.show',$product->slug))->assertOk()->assertDontSee('@click="setArtworkMode(\'existing\')"',false);
        $this->assertSame($assignments,$product->fresh()->existing_designs);
    }

    public function test_missing_existing_design_rejects_new_cart_selection(): void
    {
        Storage::fake('public'); Storage::fake('local');
        $image = $this->image(204);
        $product = ['artwork_upload'=>['enabled'=>true,'required'=>false,'max_files'=>1], 'existing_designs'=>['images'=>[$image->id],'groups'=>[]]];
        $request = Request::create('/cart/items','POST',['configuration_json'=>json_encode(['artwork_mode'=>'existing','existing_design_id'=>$image->id])]);
        $request->setLaravelSession(app('session')->driver());
        $method = new \ReflectionMethod(CartController::class,'prepareArtworkPayload');
        $this->expectException(ValidationException::class);
        $method->invoke(app(CartController::class),$request,$product);
    }

    public function test_empty_groups_and_unusable_assignments_do_not_render_the_gallery(): void
    {
        Storage::fake('public');
        $this->withoutVite();
        $group = MediaDesignGroup::create(['name'=>'Empty group','slug'=>'empty-group','published'=>true]);
        $missing=$this->image(205,$group->id);
        $ordinary=$this->image(206,$group->id); $ordinary->update(['is_design'=>false]);
        $placeholder=$this->image(207,$group->id);$placeholder->update(['path'=>'images/product-placeholder.svg']);
        $unpublished=$this->image(208,$group->id,false);
        $unrelated=$this->image(209);
        foreach ([$ordinary,$placeholder,$unpublished,$unrelated] as $row) Storage::disk('public')->put($row->path,'test image bytes');
        $product=$this->product(['images'=>[999999], 'groups'=>[$group->id]]);
        $url=route('products.existing-designs',$product->slug);
        $this->get(route('products.show',$product->slug))->assertOk()->assertDontSee('@click="setArtworkMode(\'existing\')"',false)->assertDontSeeText('No available designs found.')->assertSeeText('Upload Your Design')->assertSeeText('Get Design Help');
        $this->getJson($url)->assertOk()->assertJsonCount(0,'data');
        $this->getJson($url.'?type=groups')->assertOk()->assertJsonCount(0,'data');
        Storage::disk('public')->put($missing->path,'test image bytes');
        $this->get(route('products.show',$product->slug))->assertOk()->assertSee('@click="setArtworkMode(\'existing\')"',false);
        $this->getJson($url)->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.id',$missing->id);
        $this->getJson($url.'?type=groups')->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.id',$group->id);
        $product->update(['existing_designs'=>[]]);
        $this->get(route('products.show',$product->slug))->assertOk()->assertDontSee('@click="setArtworkMode(\'existing\')"',false);
    }

    public function test_gallery_paging_skips_empty_legacy_pages_without_hiding_a_valid_design(): void
    {
        Storage::fake('public');
        $groups=[];
        foreach(range(1,9) as $index){
            $group=MediaDesignGroup::create(['name'=>'Missing group '.$index,'slug'=>'missing-group-'.$index,'published'=>true]);
            $groups[]=$group->id;
        }
        $working=MediaDesignGroup::create(['name'=>'Working group','slug'=>'working-group','published'=>true]);
        $groups[]=$working->id;
        $valid=$this->image(220,$working->id);
        Storage::disk('public')->put($valid->path,'valid test image bytes');
        foreach($groups as $index=>$groupId) $this->image(221+$index,$groupId);
        $product=$this->product(['groups'=>$groups,'images'=>[]]);
        $url=route('products.existing-designs',$product->slug);
        $this->getJson($url)->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.id',$valid->id)->assertJsonPath('next_page',null);
        $this->getJson($url.'?type=groups')->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.id',$working->id)->assertJsonPath('next_page',null);
    }

    public function test_storefront_design_preview_uses_original_and_grid_uses_thumbnail(): void
    {
        Storage::fake('public');
        $image = $this->image(200);
        Storage::disk('public')->put($image->path,'original image bytes');
        Storage::disk('public')->put('media-library/test/thumb-200.webp','thumbnail bytes');
        $image->update(['design_thumbnail_path' => 'media-library/test/thumb-200.webp']);
        $product = $this->product(['images' => [$image->id], 'groups' => []]);
        $this->getJson(route('products.existing-designs', $product->slug))->assertOk()
            ->assertJsonPath('data.0.url', \App\Support\PublicMedia::storedPathUrl($image->design_thumbnail_path))
            ->assertJsonPath('data.0.preview_url', $image->publicUrl());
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
        $this->assertSame(['images'=>[],'groups'=>[$group]],ExistingDesigns::validateAssignments(json_encode(['images'=>[$image->id],'groups'=>[$group]])));
        $this->expectException(ValidationException::class); ExistingDesigns::validateAssignments('{"images":[999999]}');
    }
    public function test_admin_design_search_is_case_insensitive_and_matches_group_members(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'super_admin','is_active'=>true]),'admin');
        $group=MediaDesignGroup::create(['name'=>'Team Collection','slug'=>'team-collection','published'=>true]);
        $image=$this->image(100,$group->id);
        $image->update(['name'=>'Blue Lightning','alt_text'=>'Ocean Jersey','design_tags'=>'Sports, 100% Cotton','original_filename'=>'BLUE-file.png']);
        $this->image(101);
        foreach (['bLuE LiGhT','OCEAN','100% cotton','BLUE-FILE','TEAM COLLECTION'] as $search) {
            $this->getJson(route('admin.media-library.designs.index',['type'=>'images','q'=>$search]))->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.id',$image->id);
        }
        $this->getJson(route('admin.media-library.designs.index',['type'=>'groups','q'=>'bLuE LiGhT']))->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.id',$group->id);
        $this->getJson(route('admin.media-library.designs.index',['type'=>'images','q'=>'100_ cotton']))->assertOk()->assertJsonCount(0,'data');
        $this->getJson(route('admin.media-library.designs.index',['type'=>'images','q'=>'blue','ids'=>[999999]]))->assertOk()->assertJsonCount(0,'data');
    }

    public function test_gallery_picker_excludes_missing_ordinary_images_without_deleting_records(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['role'=>'super_admin','is_active'=>true]),'admin');
        $valid=$this->image(110); $valid->update(['is_design'=>false]);
        $missing=$this->image(111); $missing->update(['is_design'=>false]);
        $design=$this->image(112,null,false);
        Storage::disk('public')->put($valid->path,'example');
        $this->getJson(route('admin.media-library.designs.index',['type'=>'images']))->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.id',$design->id);
        $result=$this->getJson(route('admin.media-library.designs.index',['type'=>'gallery']))->assertOk()->assertJsonCount(2,'data');
        $this->assertEqualsCanonicalizing([$valid->id,$design->id],array_column($result->json('data'),'id'));
        $this->assertDatabaseHas('media_library_images',['id'=>$missing->id]);
    }

    public function test_mixed_library_contains_media_and_groups_with_one_shared_page_and_assigned_filter(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['role'=>'super_admin','is_active'=>true]),'admin');
        $group=MediaDesignGroup::create(['name'=>'Blue Collection','slug'=>'mixed-blue','published'=>false]);
        $member=$this->image(130,$group->id,false);
        $member->update(['name'=>'Ocean Jersey']);
        $ordinary=$this->image(131,null,false);
        $ordinary->update(['name'=>'Blue Gallery Image','is_design'=>false]);
        Storage::disk('public')->put($ordinary->path,'media bytes');
        $missing=$this->image(132,null,false);$missing->update(['is_design'=>false]);
        $unsupported=$this->image(133,null,false);$unsupported->update(['is_design'=>false,'mime_type'=>'image/gif']);
        foreach(range(140,151) as $n) $this->image($n);
        $url=route('admin.media-library.designs.index');
        $first=$this->getJson($url.'?type=mixed')->assertOk()->assertJsonCount(9,'data')->assertJsonPath('next_page',2);
        $second=$this->getJson($url.'?type=mixed&page=2')->assertOk();
        $entries=collect($first->json('data'))->merge($second->json('data'));
        $this->assertCount($entries->count(),$entries->map(fn($e)=>$e['kind'].'-'.$e['id'])->unique());
        $assigned=$this->getJson(route('admin.media-library.designs.index',['type'=>'mixed','assigned'=>1,'image_ids'=>[$ordinary->id],'group_ids'=>[$group->id]]))->assertOk()->assertJsonCount(2,'data');
        $this->assertEqualsCanonicalizing(['images-'.$ordinary->id,'groups-'.$group->id],collect($assigned->json('data'))->map(fn($e)=>$e['kind'].'-'.$e['id'])->all());
        $matches=$this->getJson(route('admin.media-library.designs.index',['type'=>'mixed','q'=>'oCeAn jErSeY']))->assertOk()->assertJsonCount(2,'data');
        $this->assertEqualsCanonicalizing(['images','groups'],array_column($matches->json('data'),'kind'));
        $this->getJson(route('admin.media-library.designs.index',['type'=>'mixed','assigned'=>1]))->assertOk()->assertJsonCount(0,'data');
        $unavailable=$this->getJson(route('admin.media-library.designs.index',['type'=>'mixed','assigned'=>1,'image_ids'=>[$missing->id,$unsupported->id]]))->assertOk()->assertJsonCount(2,'data');
        $this->assertSame([false,false],array_column($unavailable->json('data'),'assignable'));
    }

    public function test_assignable_gallery_image_and_published_group_members_reach_storefront(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['role'=>'super_admin','is_active'=>true]),'admin');
        $group=MediaDesignGroup::create(['name'=>'Team group','slug'=>'repair-team','published'=>true]);
        $member=$this->image(160,$group->id,false);
        $missing=$this->image(161,$group->id,false);
        $ordinary=$this->image(162,null,false);$ordinary->update(['is_design'=>false,'design_slug'=>null]);
        $unrelated=$this->image(163,null,false);
        Storage::disk('public')->put($member->path,'member image bytes');
        Storage::disk('public')->put($ordinary->path,'ordinary gallery bytes');
        $this->patchJson(route('admin.media-library.designs.update',$ordinary),['published'=>true])->assertOk()->assertJsonPath('data.is_design',true);
        $assignments=ExistingDesigns::validateAssignments(json_encode(['images'=>[$ordinary->id],'groups'=>[$group->id]]));
        $product=$this->product($assignments);
        $url=route('products.existing-designs',$product->slug);
        $this->getJson($url)->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.id',$ordinary->id);
        $this->patchJson(route('admin.media-library.designs.group-update',$group),['published'=>true,'publish_members'=>true])->assertOk()->assertJsonPath('data.skipped_count',1);
        $visible=$this->getJson($url)->assertOk()->assertJsonCount(2,'data');
        $this->assertEqualsCanonicalizing([$member->id,$ordinary->id],array_column($visible->json('data'),'id'));
        $this->assertDatabaseHas('media_library_images',['id'=>$missing->id,'design_published'=>false]);
        $this->assertDatabaseHas('media_library_images',['id'=>$unrelated->id,'design_published'=>false]);
        $this->patchJson(route('admin.media-library.designs.update',$member),['published'=>false])->assertOk();
        $this->getJson($url)->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.id',$ordinary->id);
    }

    public function test_status_only_update_preserves_metadata_and_validates_original(): void
    {
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['role'=>'super_admin','is_active'=>true]),'admin');
        $group=MediaDesignGroup::create(['name'=>'Team','slug'=>'team','description'=>'Keep description','published'=>false]);
        $image=$this->image(120,$group->id,false);
        $image->update(['description'=>'Keep image description','design_tags'=>'Team']);
        $url=route('admin.media-library.designs.update',$image);
        $this->patchJson($url,['published'=>true])->assertUnprocessable()
            ->assertJsonValidationErrors('published');
        $this->assertDatabaseHas('media_library_images',['id'=>$image->id,'design_published'=>false]);
        Storage::disk('public')->put($image->path,'example');
        $this->patchJson($url,['published'=>true])->assertOk()->assertJsonPath('data.published',true);
        $this->assertDatabaseHas('media_library_images',['id'=>$image->id,'name'=>$image->name,'description'=>'Keep image description','design_tags'=>'Team','design_group_id'=>$group->id]);
        $this->patchJson($url,['published'=>false])->assertOk()->assertJsonPath('data.published',false);
        $this->patchJson(route('admin.media-library.designs.group-update',$group),['published'=>true])->assertOk()->assertJsonPath('data.published',true);
        $this->assertDatabaseHas('media_design_groups',['id'=>$group->id,'slug'=>'team','description'=>'Keep description']);
    }

    public function test_slugs_are_generated_by_backend_and_preserved_when_editing(): void
    {
        $this->actingAs(User::factory()->create(['role'=>'super_admin','is_active'=>true]),'admin');
        $payload=['name'=>'Blue Jersey','tags'=>'Jersey, Teamwear','published'=>false];
        $first=$this->postJson(route('admin.media-library.designs.store'),$payload)->assertOk()->json('data');
        $second=$this->postJson(route('admin.media-library.designs.store'),$payload+['slug'=>'client-controlled'])->assertOk()->json('data');
        $this->assertMatchesRegularExpression('/^blue-jersey-[a-z0-9]{12}$/',$first['slug']);
        $this->assertMatchesRegularExpression('/^blue-jersey-[a-z0-9]{12}$/',$second['slug']);
        $this->assertNotSame($first['slug'],$second['slug']);
        $this->patchJson(route('admin.media-library.designs.group-update',$first['id']),['name'=>'Renamed collection','published'=>false,'tags'=>'Blue, Jersey','slug'=>'client-controlled'])->assertOk()->assertJsonPath('data.slug',$first['slug']);
        Storage::fake('public');
        $image=$this->image(90,null,false);
        $image->update(['design_slug'=>null,'is_design'=>false]);
        $imagePayload=['name'=>'Ocean Jersey','alt_text'=>'Ocean blue jersey','published'=>false,'tags'=>'Jersey, Blue'];
        $created=$this->patchJson(route('admin.media-library.designs.update',$image),$imagePayload)->assertOk()->json('data');
        $this->assertMatchesRegularExpression('/^ocean-jersey-[a-z0-9]{12}$/',$created['slug']);
        $this->patchJson(route('admin.media-library.designs.update',$image),array_replace($imagePayload,['name'=>'New image name','slug'=>'client-controlled']))->assertOk()->assertJsonPath('data.slug',$created['slug']);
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
    public function test_group_assignment_takes_precedence_over_direct_assignment(): void
    {
        $group=MediaDesignGroup::create(['name'=>'Team group','slug'=>'team-precedence','published'=>true]);
        $member=$this->image(180,$group->id);
        $other=$this->image(181);
        $assignments=['images'=>[$member->id,$other->id],'groups'=>[$group->id]];
        $this->assertSame(['images'=>[$other->id],'groups'=>[$group->id]],ExistingDesigns::validateAssignments(json_encode($assignments)));
        $this->assertEqualsCanonicalizing([$member->id,$other->id],ExistingDesigns::available($assignments)->pluck('id')->all());
        $group->update(['published'=>false]);
        // Legacy overlaps cannot bypass the group publication state.
        $this->assertSame([$other->id],ExistingDesigns::available($assignments)->pluck('id')->all());
        $this->assertSame([$member->id],ExistingDesigns::available(['images'=>[$member->id],'groups'=>[]])->pluck('id')->all());
    }

    public function test_grouped_selection_is_retained_in_order_artwork_snapshot(): void
    {
        Storage::fake('public'); Storage::fake('local');
        $group=MediaDesignGroup::create(['name'=>'Order group','slug'=>'order-group','published'=>true]);
        $image=$this->image(182,$group->id);
        Storage::disk('public')->put($image->path,'group artwork bytes');
        $product=['artwork_upload'=>['enabled'=>true,'required'=>true,'max_files'=>1],'existing_designs'=>['images'=>[],'groups'=>[$group->id]]];
        $request=Request::create('/cart/items','POST',['configuration_json'=>json_encode(['artwork_mode'=>'existing','existing_design_id'=>$image->id])]);
        $request->setLaravelSession(app('session')->driver());
        $method=new \ReflectionMethod(CartController::class,'prepareArtworkPayload');
        $result=$method->invoke(app(CartController::class),$request,$product);
        $this->assertCount(1,$result['files']);
        $file=$result['files'][0];
        $this->assertSame($image->id,$file['gallery_design_id']);
        $sanitize=new \ReflectionMethod(\App\Services\Cart\CartService::class,'sanitizeCustomization');
        $customization=$sanitize->invoke(app(\App\Services\Cart\CartService::class),['configuration_json'=>$request->input('configuration_json'),'artwork_files'=>$result['files']],$product);
        $this->assertSame($file,$customization['artwork_files'][0]);
        $snapshot=app(\App\Services\Order\OrderProductSnapshotFactory::class)->makeFallback($product,$customization);
        $this->assertSame($file,data_get($snapshot,'selected_configuration.artwork.files.0'));
        $this->assertSame('group artwork bytes',Storage::disk('local')->get($file['path']));
        $group->update(['published'=>false]);
        $request->merge(['configuration_json'=>json_encode(['artwork_mode'=>'existing']),'retained_artwork_json'=>json_encode([$file['path']])]);
        $retained=$method->invoke(app(CartController::class),$request,$product,$result['files']);
        $this->assertSame($file,$retained['files'][0]);
        $request->merge(['retained_artwork_json'=>'[]']);
        $this->expectException(ValidationException::class);
        $method->invoke(app(CartController::class),$request,$product,$result['files']);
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
