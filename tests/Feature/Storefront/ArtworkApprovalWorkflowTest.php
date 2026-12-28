<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\ArtworkProof;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ArtworkApprovalWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['transactional_email.enabled' => false]);
    }

    public function test_admin_can_publish_proof_and_customer_can_review_and_download_it(): void
    {
        [$owner, $order, $item] = $this->orderForCustomer();
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin, 'admin')->post(route('admin.orders.artwork-proofs.store', $order), [
            'order_item_id' => $item->id,
            'design_name' => 'Raptors - White',
            'designer_notes' => 'Please check the logo and team numbers.',
            'proof_file' => UploadedFile::fake()->create('jersey-proof.pdf', 60, 'application/pdf'),
        ])->assertRedirect();

        $proof = ArtworkProof::query()->firstOrFail();
        $this->assertSame(1, $proof->version);
        $this->assertSame(ArtworkProof::PENDING, $proof->status);
        Storage::disk('local')->assertExists($proof->file_path);

        $this->asCustomer($owner)->get(route('account.artwork.index'))
            ->assertOk()->assertSee($order->order_number)->assertSee('Raptors - White');
        $this->asCustomer($owner)->get(route('account.artwork.show', $proof))
            ->assertOk()->assertSee('Review Artwork Proof')->assertSee('Please check the logo');
        $this->asCustomer($owner)->get(route('account.artwork.file', $proof).'?download=1')
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_standard_saved_order_artwork_can_be_selected_once_and_untrusted_sources_are_rejected(): void
    {
        config(['flowtrack.enabled' => false]);
        [$owner, $order, $item] = $this->orderForCustomer();
        $order->update(['flowtrack_sync_status' => 'disabled']);
        $root = 'customer-artwork/'.hash('sha256', 'fixture legitimate checkout session').'/';
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
        $meta = ['path' => $root.'original.png', 'original_name' => 'original.png', 'size' => strlen($png), 'mime_type' => 'image/png', 'purpose' => 'artwork'];
        Storage::disk('local')->put($meta['path'], $png);
        $item->update(['customization' => ['artwork_files' => [
            [...$meta, 'purpose' => 'reference'], $meta,
            [...$meta, 'path' => 'customer-artwork/direct-invoices/999/unowned.png'],
            [...$meta, 'path' => $root.'../unowned.png'],
        ]]]);
        // Even a real file under another source namespace cannot be reused by
        // this normal order simply by posting a file index/path.
        Storage::disk('local')->put('customer-artwork/direct-invoices/999/unowned.png', $png);
        $availability = app(\App\Services\Artwork\ArtworkProofService::class)->savedArtworkAvailability($order->fresh(), $item->fresh());
        $this->assertTrue($availability['available']);
        $this->assertSame([1], array_column($availability['files'], 'index'));
        $owner->forceFill(['is_active' => false])->save();
        $this->assertFalse(app(\App\Services\Artwork\ArtworkProofService::class)->savedArtworkAvailability($order->fresh(), $item->fresh())['available']);
        $owner->forceFill(['is_active' => true])->save();
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $route = route('admin.orders.artwork-proofs.store', $order);
        $this->actingAs($admin, 'admin');
        foreach ([0, 2, 3, 99] as $index) {
            $this->post($route, ['proof_source' => 'saved', 'artwork_file_index' => $index, 'order_item_id' => $item->id])
                ->assertSessionHasErrors('proof_file');
        }
        $this->assertSame(0, $item->artworkProofs()->count());
        $payload = ['proof_source' => 'saved', 'artwork_file_index' => 1, 'order_item_id' => $item->id];
        $this->post($route, $payload)->assertSessionHasNoErrors()->assertRedirect();
        $proof = $item->artworkProofs()->firstOrFail();
        $this->assertSame(ArtworkProof::PENDING, $proof->status);
        $this->assertSame($png, Storage::disk('local')->get($proof->file_path));
        $this->post($route, $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, $item->artworkProofs()->count());
        $this->asCustomer($owner)->get(route('account.artwork.show', $proof))->assertOk();
    }

    public function test_direct_invoice_reference_is_visible_and_existing_proof_review_is_reused(): void
    {
        [$owner, $order, $item] = $this->orderForCustomer();
        $invoice = \App\Models\DirectInvoice::create([
            'number' => 'NPS-PI-ART-QA', 'user_id' => $owner->id,
            'customer_name' => $owner->name, 'customer_email' => $owner->email,
            'country' => 'GB', 'currency' => 'GBP', 'issue_date' => today(), 'due_date' => today()->addDays(7),
            'billing_address' => 'Fixture address', 'shipping_address' => 'Fixture address',
            'subtotal_minor' => 10000, 'total_minor' => 10000, 'required_minor' => 10000,
            'deposit_percent' => 100, 'status' => 'paid', 'issued_at' => now(),
        ]);
        $owner->forceFill(['email_verified_at' => now()])->save();
        $order->forceFill(['direct_invoice_id' => $invoice->id, 'payment_status' => 'paid',
            'flowtrack_sync_status' => 'disabled', 'currency' => 'GBP', 'subtotal' => '100.00', 'grand_total' => '100.00'])->save();
        $method = \App\Models\PaymentMethod::query()->where('provider', 'stripe')->firstOrFail();
        $receipt = $order->payments()->create([
            'payment_method_id' => $method->id, 'gateway' => 'stripe', 'provider' => 'stripe',
            'idempotency_key' => 'artwork-verified-fixture', 'provider_reference' => 'cs_test_artworkqa',
            'provider_session_id' => 'cs_test_artworkqa', 'provider_payment_id' => 'pi_artworkqa',
            'status' => 'paid', 'amount' => '100.00', 'currency' => 'GBP',
            'attempted_at' => now(), 'paid_at' => now(), 'expires_at' => now()->addHour(),
        ]);
        $invoice->payments()->create([
            'payment_method_id' => $method->id, 'order_payment_id' => $receipt->id,
            'idempotency_key' => 'artwork-verified-fixture', 'currency' => 'GBP', 'amount_minor' => 10000,
            'status' => 'paid', 'provider_mode' => 'test', 'provider_session_id' => 'cs_test_artworkqa',
            'provider_payment_id' => 'pi_artworkqa', 'expires_at' => now()->addHour(),
            'terms_accepted_at' => now(), 'paid_at' => now(),
        ]);
        $path = 'customer-artwork/direct-invoices/'.$invoice->id.'/fixture.png';
        Storage::disk('local')->put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
        $item->update(['customization' => [
            'artwork_required' => true, 'artwork_status' => 'Artwork provided with direct invoice',
            'artwork_files' => [['path' => $path, 'original_name' => 'fixture.png', 'mime_type' => 'image/png']],
        ]]);
        $artwork = route('account.orders.show', [$order, 'tab' => 'artwork']);
        $download = route('account.orders.configuration-file', [$order, $item, 'artwork', 0]);
        $preview = route('account.orders.configuration-file.preview', [$order, $item, 0]);
        $this->asCustomer($owner)->get($artwork)->assertOk()->assertSee('Artwork (1)')
            ->assertSee('Uploaded Artwork')->assertSee('fixture.png')->assertSee($download, false)
            ->assertSee('No artwork proof has been sent')->assertDontSee($path);
        $this->get(route('account.orders.show', $order))->assertOk()->assertSee('Uploaded Artwork');
        $this->get($download)->assertDownload('fixture.png');
        $this->get($preview)->assertOk()->assertHeader('Content-Type', 'image/png');

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin, 'admin')->get(route('admin.orders.show', [$order, 'view' => 'direct']))->assertOk()
            ->assertSee('Artwork &amp; customer approval', false)->assertSee('#order-artwork-proofs');
        $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('Artwork &amp; customer approval', false);
        $this->post(route('admin.orders.artwork-proofs.store', $order), [
            'order_item_id' => $item->id, 'design_name' => 'Invoice proof',
            'proof_file' => UploadedFile::fake()->create('review.pdf', 25, 'application/pdf'),
        ])->assertRedirect();
        $proof = $item->artworkProofs()->latest('version')->firstOrFail();
        $this->asCustomer($owner)->get($artwork)->assertOk()->assertSee('Artwork (2)')
            ->assertSee('fixture.png')->assertSee('Invoice proof')->assertSee(route('account.artwork.show', $proof), false);
        $this->get(route('account.artwork.changes', $proof))->assertOk();
        $this->post(route('account.artwork.changes.store', $proof), [
            'feedback' => 'Please move the artwork slightly to the left.', 'priority' => 'normal',
        ])->assertRedirect(route('account.artwork.show', $proof));
        $this->assertSame(ArtworkProof::REVISION, $proof->fresh()->status);
        $this->assertFalse($order->invoiceArtworksReady());
        $other = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $this->asCustomer($other)->get($artwork)->assertForbidden();
        $this->get($download)->assertForbidden();
        $this->get($preview)->assertForbidden();
        $this->get(route('account.artwork.show', $proof))->assertForbidden();
        $this->actingAs($admin, 'admin')->post(route('admin.orders.artwork-proofs.store', $order), [
            'order_item_id' => $item->id, 'design_name' => 'Revised invoice proof',
            'proof_file' => UploadedFile::fake()->create('review-v2.pdf', 25, 'application/pdf'),
        ])->assertRedirect();
        $new = $item->artworkProofs()->latest('version')->firstOrFail();
        $this->asCustomer($owner)->post(route('account.artwork.approve', $new), ['confirm' => 1])
            ->assertRedirect(route('account.artwork.approved', $new));
        $this->assertSame(ArtworkProof::APPROVED, $new->fresh()->status);
        $this->assertTrue($order->invoiceArtworksReady());
        $this->get($artwork)->assertOk()->assertSee('fixture.png')->assertSee('Revised invoice proof')->assertSee('Approved');
    }

    public function test_private_proof_previews_detect_stored_format_and_fall_back_to_download(): void
    {
        [$owner, , $item] = $this->orderForCustomer();
        $proof = $this->proofFor($item);
        $url = route('account.artwork.file', $proof);
        $this->asCustomer($owner)->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        Storage::disk('local')->put($proof->file_path, 'Plain text fixture from a legacy artwork import');
        $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/octet-stream')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('attachment;', $response->headers->get('Content-Disposition'));
    }

    public function test_other_customers_cannot_view_or_change_an_artwork_proof(): void
    {
        [$owner, , $item] = $this->orderForCustomer();
        $proof = $this->proofFor($item);
        $other = User::factory()->create(['role' => 'customer', 'is_active' => true]);

        $this->asCustomer($other)->get(route('account.artwork.show', $proof))->assertForbidden();
        $this->asCustomer($other)->get(route('account.artwork.file', $proof))->assertForbidden();
        $this->asCustomer($other)->post(route('account.artwork.approve', $proof), ['confirm' => 1])->assertForbidden();
        $this->asCustomer($other)->post(route('account.artwork.changes.store', $proof), [
            'feedback' => 'Change the colors to green.', 'priority' => 'normal',
        ])->assertForbidden();
        $this->asCustomer($owner)->get(route('account.artwork.show', $proof))->assertOk();
    }

    public function test_customer_can_request_revision_with_private_reference_and_then_review_new_version(): void
    {
        [$owner, , $item] = $this->orderForCustomer();
        $first = $this->proofFor($item);
        $this->asCustomer($owner)->post(route('account.artwork.changes.store', $first), [
            'feedback' => 'Please change the shoulder stripes and make the team name larger.',
            'change_types' => ['color', 'text'],
            'priority' => 'urgent',
            'reference_file' => UploadedFile::fake()->create('annotation.pdf', 25, 'application/pdf'),
        ])->assertRedirect(route('account.artwork.show', $first));

        $first->refresh();
        $this->assertSame(ArtworkProof::REVISION, $first->status);
        $this->assertSame(['color', 'text'], $first->change_types);
        Storage::disk('local')->assertExists($first->reference_path);

        $this->asCustomer($owner)->get(route('account.artwork.file', $first).'?type=reference&download=1')->assertOk();

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin, 'admin')->post(route('admin.orders.artwork-proofs.store', $first->order), [
            'order_item_id' => $item->id,
            'proof_file' => UploadedFile::fake()->create('updated.pdf', 25, 'application/pdf'),
        ])->assertRedirect();
        $latest = ArtworkProof::query()->where('order_item_id', $item->id)->latest('version')->firstOrFail();
        $this->assertSame(2, $latest->version);
        $this->asCustomer($owner)->get(route('account.artwork.index'))->assertOk()->assertSee('v2')->assertSee('Pending Review');
        $this->asCustomer($owner)->post(route('account.artwork.approve', $first), ['confirm' => 1])->assertSessionHasErrors('proof');
        $this->asCustomer($owner)->get(route('account.artwork.show', $latest))->assertOk()->assertSee('Previous Versions (1)');
    }

    public function test_customer_approval_is_one_time_and_produces_confirmation(): void
    {
        [$owner, , $item] = $this->orderForCustomer();
        $proof = $this->proofFor($item);
        $this->asCustomer($owner)->post(route('account.artwork.approve', $proof), ['confirm' => 1])
            ->assertRedirect(route('account.artwork.approved', $proof));
        $this->assertSame(ArtworkProof::APPROVED, $proof->fresh()->status);
        $this->asCustomer($owner)->get(route('account.artwork.approved', $proof))->assertOk()->assertSee('Artwork Approved');
        $this->asCustomer($owner)->post(route('account.artwork.approve', $proof), ['confirm' => 1])->assertSessionHasErrors('proof');
    }

    public function test_unpaid_orders_cannot_be_approved_for_production(): void
    {
        [$owner, $order, $item] = $this->orderForCustomer();
        $order->update(['payment_status' => 'pending']);
        $proof = $this->proofFor($item);
        $this->asCustomer($owner)->post(route('account.artwork.approve', $proof), ['confirm' => 1])->assertSessionHasErrors('proof');
        $this->assertSame(ArtworkProof::PENDING, $proof->fresh()->status);
    }

    public function test_customer_can_reject_and_message_and_admin_can_reply(): void
    {
        [$owner, $order, $item] = $this->orderForCustomer();
        $proof = $this->proofFor($item);
        $this->asCustomer($owner)->post(route('account.artwork.message', $proof), [
            'message' => 'Can you check that the name is centered?',
        ])->assertRedirect();
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin, 'admin')->post(route('admin.orders.artwork-proofs.reply', [$order, $proof]), [
            'message' => 'Yes, we have centered the name.',
        ])->assertRedirect();
        $this->asCustomer($owner)->get(route('account.artwork.show', $proof))
            ->assertOk()->assertSee('Yes, we have centered the name.')
            ->assertSee('Messages with Design Team');
        $this->asCustomer($owner)->post(route('account.artwork.reject', $proof), [
            'feedback' => 'This proof is not the design we requested.',
        ])->assertRedirect();
        $this->assertSame(ArtworkProof::REJECTED, $proof->fresh()->status);
        $this->asCustomer($owner)->get(route('account.artwork.show', $proof))
            ->assertOk()->assertSee('This proof is not the design we requested.')
            ->assertSee('Yes, we have centered the name.');
        $this->actingAs($admin, 'admin')->get(route('admin.orders.show', $order))
            ->assertOk()->assertSee('Customer Feedback')
            ->assertSee('Yes, we have centered the name.')
            ->assertSee('Upload revision');
    }

    public function test_customer_can_read_previous_design_team_replies_after_a_new_version_is_published(): void
    {
        [$owner, $order, $item] = $this->orderForCustomer();
        $first = $this->proofFor($item);
        $first->messages()->create(['sender_role' => 'designer', 'message' => 'We will update the jersey artwork.']);
        $first->update(['status' => ArtworkProof::REJECTED, 'customer_feedback' => 'Please redo the jersey artwork.']);

        $latest = $first->replicate();
        $latest->version = 2;
        $latest->status = ArtworkProof::PENDING;
        $latest->customer_feedback = null;
        $latest->save();

        $this->asCustomer($owner)->get(route('account.artwork.show', $latest))
            ->assertOk()->assertSee('We will update the jersey artwork.')
            ->assertSee('Messages with Design Team');
        $this->asCustomer($owner)->get(route('account.artwork.show', $first))
            ->assertOk()->assertSee('We will update the jersey artwork.');
    }

    public function test_admin_reply_stays_in_order_conversation_and_validation_targets_the_selected_version(): void
    {
        [, $order, $item] = $this->orderForCustomer();
        $proof = $this->proofFor($item);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin, 'admin');
        $this->app['session.store']->setPreviousUrl(route('admin.orders.artwork-proofs.file', [$order, $proof]));
        $return = route('admin.orders.show', $order).'#order-artwork-conversation';
        $reply = route('admin.orders.artwork-proofs.reply', [$order, $proof]);
        $this->post($reply, ['message' => 'abc', 'artwork_reply_proof_id' => 'another-form'])
            ->assertRedirect($return)->assertSessionHasErrors('message')
            ->assertSessionHasInput('artwork_reply_proof_id', $proof->id)
            ->assertSessionHasInput('message', 'abc');
        $this->assertSame(0, $proof->messages()->count());
        $this->post($reply, ['message' => 'The revised collar is ready.'])
            ->assertRedirect($return)->assertSessionHasNoErrors();
        $this->assertSame('The revised collar is ready.', $proof->messages()->sole()->message);
    }

    public function test_admin_review_queue_shows_only_latest_proofs_and_filters_by_status(): void
    {
        [, $order, $item] = $this->orderForCustomer();
        $first = $this->proofFor($item);
        $first->update(['status' => ArtworkProof::REVISION, 'customer_feedback' => 'Please make the text larger.']);

        $latest = $first->replicate();
        $latest->version = 2;
        $latest->status = ArtworkProof::PENDING;
        $latest->design_name = 'Raptors Updated';
        $latest->customer_feedback = null;
        $latest->save();

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin, 'admin')->get(route('admin.artwork-approvals.index'))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee('Raptors Updated')
            ->assertSee('Pending Review')
            ->assertDontSee('Please make the text larger.');

        $this->actingAs($admin, 'admin')->get(route('admin.artwork-approvals.index', [
            'q' => $order->order_number,
            'status' => ArtworkProof::REVISION,
        ]))->assertOk()->assertSee('No artwork proofs found.');
    }

    public function test_orders_view_staff_can_review_files_but_cannot_publish_or_reply(): void
    {
        [, $order, $item] = $this->orderForCustomer();
        $proof = $this->proofFor($item);
        $viewer = User::factory()->create(['role' => 'support_agent', 'is_active' => true]);

        $this->actingAs($viewer, 'admin')->get(route('admin.artwork-approvals.index'))->assertOk();
        $this->actingAs($viewer, 'admin')->get(route('admin.orders.artwork-proofs.file', [$order, $proof]))->assertOk();
        $this->actingAs($viewer, 'admin')->post(route('admin.orders.artwork-proofs.store', $order), [
            'order_item_id' => $item->id,
            'proof_file' => UploadedFile::fake()->create('new.pdf', 5, 'application/pdf'),
        ])->assertForbidden();
        $this->actingAs($viewer, 'admin')->post(route('admin.orders.artwork-proofs.reply', [$order, $proof]), [
            'message' => 'This reply must be restricted.',
        ])->assertForbidden();
    }


    public function test_empty_queue_to_admin_send_to_customer_tracking_and_approval(): void
    {
        [$owner, $order, $item] = $this->orderForCustomer();
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin, 'admin')->get(route('admin.artwork-approvals.index'))
            ->assertOk()->assertSee('Send artwork for client review')
            ->assertSee(route('admin.orders.show', $order).'#order-artwork-proofs', false);
        $this->get(route('admin.orders.show', $order))->assertOk()->assertSee('Send artwork to client for review');
        // A protected inline thumbnail may be the most recent session URL.
        // Publishing must return to the order, not to that file or its referrer.
        $this->app['session.store']->setPreviousUrl(route('admin.orders.artwork.show', [$order, $item, 0]));
        $this->post(route('admin.orders.artwork-proofs.store', $order), [
            'order_item_id' => $item->id, 'design_name' => 'Private jersey proof',
            'proof_file' => UploadedFile::fake()->create('private-review.pdf', 12, 'application/pdf'),
        ])->assertRedirect(route('admin.orders.show', $order).'#order-artwork-proofs')
            ->assertSessionHas('status', 'Artwork proof v1 published to the customer account.')
            ->assertSessionHasNoErrors();
        $proof = ArtworkProof::where('order_item_id', $item->id)->firstOrFail();
        $this->assertSame(ArtworkProof::PENDING, $proof->status);
        auth('admin')->logout();

        $this->asCustomer($owner)->post(route('orders.track.lookup'), [
            'order_number' => $order->order_number, 'email' => $owner->email,
        ])->assertRedirect(route('orders.track'));
        $proofUrl = route('account.artwork.show', $proof);
        $this->get(route('orders.track'))->assertOk()->assertSee('Review artwork')->assertSee($proofUrl, false);
        $this->get(route('account.orders.show', $order))->assertOk()->assertSee($proofUrl, false);
        $this->get($proofUrl)->assertOk()->assertSee('Approve Artwork');
        $this->post(route('account.artwork.approve', $proof), ['confirm' => '1'])
            ->assertRedirect(route('account.artwork.approved', $proof));
        $this->assertNotNull($proof->fresh()->approved_at);
        $this->get(route('orders.track'))->assertOk()->assertSee('View reviewed proof')->assertSee('Approved');
    }

    public function test_tracking_lookup_alone_or_a_different_account_does_not_reveal_proofs(): void
    {
        [$owner, $order, $item] = $this->orderForCustomer();
        $proof = $this->proofFor($item);
        $proof->update(['design_name' => 'Owner-only proof']);
        $url = route('account.artwork.show', $proof);
        $this->post(route('orders.track.lookup'), ['order_number' => $order->order_number, 'email' => $owner->email])
            ->assertRedirect(route('orders.track'));
        $this->get(route('orders.track'))->assertOk()->assertSee('Sign in to review artwork')
            ->assertDontSee($url, false)->assertDontSee('Owner-only proof');
        $other = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $this->asCustomer($other)->get(route('orders.track'))->assertOk()->assertDontSee($url, false)->assertDontSee('Owner-only proof');
        config(['security.email_verification.enabled' => true]);
        $owner->forceFill(['email_verified_at' => null])->save();
        $this->asCustomer($owner)->get(route('orders.track'))->assertOk()->assertDontSee($url, false)->assertDontSee('Owner-only proof');
    }

    public function test_only_latest_proof_for_this_order_is_actionable_when_external_proof_supersedes_local(): void
    {
        [$owner, $order, $item] = $this->orderForCustomer();
        $first = $this->proofFor($item);
        $current = $first->replicate();
        $current->version = 2;
        $current->flowtrack_slot = 1;
        $current->design_name = 'Current slot proof';
        $current->save();
        [, , $anotherItem] = $this->orderForCustomer();
        $another = $this->proofFor($anotherItem);
        $this->asCustomer($owner)->post(route('orders.track.lookup'), [
            'order_number' => $order->order_number, 'email' => $owner->email,
        ])->assertRedirect(route('orders.track'));
        $this->get(route('orders.track'))->assertOk()->assertSee(route('account.artwork.show', $current), false)
            ->assertDontSee(route('account.artwork.show', $first), false)
            ->assertDontSee(route('account.artwork.show', $another), false);
        $this->get(route('account.artwork.show', $first))->assertOk()->assertDontSee('Approve Artwork')->assertSee('earlier proof version');
        $this->post(route('account.artwork.approve', $first), ['confirm' => '1'])->assertSessionHasErrors('proof');
        $this->assertNull($first->fresh()->approved_at);
    }

    public function test_source_linked_orders_and_view_only_staff_cannot_use_first_proof_publisher(): void
    {
        [, $order, $item] = $this->orderForCustomer();
        $order->update(['flowtrack_job_id' => 53]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin, 'admin')->get(route('admin.artwork-approvals.index'))
            ->assertOk()->assertDontSee($order->order_number.' · Add proof');
        $this->post(route('admin.orders.artwork-proofs.store', $order), [
            'order_item_id' => $item->id, 'proof_file' => UploadedFile::fake()->create('one.pdf', 12, 'application/pdf'),
        ])->assertUnprocessable();
        $viewer = User::factory()->create(['role' => 'support_agent', 'is_active' => true]);
        $this->actingAs($viewer, 'admin')->get(route('admin.artwork-approvals.index'))
            ->assertOk()->assertDontSee('Send artwork for client review');
    }

    public function test_admin_order_groups_visible_artwork_versions_by_product_and_keeps_conversation_separate(): void
    {
        [, $order, $jersey] = $this->orderForCustomer();
        $shorts = $order->items()->create([
            'product_name' => 'Team shorts', 'quantity' => 1, 'unit_price' => 15, 'line_total' => 15,
        ]);
        $first = $this->proofFor($jersey);
        $first->update([
            'status' => ArtworkProof::REVISION, 'customer_feedback' => 'Move the jersey badge higher.',
            'design_name' => 'Jersey first draft', 'original_name' => 'first-jersey.pdf',
        ]);
        $first->messages()->create(['sender_role' => 'customer', 'message' => 'Check the left seam please.']);
        $current = $first->replicate();
        $current->fill([
            'version' => 2, 'status' => ArtworkProof::PENDING, 'customer_feedback' => null,
            'design_name' => 'Jersey adjustment', 'original_name' => 'second-jersey.pdf',
        ])->save();
        $otherProduct = $this->proofFor($shorts);
        $otherProduct->update(['design_name' => 'Shorts revision', 'original_name' => 'shorts.pdf']);
        $otherProduct->messages()->create(['sender_role' => 'designer', 'message' => 'Shorts trim is confirmed.']);

        [, , $unrelatedItem] = $this->orderForCustomer();
        $unrelated = $this->proofFor($unrelatedItem);
        $unrelated->messages()->create(['sender_role' => 'designer', 'message' => 'Different order private message']);

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin, 'admin');
        $replyUrl = route('admin.orders.artwork-proofs.reply', [$order, $current]);
        $this->post($replyUrl, ['message' => 'The badge is aligned in the new version.'])
            ->assertRedirect(route('admin.orders.show', $order).'#order-artwork-conversation')->assertSessionHasNoErrors();
        $this->assertDatabaseHas('artwork_proof_messages', [
            'artwork_proof_id' => $current->id, 'sender_role' => 'designer', 'message' => 'The badge is aligned in the new version.',
        ]);

        $response = $this->get(route('admin.orders.show', $order))->assertOk()
            ->assertDontSee('Different order private message');
        $dom = new \DOMDocument();
        $dom->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $artwork = $dom->getElementById('order-artwork-proofs');
        $conversation = $dom->getElementById('order-artwork-conversation');
        $this->assertNotNull($artwork);
        $this->assertNotNull($conversation);
        $this->assertTrue($artwork->parentNode->isSameNode($conversation->parentNode), 'These are independent sibling sections.');
        $this->assertStringNotContainsString('Previous artwork versions (', $artwork->textContent);
        $this->assertStringNotContainsString('View sent email', $artwork->textContent, 'This fixture has no sent email record.');
        $this->assertSame(0, $xpath->query('.//*[@data-artwork-thread-id]', $artwork)->length);
        $this->assertSame(3, $xpath->query('.//*[@data-artwork-proof-id]', $artwork)->length);
        $this->assertSame(0, $xpath->query('.//details//*[@data-artwork-proof-id]', $artwork)->length, 'Versions must not be hidden in a separate history disclosure.');

        foreach ([
            [$first, $jersey->product_name, 'Check the left seam please.', false],
            [$current, $jersey->product_name, 'The badge is aligned in the new version.', true],
            [$otherProduct, $shorts->product_name, 'Shorts trim is confirmed.', true],
        ] as [$proof, $productName, $message, $isCurrent]) {
            $cards = $xpath->query(".//*[@data-artwork-proof-id='{$proof->id}']", $artwork);
            $threads = $xpath->query(".//*[@data-artwork-thread-id='{$proof->id}']", $conversation);
            $this->assertSame(1, $cards->length);
            $this->assertSame(1, $threads->length);
            $card = $cards->item(0);
            $thread = $threads->item(0);
            $this->assertSame($isCurrent ? 'true' : 'false', $card->getAttribute('data-artwork-current'));
            $this->assertStringContainsString($productName, $card->textContent);
            $this->assertStringContainsString($proof->original_name, $card->textContent);
            $this->assertStringNotContainsString($message, $artwork->textContent);
            $this->assertStringContainsString($message, $thread->textContent);
            $proofUrl = route('admin.orders.artwork-proofs.file', [$order, $proof]);
            $this->assertSame(1, $xpath->query(".//a[@href='{$proofUrl}']", $card)->length);
            $this->assertSame(1, $xpath->query(".//a[@href='{$proofUrl}?download=1']", $card)->length);
            $action = route('admin.orders.artwork-proofs.reply', [$order, $proof]);
            $this->assertSame($isCurrent ? 1 : 0, $xpath->query(".//form[@action='{$action}']", $thread)->length);
        }

        $this->assertStringContainsString('Move the jersey badge higher.', $conversation->textContent);
        $this->assertSame(0, $xpath->query(".//*[@data-artwork-thread-id='{$unrelated->id}']", $conversation)->length);
        $this->assertSame(1, $xpath->query(".//*[@data-artwork-proof-id='{$current->id}']/following::*[@data-artwork-proof-id='{$first->id}']", $artwork)->length, 'Newest jersey artwork should precede its earlier version.');
        $this->assertSame(0, $xpath->query('.//form[textarea[@name="message"]]', $artwork)->length);
    }

    public function test_view_only_staff_can_read_the_separate_artwork_conversation_without_publish_or_reply_actions(): void
    {
        [, $order, $item] = $this->orderForCustomer();
        $proof = $this->proofFor($item);
        $proof->messages()->create(['sender_role' => 'customer', 'message' => 'Please confirm the badge.']);
        $reader = User::factory()->create(['role' => 'support_agent', 'is_active' => true]);
        $this->actingAs($reader, 'admin')->get(route('admin.orders.show', $order))->assertOk()
            ->assertSee('id="order-artwork-conversation"', false)
            ->assertSee('Please confirm the badge.')
            ->assertDontSee('action="'.route('admin.orders.artwork-proofs.reply', [$order, $proof]).'"', false)
            ->assertDontSee('action="'.route('admin.orders.artwork-proofs.store', $order).'"', false);
    }

    public function test_artwork_layout_keeps_multiple_live_external_slots_current_without_local_reply_buttons(): void
    {
        [, $order, $item] = $this->orderForCustomer();
        $order->update(['flowtrack_job_id' => 17]);
        $local = $this->proofFor($item);
        $local->messages()->create(['sender_role' => 'customer', 'message' => 'Original customer question.']);
        for ($slot = 1; $slot <= 2; $slot++) {
            $external = $local->replicate();
            $external->fill([
                'version' => $slot + 1, 'flowtrack_job_id' => 17, 'flowtrack_slot' => $slot,
                'flowtrack_document_id' => 21 + $slot, 'original_name' => "slot-{$slot}.pdf",
            ])->save();
        }
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $response = $this->actingAs($admin, 'admin')->get(route('admin.orders.show', $order))->assertOk()
            ->assertSee('Original customer question.')->assertSee('slot-1.pdf')->assertSee('slot-2.pdf')
            ->assertDontSee('action="'.route('admin.orders.artwork-proofs.store', $order).'"', false);
        $dom = new \DOMDocument();
        $dom->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(2, $xpath->query("//*[@id='order-artwork-proofs']//*[@data-artwork-current='true']")->length);
        $this->assertSame(1, $xpath->query("//*[@id='order-artwork-proofs']//*[@data-artwork-proof-id='{$local->id}' and @data-artwork-current='false']")->length);
        $this->assertNotNull($dom->getElementById('order-artwork-conversation'));
        $this->assertSame(0, $xpath->query("//*[@id='order-artwork-conversation']//form")->length, 'Linked artwork retains its existing external reply workflow.');
    }

    public function test_approval_summary_does_not_mark_missing_required_artwork_as_approved(): void
    {
        [, $order, $item] = $this->orderForCustomer();
        $proof = $this->proofFor($item);
        $proof->update(['status' => ArtworkProof::APPROVED, 'approved_at' => now()]);
        $line = $order->items()->create([
            'product_name' => 'Unsent line', 'quantity' => 1, 'unit_price' => 10, 'line_total' => 10,
            'customization' => ['artwork_required' => true],
        ]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $url = route('admin.orders.show', $order);
        $this->actingAs($admin, 'admin')->get($url)->assertOk()->assertSeeText('Not all artwork sent');
        $line->update(['customization' => ['artwork_required' => false]]);
        $this->get($url)->assertOk()->assertSeeText('Published proofs approved')->assertDontSeeText('Not all artwork sent');
        $line->update(['cancelled_quantity' => 1, 'customization' => ['artwork_required' => true]]);
        $this->get($url)->assertOk()->assertDontSeeText('Not all artwork sent')->assertDontSeeText('Published proofs approved');
        $this->assertSame(ArtworkProof::APPROVED, $proof->fresh()->status);
    }

    private function asCustomer(User $user): static
    {
        $this->withSession([EnforceCustomerSessionVersion::SESSION_KEY => (int) $user->auth_session_version]);
        return $this->actingAs($user, 'web');
    }

    /** @return array{User, Order, OrderItem} */
    private function orderForCustomer(): array
    {
        $owner = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $order = Order::query()->create([
            'user_id' => $owner->id,
            'order_number' => 'NP-'.Str::upper(Str::random(10)),
            'status' => 'proof_approval',
            'payment_status' => 'paid',
            'fulfillment_status' => 'unfulfilled',
            'currency' => 'USD',
            'customer_name' => $owner->name,
            'customer_email' => $owner->email,
            'subtotal' => 60,
            'grand_total' => 60,
            'total_quantity' => 2,
            'placed_at' => now(),
        ]);
        $item = $order->items()->create([
            'product_name' => 'Custom Basketball Jersey',
            'quantity' => 2,
            'unit_price' => 30,
            'line_total' => 60,
        ]);
        return [$owner, $order, $item];
    }

    private function proofFor(OrderItem $item): ArtworkProof
    {
        Storage::disk('local')->put('artwork-proofs/testing/proof.pdf', '%PDF-1.4 test content');
        return ArtworkProof::query()->create([
            'order_id' => $item->order_id,
            'order_item_id' => $item->id,
            'version' => 1,
            'status' => ArtworkProof::PENDING,
            'design_name' => 'Raptors - White',
            'file_path' => 'artwork-proofs/testing/proof.pdf',
            'original_name' => 'proof.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 25,
        ]);
    }
}
