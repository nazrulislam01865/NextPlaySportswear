<?php

namespace Tests\Feature\Storefront;

use App\Models\MediaLibraryImage;
use App\Models\Product;
use App\Models\ProductDetailUiSetting;
use App\Models\User;
use App\Support\ProductStorefrontUi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class DesignArtworkCopyIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function product(bool $existing = true): Product
    {
        Storage::fake('public');
        $design = MediaLibraryImage::create(['name' => 'Custom game jersey', 'path' => 'media-library/test/jersey.png', 'mime_type'=>'image/png', 'is_design' => true, 'design_published' => true]);
        Storage::disk('public')->put($design->path,'test design bytes');
        return Product::create([
            'currency' => 'USD',
            'name' => 'Game jersey', 'slug' => 'artwork-copy-jersey', 'sku' => 'QA-ART-COPY',
            'status' => 'active', 'is_active' => true, 'is_customizable' => true, 'base_price' => 20,
            'artwork_upload_enabled' => true, 'artwork_upload_required' => false,
            'artwork_upload_title' => 'Print-ready image', 'artwork_upload_description' => 'Our artwork team accepts a PDF.',
            'artwork_upload_max_files' => 2, 'artwork_upload_max_file_size_mb' => 4, 'artwork_upload_accepted_types' => 'pdf',
            'existing_design_enabled' => false, 'existing_designs' => ['images' => $existing ? [$design->id] : [], 'groups' => []],
        ]);
    }

    public function test_admin_copy_survives_inside_the_updated_artwork_step(): void
    {
        $this->withoutVite();
        $product = $this->product();
        $custom = [
            'artwork_step_title'=>'Our team artwork', 'artwork_step_description'=>'Personal instructions for our teams.',
            'artwork_upload_tab_title'=>'Send designs', 'artwork_upload_tab_description'=>'Use a print-ready file.',
            'artwork_existing_tab_title'=>'Team gallery', 'artwork_existing_tab_description'=>'Choose from team designs.',
            'artwork_help_tab_title'=>'Ask our artists', 'artwork_help_tab_description'=>'Talk to the art department.',
            'artwork_drop_title'=>'Drop your team file', 'artwork_browse_text'=>'Choose a team file',
            'artwork_next_title'=>'Next for artwork', 'artwork_next_lines'=>'Our staff will review your PDF.',
            'artwork_help_next_title'=>'Next for design help', 'artwork_help_next_lines'=>'Our artists will review your brief.',
        ];
        $admin=User::factory()->create(['role'=>'super_admin','is_active'=>true]);
        $this->actingAs($admin, 'admin')->put(route('admin.product-detail-controls.update'), ['settings'=>$custom])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.product-detail-controls.edit'));
        $response=$this->get(route('products.show',$product->slug))->assertOk();
        foreach($custom as $key=>$text){
            $this->assertSame($text,ProductDetailUiSetting::findOrFail(1)->settings[$key]);
            $response->assertSeeText($text);
        }
        $response->assertSeeText('Next: Our team artwork')->assertSeeText('Back: Our team artwork')
            ->assertSeeText('Available Designs')->assertSeeText('Select a design for your product.')
            ->assertSeeText('Upload Your Artwork')->assertSeeText('Print-ready image')->assertSeeText('Our artwork team accepts a PDF.')
            ->assertSeeText('Up to 4 MB per file · Maximum 2 files')->assertSeeText('Tell Us About Your Design')
            ->assertSeeText('Continue to Production & Shipping')->assertSeeText('Price Summary');
    }

    public static function artworkInstallations(): array
    {
        return ['no saved copy' => [false], 'previously saved shipped defaults' => [true]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('artworkInstallations')]
    public function test_artwork_section_uses_the_exact_prototype_words_on_the_real_product(bool $legacy): void
    {
        $this->withoutVite();
        $product = $this->product();
        $old = [
            'artwork_step_title'=>'Artwork & Design Instructions',
            'artwork_step_description'=>'Add your design files, choose from existing designs, or request our design support.',
            'artwork_existing_tab_title'=>'Use Existing Design', 'artwork_existing_tab_description'=>'Choose from the designs.',
            'artwork_upload_tab_title'=>'Upload Artwork', 'artwork_upload_tab_description'=>'Upload your files for us to review.',
            'artwork_help_tab_title'=>'Need Help with Artwork?', 'artwork_help_tab_description'=>'Our design team will assist you.',
            'artwork_drop_title'=>'Drag & drop files here', 'artwork_browse_text'=>'or click to browse',
        ];
        if ($legacy) {
            ProductDetailUiSetting::query()->updateOrCreate(['id'=>1], ['settings'=>$old]);
        }
        ProductStorefrontUi::flushCache();
        $response = $this->get(route('products.show',$product->slug))->assertOk();
        $response->assertSeeTextInOrder([
            'Design & Artwork', 'Choose how you would like your product to be designed.',
            'Use Our Design', 'Choose one of our available designs and make it yours.',
            'Upload Your Design', 'Already have a design? Upload your artwork files.',
            'Get Design Help', 'Let our design team help bring your ideas to life.',
            'Available Designs', 'Select a design for your product.',
        ])->assertSeeText('Drag and drop your files here')->assertSeeText('or browse files')
            ->assertSeeText('Our team will review and prepare your artwork for approval. Production will only begin once you have approved the final design.')
            ->assertDontSeeText('Need Help with Artwork?')->assertDontSeeText('Choose from the designs.');
        if ($legacy) {
            $this->assertSame($old,ProductDetailUiSetting::findOrFail(1)->settings);
        }
    }

    public function test_no_assigned_design_removes_the_tab_and_gallery(): void
    {
        $this->withoutVite();
        $product=$this->product(false);
        $response=$this->get(route('products.show',$product->slug))->assertOk();
        $response->assertDontSeeText('Available Designs')
            ->assertDontSee('@click="setArtworkMode(\'existing\')"',false)
            ->assertSeeText(ProductStorefrontUi::defaults()['artwork_upload_tab_title'])
            ->assertSeeText(ProductStorefrontUi::defaults()['artwork_help_tab_title']);
    }
}
