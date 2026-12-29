<?php

namespace Tests\Feature;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\Order;
use App\Models\OrderDownload;
use App\Models\OrderItem;
use App\Models\OrderShipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_historic_order_and_invoice_use_the_persisted_currency_not_the_shopping_region(): void
    {
        $owner = $this->customer();
        $order = $this->orderFor($owner, ['currency' => 'GBP', 'status' => 'design_review', 'payment_status' => 'paid']);
        $this->actingAsCurrentCustomer($owner)->withSession([
            \App\Support\MarketContext::SESSION_KEY => 'USD',
        ]);
        $snapshot = app(\App\Services\Order\OrderExperienceService::class)->orderSnapshot($order);
        $this->assertSame('GBP', $snapshot['currency']);
        $this->assertSame('GBP', app(\App\Services\Order\OrderExperienceService::class)->summary($snapshot)['currency']);
        $this->get(route('account.orders.show', $order))->assertOk()->assertSee('£115.00');
        $this->get(route('order.confirmation', ['order' => $order->order_number]))->assertOk()
            ->assertSee('Total (GBP)')->assertSee('£115.00');
        $pdf = app(\App\Services\Order\OrderPdfService::class)->invoice($order);
        $this->assertStringContainsString('GBP 100.00', $pdf);
        $this->assertStringNotContainsString('$100.00', $pdf);
    }

    public function test_customer_can_view_only_their_own_order(): void
    {
        $owner = $this->customer();
        $otherCustomer = $this->customer();
        $order = $this->orderFor($owner);

        $this->actingAsCurrentCustomer($owner)
            ->get(route('account.orders.show', $order))
            ->assertOk()
            ->assertSee($order->order_number);

        $this->actingAsCurrentCustomer($otherCustomer)
            ->get(route('account.orders.show', $order))
            ->assertForbidden();
    }

    public function test_customer_can_follow_view_details_from_order_dashboard_and_history(): void
    {
        $owner = $this->customer();
        $order = $this->orderFor($owner, ['status' => 'design_review', 'payment_status' => 'paid']);
        $unrelated = $this->orderFor($this->customer());
        $this->actingAsCurrentCustomer($owner);

        foreach (['account.dashboard', 'account.orders.dashboard', 'account.orders.index'] as $listing) {
            $response = $this->get(route($listing))->assertOk()->assertDontSee($unrelated->order_number);
            $html = new \DOMDocument();
            $html->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
            $links = collect(iterator_to_array($html->getElementsByTagName('a')))
                ->filter(fn ($link) => $link->getAttribute('aria-label') === 'View details for order '.$order->order_number);
            $this->assertCount(1, $links, $listing);
            $url = $links->first()->getAttribute('href');
            $this->assertSame(route('account.orders.show', $order), $url, $listing);
            $this->get($url)->assertOk()->assertSee($order->order_number)->assertSee('Custom Team Jersey');
        }
    }

    public function test_order_tabs_summarize_only_owned_orders_and_current_actionable_artwork(): void
    {
        $owner = $this->customer();
        $due = $this->orderFor($owner);
        $review = $this->orderFor($owner, ['status' => 'design_review', 'payment_status' => 'paid']);
        $done = $this->orderFor($owner, ['status' => 'delivered', 'payment_status' => 'paid']);
        $closed = $this->orderFor($owner, ['status' => 'cancelled', 'payment_status' => 'pending']);
        $unrelated = $this->orderFor($this->customer());
        $proof = \App\Models\ArtworkProof::create([
            'order_id' => $review->id, 'order_item_id' => $review->items->first()->id, 'version' => 1,
            'status' => \App\Models\ArtworkProof::PENDING, 'original_name' => 'proof.png',
            'file_path' => 'unused/test.png', 'mime_type' => 'image/png', 'file_size' => 0,
        ]);
        $this->actingAsCurrentCustomer($owner);
        $get = fn (array $params) => $this->get(route('account.orders.index', $params))->assertOk();
        $get(['tab' => 'actions'])->assertViewHas('metrics', ['all' => 4, 'open' => 2, 'actions' => 2, 'delivered' => 1])
            ->assertSee($review->order_number)->assertSee($due->order_number)->assertSee(route('account.artwork.show', $proof))
            ->assertDontSee($done->order_number)->assertDontSee($closed->order_number)->assertDontSee($unrelated->order_number);
        $get(['tab' => 'delivered'])->assertSee($done->order_number)->assertDontSee($due->order_number);
        $get(['q' => $due->order_number])->assertSee($due->order_number)->assertDontSee($review->order_number);
        $get(['tab' => 'open', 'payment_status' => 'paid'])->assertSee($review->order_number)->assertDontSee($due->order_number);
        $get(['tab' => 'drafts'])->assertSee('No draft orders')->assertDontSee($review->order_number);
        $draft = $owner->activeShoppingCart()->create(['status' => 'active', 'currency' => 'USD']);
        $draft->items()->create(['product_slug' => 'custom-team-jersey', 'item_key' => 'test-jersey', 'quantity' => 2]);
        $get(['tab' => 'drafts'])->assertViewHas('draftCount', 1)->assertSee('Continue in Cart')->assertSee(route('cart.index'));
        $due->update(['grand_total' => 125, 'placed_at' => now()->subDays(65)]);
        $get(['period' => '30'])->assertDontSee($due->order_number)->assertSee($review->order_number);
        $get(['sort' => 'total_high'])->assertViewHas('orders', fn ($rows) => $rows->first()->is($due));
        $proof->update(['status' => \App\Models\ArtworkProof::APPROVED]);
        $get(['tab' => 'actions'])->assertViewHas('metrics', ['all' => 4, 'open' => 2, 'actions' => 1, 'delivered' => 1])
            ->assertDontSee($review->order_number);
    }

    public function test_invoice_download_requires_customer_ownership_and_a_valid_signature(): void
    {
        $owner = $this->customer();
        $order = $this->orderFor($owner);

        $this->actingAsCurrentCustomer($owner)
            ->get(route('account.orders.invoice.download', $order))
            ->assertForbidden();

        $signedUrl = URL::temporarySignedRoute(
            'account.orders.invoice.download',
            now()->addMinutes(10),
            ['order' => $order],
        );

        $this->actingAsCurrentCustomer($owner)
            ->get($signedUrl)
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_only_order_managers_can_open_commerce_operations(): void
    {
        $order = $this->orderFor($this->customer());
        $catalogManager = User::factory()->create(['role' => 'catalog_manager', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($catalogManager, 'admin')
            ->get(route('admin.orders.show', $order))
            ->assertForbidden();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee($order->order_number);
    }

    public function test_admin_order_view_shows_sizes_roster_and_private_artwork(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $order = $this->orderFor($this->customer(), [
            'status' => 'payment_review',
            'payment_status' => 'paid',
            'paid_at' => now(),
        ]);
        $item = $order->items()->firstOrFail();
        $artworkPath = 'customer-artwork/testing/team-logo.png';
        Storage::disk('local')->put($artworkPath, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAFklEQVR4nGM0CbnIwMDAxMDAwMDAAAAPuQFdIFoMVQAAAABJRU5ErkJggg=='));

        $item->update([
            'customization' => [
                'design_option' => 'Fabric: Pro Mesh; Color: Navy',
                'size_summary' => 'Adult: Medium × 1, Large × 1',
                'size_breakdown' => [
                    ['group_label' => 'Adult', 'size_code' => 'M', 'size_label' => 'Medium', 'quantity' => 1],
                    ['group_label' => 'Adult', 'size_code' => 'L', 'size_label' => 'Large', 'quantity' => 1],
                ],
                'roster_fields' => [
                    ['key' => 'player_name', 'label' => 'Player Name', 'type' => 'text'],
                    ['key' => 'jersey_number', 'label' => 'Jersey Number', 'type' => 'number'],
                ],
                'configuration' => [
                    'roster_enabled' => true,
                    'roster' => [
                        [
                            'size_group_label' => 'Adult',
                            'size_code' => 'M',
                            'size_label' => 'Medium',
                            'values' => ['player_name' => 'Alex Morgan', 'jersey_number' => '13'],
                        ],
                        [
                            'size_group_label' => 'Adult',
                            'size_code' => 'L',
                            'size_label' => 'Large',
                            'values' => ['player_name' => 'Sam Lee', 'jersey_number' => '8'],
                        ],
                    ],
                ],
                'artwork_files' => [
                    [
                        'path' => $artworkPath,
                        'original_name' => 'team-logo.png',
                        'size' => 2048,
                        'mime_type' => 'image/png',
                    ],
                ],
            ],
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Selected sizes')
            ->assertSee('Medium')
            ->assertSee('Large')
            ->assertSee('Roster Details')
            ->assertSee('Alex Morgan')
            ->assertSee('Jersey Number')
            ->assertSee('team-logo.png')
            ->assertSee('Approve order &amp; start design review', false);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.orders.artwork.show', [$order, $item, 0]))
            ->assertOk()
            ->assertHeader('content-type', 'image/png')
            ->assertHeader('content-disposition', 'inline; filename="team-logo.png"');
        Storage::disk('local')->put($artworkPath, 'Plain text sample');
        $this->get(route('admin.orders.artwork.show', [$order, $item, 0]))
            ->assertOk()->assertDownload('team-logo.png')->assertHeader('content-type', 'application/octet-stream');

    }

    public function test_order_customisation_is_visible_and_attachments_are_private(): void
    {
        Storage::fake('local');
        $owner = $this->customer();
        $other = $this->customer();
        $order = $this->orderFor($owner);
        $otherOrder = $this->orderFor($owner);
        $item = $order->items->first();
        $artworkPath = 'customer-artwork/test/team-logo.pdf';
        $personalPath = 'customer-personalization/test/player-logo.pdf';
        Storage::disk('local')->put($artworkPath, 'team logo');
        Storage::disk('local')->put($personalPath, 'player logo');
        $item->update([
            'customization' => [
                'size_breakdown' => [['group_label' => 'Adult', 'size_label' => 'Medium', 'quantity' => 2]],
                'roster_fields' => [
                    ['key' => 'name', 'label' => 'Player Name', 'type' => 'text'],
                    ['key' => 'extra', 'label' => 'Additional Text', 'type' => 'textarea'],
                    ['key' => 'logo', 'label' => 'Individual Logo', 'type' => 'file'],
                ],
                'configuration' => [
                    'roster_enabled' => true,
                    'roster' => [
                        ['size_group_label' => 'Adult', 'size_label' => 'Medium', 'values' => ['name' => 'Alex Morgan', 'extra' => 'Captain instructions', 'logo' => 'player-logo.pdf']],
                        ['size_group_label' => 'Adult', 'size_label' => 'Medium', 'values' => ['name' => 'Sam Lee']],
                    ],
                    'artwork_help' => ['mode' => 'existing'],
                    'shared_artwork' => ['fields' => [
                        'team' => ['label' => 'Team Name', 'type' => 'text', 'value' => 'Northside Club'],
                        'notes' => ['label' => 'General Instructions', 'type' => 'textarea', 'value' => 'Print instructions for the team'],
                    ]],
                ],
                'artwork_files' => [['path' => $artworkPath, 'original_name' => 'team-logo.pdf', 'artwork_field_key' => 'team_logo', 'artwork_template_id' => 4, 'artwork_field_label' => 'Team Logo', 'gallery_design_id' => 19]],
                'personalization_files' => [['path' => $personalPath, 'original_name' => 'player-logo.pdf', 'row' => 0, 'key' => 'logo']],
            ],
            'resolved_customization' => ['options' => [['group_label' => 'Fabric', 'selected_values' => [['label' => 'Pro Mesh']]]]],
        ]);
        $customerPage = $this->actingAsCurrentCustomer($owner)->get(route('account.orders.show', $order));
        $customerPage->assertOk()->assertSee('Alex Morgan')->assertSee('Sam Lee')->assertSee('Captain instructions')
            ->assertSee('Northside Club')->assertSee('Print instructions for the team')->assertSee('Team Logo')
            ->assertSee('team-logo.pdf')->assertSee('player-logo.pdf')->assertSee('Use Existing Design')->assertSee('Pro Mesh')->assertSee('Medium')
            ->assertDontSee($artworkPath)->assertDontSee($personalPath);
        $artworkUrl = route('account.orders.configuration-file', [$order, $item, 'artwork', 0]);
        $personalUrl = route('account.orders.configuration-file', [$order, $item, 'personalisation', 0]);
        $this->get($artworkUrl)->assertDownload('team-logo.pdf');
        $this->get($personalUrl)->assertDownload('player-logo.pdf');
        $this->get(route('account.orders.configuration-file', [$otherOrder, $item, 'artwork', 0]))->assertNotFound();
        $this->actingAsCurrentCustomer($other)->get($artworkUrl)->assertForbidden();
        $this->actingAsCurrentCustomer($other)->get($personalUrl)->assertForbidden();

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin, 'admin')->get(route('admin.orders.show', $order))->assertOk()
            ->assertSee('Alex Morgan')->assertSee('Captain instructions')->assertSee('Northside Club')
            ->assertSee('Print instructions for the team')->assertSee('team-logo.pdf')->assertSee('player-logo.pdf')->assertSee('Pro Mesh');

        $experience = app(\App\Services\Order\OrderExperienceService::class);
        $snapshot = $experience->normalizeOrder($experience->orderSnapshot($order->fresh('items')));
        $this->assertSame('Alex Morgan', data_get($snapshot, 'items.0.customization.configuration.roster.0.values.name'));
        $this->assertSame('Northside Club', data_get($snapshot, 'items.0.customization.configuration.shared_artwork.fields.team.value'));
        $this->assertSame('player-logo.pdf', data_get($snapshot, 'items.0.customization.personalization_files.0.original_name'));
        $this->assertSame(19, data_get($snapshot, 'items.0.customization.artwork_files.0.gallery_design_id'));
        $this->assertArrayNotHasKey('path', $snapshot['items'][0]['customization']['personalization_files'][0]);
        $this->assertArrayNotHasKey('path', $snapshot['items'][0]['customization']['artwork_files'][0]);
    }

    public function test_paid_order_can_be_approved_for_design_review(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $order = $this->orderFor($this->customer(), [
            'status' => 'payment_review',
            'payment_status' => 'paid',
            'paid_at' => now(),
        ]);

        $this->actingAs($admin, 'admin')
            ->patch(route('admin.orders.approve', $order))
            ->assertRedirect();

        $order->refresh();
        $this->assertSame('design_review', $order->status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertDatabaseHas('order_status_histories', [
            'order_id' => $order->id,
            'status' => 'design_review',
            'title' => 'Order approved for design review',
        ]);
    }

    public function test_unpaid_order_cannot_be_approved(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $order = $this->orderFor($this->customer(), [
            'status' => 'payment_review',
            'payment_status' => 'pending',
        ]);

        $this->actingAs($admin, 'admin')
            ->from(route('admin.orders.show', $order))
            ->patch(route('admin.orders.approve', $order))
            ->assertRedirect(route('admin.orders.show', $order))
            ->assertSessionHasErrors('approval');

        $this->assertSame('payment_review', $order->fresh()->status);
    }

    public function test_shipment_status_updates_drive_order_fulfillment_without_duplicate_allocation(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $order = $this->orderFor($this->customer(), [
            'status' => 'in_production',
            'payment_status' => 'paid',
        ]);
        $item = $order->items()->firstOrFail();

        $this->actingAs($admin, 'admin')->post(route('admin.orders.shipments.store', $order), [
            'status' => 'preparing',
            'carrier' => 'UPS',
            'items' => [
                ['id' => $item->id, 'quantity' => $item->quantity],
            ],
        ])->assertRedirect();

        $shipment = OrderShipment::query()->firstOrFail();
        $this->assertSame('in_production', $order->fresh()->status);
        $this->assertSame('partial', $order->fresh()->fulfillment_status);
        $this->assertSame(0, $item->fresh()->fulfilled_quantity);

        $this->actingAs($admin, 'admin')->patch(route('admin.orders.shipments.update', [$order, $shipment]), [
            'status' => 'in_transit',
            'carrier' => 'UPS',
        ])->assertRedirect();

        $this->assertSame('shipped', $order->fresh()->status);
        $this->assertSame('fulfilled', $order->fresh()->fulfillment_status);
        $this->assertSame(0, $item->fresh()->fulfilled_quantity);

        $this->actingAs($admin, 'admin')->patch(route('admin.orders.shipments.update', [$order, $shipment]), [
            'status' => 'delivered',
            'carrier' => 'UPS',
        ])->assertRedirect();

        $this->assertSame('delivered', $order->fresh()->status);
        $this->assertSame($item->quantity, $item->fresh()->fulfilled_quantity);
        $this->assertNotNull($order->fresh()->delivered_at);
    }

    public function test_customer_can_submit_only_eligible_delivered_quantities_for_return(): void
    {
        Storage::fake('local');
        $customer = $this->customer();
        $order = $this->orderFor($customer, [
            'status' => 'delivered',
            'payment_status' => 'paid',
            'fulfillment_status' => 'fulfilled',
            'delivered_at' => now(),
        ]);
        $item = $order->items()->firstOrFail();
        $item->update(['fulfilled_quantity' => $item->quantity]);

        $this->actingAsCurrentCustomer($customer)->post(route('account.orders.returns.store', $order), [
            'reason_code' => 'size_issue',
            'requested_resolution' => 'refund',
            'reason' => 'One jersey does not fit.',
            'confirm_accuracy' => '1',
            'evidence' => [UploadedFile::fake()->create('fit-photo.jpg', 100, 'image/jpeg')],
            'items' => [
                ['id' => $item->id, 'quantity' => 1, 'condition' => 'unused', 'note' => 'Tags attached.'],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('order_return_requests', [
            'order_id' => $order->id,
            'user_id' => $customer->id,
            'type' => 'return',
            'status' => 'requested',
        ]);
        $this->assertDatabaseHas('order_return_items', [
            'order_item_id' => $item->id,
            'quantity' => 1,
        ]);

        $attachment = \App\Models\OrderReturnAttachment::query()->firstOrFail();
        Storage::disk('local')->assertExists($attachment->file_path);
    }

    public function test_private_download_enforces_owner_signature_limit_and_private_storage(): void
    {
        Storage::fake('local');
        $customer = $this->customer();
        $otherCustomer = $this->customer();
        $order = $this->orderFor($customer);
        Storage::disk('local')->put('order-downloads/test/artwork.pdf', 'private file');

        $download = OrderDownload::query()->create([
            'order_id' => $order->id,
            'token' => Str::random(48),
            'title' => 'Approved Artwork',
            'file_path' => 'order-downloads/test/artwork.pdf',
            'original_name' => 'artwork.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 12,
            'download_limit' => 1,
            'download_count' => 0,
            'is_active' => true,
        ]);

        $url = URL::temporarySignedRoute(
            'account.downloads.download',
            now()->addMinutes(10),
            ['download' => $download],
        );

        $this->actingAsCurrentCustomer($otherCustomer)->get($url)->assertForbidden();
        $this->actingAsCurrentCustomer($customer)->get($url)->assertDownload('artwork.pdf');
        $this->assertSame(1, $download->fresh()->download_count);
        $this->actingAsCurrentCustomer($customer)->get($url)->assertGone();
    }

    private function actingAsCurrentCustomer(User $customer): static
    {
        $this->withSession([
            EnforceCustomerSessionVersion::SESSION_KEY => (int) $customer->auth_session_version,
        ]);

        return $this->actingAs($customer, 'web');
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => 'customer', 'is_active' => true]);
    }

    private function orderFor(User $customer, array $overrides = []): Order
    {
        $order = Order::query()->create(array_merge([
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
        ], $overrides));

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
