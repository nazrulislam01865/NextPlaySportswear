<?php

namespace Tests\Feature\Storefront;

use App\Models\MediaLibraryImage;
use App\Models\Product;
use App\Models\ShoppingCartItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class DesignArtworkCartModesTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->withCookie(config('session.cookie'), Str::random(40));
        $this->product = Product::query()->create([
            'name' => 'Design test jersey', 'slug' => 'design-qa-jersey', 'sku' => 'DESIGN-QA',
            'status' => 'active', 'is_active' => true, 'published_at' => now()->subDay(),
            'base_price' => 20, 'currency' => 'USD', 'minimum_quantity' => 1, 'track_inventory' => false,
            'product_profile' => 'bag', 'is_customizable' => false, 'jersey_roster_enabled' => false,
            'shipping_methods_enabled' => false, 'production_methods_enabled' => false,
            'artwork_upload_enabled' => true, 'artwork_upload_required' => true,
            'artwork_upload_accepted_types' => 'png', 'artwork_upload_max_files' => 2,
        ]);
    }

    private function pixel(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jf1sAAAAASUVORK5CYII=', true);
    }

    private function payload(string $mode, array $configuration = [], array $fields = []): array
    {
        return [
            'product_slug' => $this->product->slug, 'quantity' => 2,
            'configuration_json' => json_encode(['artwork_mode' => $mode] + $configuration, JSON_THROW_ON_ERROR),
        ] + $fields;
    }

    private function assertPrivatePng(array $file, string $name, string $purpose): void
    {
        $this->assertSame($purpose, $file['purpose']);
        $this->assertSame($name, $file['original_name']);
        $this->assertStringStartsWith('customer-artwork/', $file['path']);
        $this->assertSame($this->pixel(), Storage::disk('local')->get($file['path']));
        Storage::disk('public')->assertMissing($file['path']);
    }

    public function test_get_design_help_saves_and_edits_the_brief_without_turning_a_reference_into_print_artwork(): void
    {
        $this->post(route('cart.items.store'), $this->payload('help', [
            'artwork_help_notes' => 'Navy and cream, team crest on the sleeve.',
        ], ['artwork_reference_files' => [UploadedFile::fake()->createWithContent('reference.png', $this->pixel())]]))
            ->assertSessionHasNoErrors()->assertRedirect(route('cart.index'));
        $line = ShoppingCartItem::query()->sole();
        $file = $line->customization['artwork_files'][0];
        $this->assertPrivatePng($file, 'reference.png', 'reference');
        $this->assertSame('help', data_get($line->customization, 'configuration.artwork_help.mode'));
        $this->assertSame('Navy and cream, team crest on the sleeve.', data_get($line->customization, 'configuration.artwork_help.notes'));
        $this->assertEquals(40, $line->line_subtotal);
        $this->get(route('cart.items.artwork.show', [$line->item_key, 0]))->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->patch(route('cart.items.options.update', $line->item_key), $this->payload('help', [
            'artwork_help_notes' => 'Move the crest to the back.',
        ], ['retained_artwork_json' => json_encode([$file['path']], JSON_THROW_ON_ERROR)]))
            ->assertSessionHasNoErrors()->assertRedirect(route('cart.index'));
        $edited = ShoppingCartItem::query()->sole();
        $this->assertSame($file['path'], data_get($edited->customization, 'artwork_files.0.path'));
        $this->assertSame('reference', data_get($edited->customization, 'artwork_files.0.purpose'));
        $this->assertSame('Move the crest to the back.', data_get($edited->customization, 'configuration.artwork_help.notes'));
        $this->assertEquals(40, $edited->line_subtotal);
    }

    public function test_design_help_needs_no_reference_attachment_and_the_saved_line_can_be_reconfigured_for_production_artwork(): void
    {
        $description = str_repeat('A', 500);
        $this->post(route('cart.items.store'), $this->payload('help', ['artwork_help_notes' => $description]))
            ->assertSessionHasNoErrors()->assertRedirect(route('cart.index'));
        $line = ShoppingCartItem::query()->sole();
        $this->assertSame([], $line->customization['artwork_files']);
        $this->assertSame($description, data_get($line->customization, 'configuration.artwork_help.notes'));

        $this->patch(route('cart.items.options.update', $line->item_key), $this->payload('upload', [], [
            'retained_artwork_json' => '[]',
            'artwork_files' => [UploadedFile::fake()->createWithContent('final.png', $this->pixel())],
        ]))->assertSessionHasNoErrors()->assertRedirect(route('cart.index'));
        $edited = ShoppingCartItem::query()->sole();
        $this->assertSame('upload', data_get($edited->customization, 'configuration.artwork_help.mode'));
        $this->assertSame('', data_get($edited->customization, 'configuration.artwork_help.notes'));
        $this->assertCount(1, $edited->customization['artwork_files']);
        $this->assertPrivatePng($edited->customization['artwork_files'][0], 'final.png', 'artwork');
        $this->assertEquals(40, $edited->line_subtotal);
    }

    private function referenceBatch(int $count, string $prefix = 'ref'): array
    {
        return array_map(fn (int $i) => UploadedFile::fake()->createWithContent("{$prefix}-{$i}.png", $this->pixel()), range(1, $count));
    }

    public function test_fifteen_design_help_references_survive_cart_refresh_and_owner_edit_but_a_sixteenth_is_rejected(): void
    {
        $help = ['artwork_help_notes' => 'Use these crest references.'];
        $this->post(route('cart.items.store'), $this->payload('help', $help, ['artwork_reference_files' => $this->referenceBatch(15)]))
            ->assertSessionHasNoErrors()->assertRedirect(route('cart.index'));
        $line = ShoppingCartItem::query()->sole();
        $this->get(route('cart.index'))->assertOk();
        $files = $line->fresh()->customization['artwork_files'];
        $this->assertCount(15, $files);
        $this->assertSame(['reference'], array_values(array_unique(array_column($files, 'purpose'))));
        $this->assertPrivatePng($files[14], 'ref-15.png', 'reference');
        $this->get(route('cart.items.artwork.show', [$line->item_key, 14]))
            ->assertOk()->assertHeader('Content-Type', 'image/png');

        $paths = array_column($files, 'path');
        $this->patch(route('cart.items.options.update', $line->item_key), $this->payload('help', $help, [
            'retained_artwork_json' => json_encode($paths, JSON_THROW_ON_ERROR),
            'artwork_reference_files' => $this->referenceBatch(1, 'excess'),
        ]))->assertSessionHasErrors('artwork_reference_files');
        $this->assertSame($paths, array_column($line->fresh()->customization['artwork_files'], 'path'));
        $this->assertCount(15, Storage::disk('local')->allFiles('customer-artwork'));

        // The list sent back by the edit screen explicitly deselects one old file.
        $removed = array_shift($paths);
        $this->patch(route('cart.items.options.update', $line->item_key), $this->payload('help', $help, [
            'retained_artwork_json' => json_encode($paths, JSON_THROW_ON_ERROR),
            'artwork_reference_files' => $this->referenceBatch(1, 'replacement'),
        ]))->assertSessionHasNoErrors()->assertRedirect(route('cart.index'));
        $edited = ShoppingCartItem::query()->sole();
        $afterFiles = $edited->customization['artwork_files'];
        $this->assertCount(15, $afterFiles);
        $this->assertNotContains($removed, array_column($afterFiles, 'path'));
        $this->assertPrivatePng($afterFiles[14], 'replacement-1.png', 'reference');
        $this->assertEquals(40, $edited->line_subtotal);
        // A different guest session cannot open even the last saved reference.
        $this->withCookie(config('session.cookie'), Str::random(40))
            ->get(route('cart.items.artwork.show', [$edited->item_key, 14]))->assertNotFound();
    }

    public function test_reference_allowance_does_not_widen_production_file_limits_or_per_reference_size(): void
    {
        $help = ['artwork_help_notes' => 'Crest ideas.'];
        $this->post(route('cart.items.store'), $this->payload('help', $help, ['artwork_reference_files' => $this->referenceBatch(16)]))
            ->assertSessionHasErrors('artwork_reference_files');
        $tooLarge = UploadedFile::fake()->createWithContent('large.png', $this->pixel())->size(10241);
        $this->post(route('cart.items.store'), $this->payload('help', $help, ['artwork_reference_files' => [$tooLarge]]))
            ->assertSessionHasErrors('artwork_reference_files.0');
        // This product allows two production files, even though it allows fifteen references in Help.
        $this->post(route('cart.items.store'), $this->payload('upload', [], ['artwork_files' => $this->referenceBatch(3)]))
            ->assertSessionHasErrors('artwork_files');
        $this->post(route('cart.items.store'), $this->payload('help', $help, [
            'artwork_files' => $this->referenceBatch(1, 'production'),
            'artwork_reference_files' => $this->referenceBatch(15),
        ]))->assertSessionHasErrors('artwork_reference_files');
        $this->assertDatabaseCount('shopping_cart_items', 0);
        $this->assertCount(0, Storage::disk('local')->allFiles('customer-artwork'));
    }

    public function test_design_help_requires_a_description_and_enforces_reference_rules_without_creating_a_cart_line(): void
    {
        foreach (['', str_repeat('x', 501)] as $description) {
            $this->post(route('cart.items.store'), $this->payload('help', ['artwork_help_notes'=>$description]))
                ->assertSessionHasErrors('artwork_help_notes');
        }
        $this->post(route('cart.items.store'), $this->payload('help', ['artwork_help_notes'=>'Add a crest.'], [
            'artwork_reference_files'=>[UploadedFile::fake()->createWithContent('notes.txt', 'Plain text')],
        ]))->assertSessionHasErrors('artwork_reference_files.0');
        $this->post(route('cart.items.store'), $this->payload('upload', [], [
            'artwork_reference_files'=>[UploadedFile::fake()->createWithContent('ref.png', $this->pixel())],
        ]))->assertSessionHasErrors('artwork_reference_files');
        $this->assertDatabaseCount('shopping_cart_items', 0);
        $this->assertCount(0, Storage::disk('local')->allFiles('customer-artwork'));
    }

    public function test_upload_your_design_enforces_product_file_rules_and_saves_the_customer_file_privately(): void
    {
        $this->post(route('cart.items.store'), $this->payload('upload'))->assertSessionHasErrors('artwork_files');
        $this->post(route('cart.items.store'), $this->payload('upload', [], [
            'artwork_files'=>[UploadedFile::fake()->createWithContent('team.png', $this->pixel())],
        ]))->assertSessionHasNoErrors()->assertRedirect(route('cart.index'));
        $line = ShoppingCartItem::query()->sole();
        $this->assertSame('upload', data_get($line->customization, 'configuration.artwork_help.mode'));
        $this->assertPrivatePng($line->customization['artwork_files'][0], 'team.png', 'artwork');
        $this->assertEquals(40, $line->line_subtotal);
    }

    public function test_use_our_design_saves_a_private_snapshot_of_a_published_assigned_design(): void
    {
        $design = MediaLibraryImage::query()->create([
            'name'=>'Home jersey', 'alt_text'=>'Home jersey', 'path'=>'media-library/design-qa/home.png',
            'mime_type'=>'image/png', 'is_design'=>true, 'design_published'=>true,
            'design_slug'=>'qa-home-jersey', 'category'=>'products', 'source'=>'upload',
        ]);
        Storage::disk('public')->put($design->path, $this->pixel());
        $this->product->update(['existing_design_enabled'=>false, 'artwork_upload_enabled'=>false, 'existing_designs'=>['images'=>[$design->id], 'groups'=>[]]]);
        $this->getJson(route('products.existing-designs', $this->product->slug))->assertOk()->assertJsonPath('data.0.id', $design->id);
        $this->post(route('cart.items.store'), $this->payload('existing', ['existing_design_id'=>$design->id]))
            ->assertSessionHasNoErrors()->assertRedirect(route('cart.index'));
        $line = ShoppingCartItem::query()->sole();
        $file = $line->customization['artwork_files'][0];
        $this->assertSame('existing', data_get($line->customization, 'configuration.artwork_help.mode'));
        $this->assertEquals($design->id, $file['gallery_design_id']);
        $this->assertPrivatePng($file, 'Home jersey.png', 'artwork');
        $this->assertNotSame($design->path, $file['path']);
        $this->assertEquals(40, $line->line_subtotal);
        $this->post(route('cart.items.store'), $this->payload('upload',[],['artwork_files'=>[UploadedFile::fake()->createWithContent('not-allowed.png',$this->pixel())]]))
            ->assertSessionHasErrors('artwork_files');
        $design->update(['design_published'=>false]);
        $this->post(route('cart.items.store'), $this->payload('existing',['existing_design_id'=>$design->id]))
            ->assertSessionHasErrors('artwork_files');
        $this->assertDatabaseCount('shopping_cart_items',1);
        $this->assertPrivatePng($line->fresh()->customization['artwork_files'][0], 'Home jersey.png', 'artwork');

    }
}
