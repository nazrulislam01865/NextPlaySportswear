<?php

namespace Tests\Feature;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderArtworkPreviewTest extends TestCase
{
    use RefreshDatabase;

    /** Smallest valid 1x1 PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    public function test_owner_sees_preview_for_raster_artwork_and_download_for_every_file(): void
    {
        [$owner, $order, $item] = $this->orderWithArtwork();

        $page = $this->actingAsCustomer($owner)->get(route('account.orders.show', $order))->assertOk();
        $html = $page->getContent();

        $pngPreview = route('account.orders.configuration-file.preview', [$order, $item, 0]);
        $this->assertStringContainsString('src="'.$pngPreview.'"', $html);
        $this->assertStringContainsString('alt="Team Logo preview: team-logo.png"', $html);
        foreach ([0, 1, 2] as $index) {
            $this->assertStringContainsString('href="'.route('account.orders.configuration-file', [$order, $item, 'artwork', $index]).'"', $html);
        }
        $this->assertStringContainsString('aria-label="Download team-logo.png"', $html);
        $this->assertStringContainsString('aria-label="Download vector.svg"', $html);
        $this->assertStringContainsString('aria-label="Download brief.pdf"', $html);
        // SVG and PDF are download-only: no inline preview request is rendered for them.
        $this->assertStringNotContainsString(route('account.orders.configuration-file.preview', [$order, $item, 1]), $html);
        $this->assertStringNotContainsString(route('account.orders.configuration-file.preview', [$order, $item, 2]), $html);
        $this->assertStringContainsString('Preview not available for this file type. Download the file to view it.', $html);
        $page->assertDontSee('customer-artwork/');
    }

    public function test_verified_legacy_details_links_to_the_same_private_files_as_account_details(): void
    {
        [$owner, $order, $item] = $this->orderWithArtwork();
        $details = route('orders.details', $order->order_number);
        $preview = route('account.orders.configuration-file.preview', [$order, $item, 0]);
        $download = route('account.orders.configuration-file', [$order, $item, 'artwork', 2]);

        $this->get($details)->assertRedirect(route('orders.track'));
        $this->actingAsCustomer($this->customer())->get($details)->assertRedirect(route('orders.track'));
        $this->actingAsCustomer($owner)->get($details)->assertOk()
            ->assertSee($preview, false)->assertSee($download, false)
            ->assertSee('brief.pdf')->assertDontSee('customer-artwork/test/');
        $this->get($preview)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get($download)->assertDownload('brief.pdf');
    }

    public function test_old_single_file_records_link_to_private_files_but_name_only_history_does_not(): void
    {
        [$owner, $order, $item] = $this->orderWithArtwork();
        $details = route('orders.details', $order->order_number);
        $preview = route('account.orders.configuration-file.preview', [$order, $item, 0]);
        $download = route('account.orders.configuration-file', [$order, $item, 'artwork', 0]);
        $item->update(['customization' => [
            'artwork_original_name' => 'original-photo.jpe', 'artwork_path' => 'customer-artwork/test/team-logo.png',
        ]]);

        $this->actingAsCustomer($owner)->get($details)->assertOk()
            ->assertSee($preview, false)->assertSee($download, false);
        $this->get($preview)->assertOk()->assertHeader('Content-Type', 'image/png');
        $item->update(['customization' => ['artwork_original_name' => 'no-file-left.png']]);
        $this->get($details)->assertOk()->assertSee('no-file-left.png')
            ->assertDontSee($preview, false)->assertDontSee($download, false);
    }

    public function test_order_details_render_populated_and_empty_personalisation_rows(): void
    {
        [$owner, $order, $item] = $this->orderWithArtwork();
        $item->update(['customization' => [
            'configuration' => ['roster_enabled' => true, 'roster' => [
                ['size_label' => 'YXL', 'values' => ['player' => 'Fixture Player']],
                ['size_label' => 'YXL', 'values' => []],
            ]],
        ]]);

        foreach ([route('account.orders.show', $order), route('orders.details', $order->order_number)] as $url) {
            $this->actingAsCustomer($owner)->get($url)->assertOk()
                ->assertSee('Fixture Player')->assertSee('No individual details entered.');
        }
    }

    public function test_preview_streams_only_verified_raster_images_inline_with_private_headers(): void
    {
        [$owner, $order, $item] = $this->orderWithArtwork();
        $this->actingAsCustomer($owner);

        $response = $this->get(route('account.orders.configuration-file.preview', [$order, $item, 0]))->assertOk();
        $this->assertSame('image/png', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('sandbox', (string) $response->headers->get('Content-Security-Policy'));

        // SVG, PDF and an HTML payload disguised with a .png name/MIME never render inline.
        $this->get(route('account.orders.configuration-file.preview', [$order, $item, 1]))->assertNotFound();
        $this->get(route('account.orders.configuration-file.preview', [$order, $item, 2]))->assertNotFound();
        $this->get(route('account.orders.configuration-file.preview', [$order, $item, 3]))->assertNotFound();

        // The existing download response is unchanged and still available for every file.
        $download = $this->get(route('account.orders.configuration-file', [$order, $item, 'artwork', 0]));
        $download->assertDownload('team-logo.png');
        $this->assertSame('application/octet-stream', $download->headers->get('Content-Type'));
        $this->assertSame('nosniff', $download->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('no-store', (string) $download->headers->get('Cache-Control'));
        $this->get(route('account.orders.configuration-file', [$order, $item, 'artwork', 1]))->assertDownload('vector.svg');
        $this->get(route('account.orders.configuration-file', [$order, $item, 'artwork', 2]))->assertDownload('brief.pdf');
    }

    public function test_preview_enforces_ownership_order_item_pairing_and_storage_rules(): void
    {
        [$owner, $order, $item] = $this->orderWithArtwork();
        $other = $this->customer();
        $otherOrder = $this->orderFor($owner);
        $previewUrl = route('account.orders.configuration-file.preview', [$order, $item, 0]);

        $this->get($previewUrl)->assertRedirect();
        $this->actingAsCustomer($other)->get($previewUrl)->assertForbidden();

        $this->actingAsCustomer($owner);
        $this->get(route('account.orders.configuration-file.preview', [$otherOrder, $item, 0]))->assertNotFound();
        $this->get(route('account.orders.configuration-file.preview', [$order, $item, 99]))->assertNotFound();
        $this->get(str_replace('/preview', '', $previewUrl).'x/preview')->assertNotFound();

        $customization = (array) $item->customization;
        $customization['artwork_files'] = [
            ['path' => 'customer-artwork/../secrets/logo.png', 'original_name' => 'logo.png', 'mime_type' => 'image/png'],
            ['path' => 'customer-personalization/test/logo.png', 'original_name' => 'logo.png', 'mime_type' => 'image/png'],
            ['path' => 'customer-artwork/test/missing.png', 'original_name' => 'missing.png', 'mime_type' => 'image/png'],
        ];
        Storage::disk('local')->put('customer-personalization/test/logo.png', base64_decode(self::PNG));
        $item->update(['customization' => $customization]);

        foreach ([0, 1, 2] as $index) {
            $this->get(route('account.orders.configuration-file.preview', [$order, $item, $index]))->assertNotFound();
            $this->get(route('account.orders.configuration-file', [$order, $item, 'artwork', $index]))->assertNotFound();
        }
    }

    public function test_personalisation_download_is_unchanged(): void
    {
        [$owner, $order, $item] = $this->orderWithArtwork();

        $this->actingAsCustomer($owner)
            ->get(route('account.orders.configuration-file', [$order, $item, 'personalisation', 0]))
            ->assertDownload('player-logo.pdf');
    }

    /** @return array{0: User, 1: Order, 2: OrderItem} */
    private function orderWithArtwork(): array
    {
        Storage::fake('local');
        $owner = $this->customer();
        $order = $this->orderFor($owner);
        $item = $order->items->first();

        $disk = Storage::disk('local');
        $disk->put('customer-artwork/test/team-logo.png', base64_decode(self::PNG));
        $disk->put('customer-artwork/test/vector.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $disk->put('customer-artwork/test/brief.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $disk->put('customer-artwork/test/fake.png', '<html><body><script>alert(1)</script></body></html>');
        $disk->put('customer-personalization/test/player-logo.pdf', 'player logo');

        $item->update(['customization' => [
            'artwork_files' => [
                ['path' => 'customer-artwork/test/team-logo.png', 'original_name' => 'team-logo.png', 'mime_type' => 'image/png', 'artwork_field_key' => 'team_logo', 'artwork_field_label' => 'Team Logo'],
                ['path' => 'customer-artwork/test/vector.svg', 'original_name' => 'vector.svg', 'mime_type' => 'image/svg+xml'],
                ['path' => 'customer-artwork/test/brief.pdf', 'original_name' => 'brief.pdf', 'mime_type' => 'application/pdf'],
                ['path' => 'customer-artwork/test/fake.png', 'original_name' => 'fake.png', 'mime_type' => 'image/png'],
            ],
            'personalization_files' => [['path' => 'customer-personalization/test/player-logo.pdf', 'original_name' => 'player-logo.pdf']],
        ]]);

        return [$owner, $order, $item->fresh()];
    }

    private function actingAsCustomer(User $customer): static
    {
        $this->withSession([EnforceCustomerSessionVersion::SESSION_KEY => (int) $customer->auth_session_version]);

        return $this->actingAs($customer, 'web');
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => 'customer', 'is_active' => true]);
    }

    private function orderFor(User $customer): Order
    {
        $order = Order::query()->create([
            'user_id' => $customer->id,
            'order_number' => 'NP-'.Str::upper(Str::random(10)),
            'status' => 'pending_payment',
            'payment_status' => 'pending',
            'fulfillment_status' => 'unfulfilled',
            'currency' => 'USD',
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'subtotal' => 100,
            'customization_total' => 0,
            'discount_total' => 0,
            'shipping_total' => 10,
            'tax_total' => 5,
            'grand_total' => 115,
            'total_quantity' => 2,
            'placed_at' => now(),
        ]);
        OrderItem::query()->create([
            'order_id' => $order->id,
            'product_name' => 'Custom Team Jersey',
            'product_slug' => 'custom-team-jersey',
            'sku' => 'NP-JERSEY-1',
            'quantity' => 2,
            'unit_price' => 50,
            'customization_unit_price' => 0,
            'line_total' => 100,
            'customization' => [],
            'is_digital' => false,
        ]);

        return $order->fresh('items');
    }
}
