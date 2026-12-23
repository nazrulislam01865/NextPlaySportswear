<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\BulkQuoteRequest;
use App\Models\ContactMessage;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountSupportTicketPopupTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): User
    {
        return User::factory()->create(['role' => 'customer', 'is_active' => true, 'email_verified_at' => now()]);
    }

    private function authenticate(User $user): void
    {
        config(['transactional_email.enabled' => false]);
        $this->actingAs($user, 'web')->withSession([EnforceCustomerSessionVersion::SESSION_KEY => (int) $user->auth_session_version]);
    }

    private function payload(): array
    {
        return ['topic' => 'shipping', 'subject' => 'Expected delivery date', 'message' => 'Please confirm the scheduled dispatch date.'];
    }

    private function quote(User $user): BulkQuoteRequest
    {
        return BulkQuoteRequest::create([
            'user_id' => $user->id, 'reference' => 'BQ-TICKET-'.$user->id, 'full_name' => $user->name, 'email' => $user->email,
            'organization' => 'Example Club', 'phone' => '5550100', 'product_type' => 'Uniforms', 'estimated_quantity' => '10-49',
            'sizes_needed' => 'S, M', 'needed_by' => now()->addDays(20), 'artwork_details' => 'Team logo',
            'shipping_address' => 'Example address', 'country' => 'United States', 'status' => 'new',
        ]);
    }

    private function order(User $user): Order
    {
        return Order::create(['user_id' => $user->id, 'order_number' => 'NP-TICKET-'.$user->id,
            'customer_name' => $user->name, 'customer_email' => $user->email]);
    }

    public function test_guests_cannot_submit_and_incomplete_forms_do_not_save(): void
    {
        $this->post(route('account.support.store'), $this->payload())->assertRedirect();
        $this->authenticate($this->customer());
        $this->from(route('account.support.index'))->post(route('account.support.store'), [
            'topic' => 'not-valid', 'message' => 'short',
        ])->assertRedirect(route('account.support.index'))
            ->assertSessionHasErrors(['topic', 'message', 'subject'], null, 'supportTicket');
        $this->assertDatabaseCount('contact_messages', 0);
        $this->withCookie(config('session.cookie'), session()->getId())->get(route('account.support.index'))
            ->assertOk()->assertSee('data-acct-modal-initial', false)->assertSee('support-subject-err', false);
    }

    public function test_only_owned_references_can_be_seen_and_saved(): void
    {
        $user = $this->customer(); $other = $this->customer();
        $order = $this->order($user); $foreignOrder = $this->order($other);
        $quote = $this->quote($user); $foreignQuote = $this->quote($other);
        $this->authenticate($user);
        $this->get(route('account.support.index'))->assertOk()->assertSee('Raise a Support Ticket')
            ->assertSee($order->order_number)->assertSee($quote->reference)
            ->assertDontSee($foreignOrder->order_number)->assertDontSee($foreignQuote->reference);
        foreach (['order:'.$foreignOrder->id, 'quote:'.$foreignQuote->id] as $badReference) {
            $this->post(route('account.support.store'), $this->payload() + ['related' => $badReference])
                ->assertSessionHasErrors(['related'], null, 'supportTicket');
        }
        $this->assertDatabaseCount('contact_messages', 0);
        $this->post(route('account.support.store'), $this->payload() + ['related' => 'order:'.$order->id])
            ->assertSessionHasNoErrors()->assertRedirect(route('account.support.index'));
        $this->assertDatabaseHas('contact_messages', ['customer_user_id' => $user->id, 'order_number' => $order->order_number, 'quote_reference' => null]);
        $this->post(route('account.support.store'), $this->payload() + ['related' => 'quote:'.$quote->id])
            ->assertSessionHasNoErrors()->assertRedirect(route('account.support.index'));
        $this->assertDatabaseHas('contact_messages', ['customer_user_id' => $user->id, 'order_number' => null, 'quote_reference' => $quote->reference]);
    }

    public function test_saved_ticket_uses_session_identity_encrypted_subject_and_private_attachment(): void
    {
        Storage::fake('local');
        $owner = $this->customer(); $other = $this->customer();
        $this->authenticate($owner);
        $this->post(route('account.support.store'), $this->payload() + [
            'customer_user_id' => $other->id, 'name' => $other->name, 'email' => $other->email, 'status' => 'closed',
            'attachment' => UploadedFile::fake()->createWithContent('Dispatch.pdf', "%PDF-1.4\nExample\n%%EOF"),
        ])->assertSessionHasNoErrors()->assertRedirect(route('account.support.index'));
        $ticket = ContactMessage::sole();
        $this->assertSame((int) $owner->id, (int) $ticket->customer_user_id);
        $this->assertSame($owner->email, $ticket->email);
        $this->assertSame('new', $ticket->status);
        $this->assertSame('Expected delivery date', $ticket->subject);
        $this->assertNotSame($ticket->subject, DB::table('contact_messages')->value('subject'));
        $this->assertStringStartsWith('contact-messages/'.$ticket->id.'/', $ticket->attachment_path);
        Storage::disk('local')->assertExists($ticket->attachment_path);
        $this->get(route('account.support.show', $ticket->id))->assertOk()->assertSee($ticket->subject)->assertSee($ticket->message);
        $this->authenticate($other);
        $this->get(route('account.support.show', $ticket->id))->assertNotFound();
    }
}
