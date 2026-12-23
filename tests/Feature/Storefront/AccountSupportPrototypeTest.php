<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\BulkQuoteRequest;
use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AccountSupportPrototypeTest extends TestCase
{
    use RefreshDatabase;

    private function customer(): User
    {
        return User::factory()->create(['role' => 'customer', 'is_active' => true, 'email_verified_at' => now()]);
    }

    private function contact(?User $owner, string $number, string $status = 'new'): ContactMessage
    {
        $ticket = new ContactMessage([
            'name' => 'Example Customer', 'email' => 'test@example.test', 'topic' => 'shipping',
            'order_number' => $number, 'message' => 'Please confirm the dispatch date.',
            'internal_note' => 'Private handling instruction', 'status' => $status,
        ]);
        $ticket->customer_user_id = $owner?->id;
        $ticket->save();

        return $ticket;
    }

    public function test_private_ticket_list_and_detail_exclude_foreign_and_unowned_records(): void
    {
        $owner = $this->customer();
        $other = $this->customer();
        $mine = $this->contact($owner, 'NP-EXAMPLE-001');
        $closed = $this->contact($owner, 'NP-EXAMPLE-004', 'closed');
        $foreign = $this->contact($other, 'NP-EXAMPLE-002');
        $legacy = $this->contact(null, 'NP-EXAMPLE-003');
        $this->get(route('account.support.index'))->assertRedirect();
        $this->get(route('account.support.show', $mine->id))->assertRedirect();
        $this->actingAs($owner, 'web')->withSession([EnforceCustomerSessionVersion::SESSION_KEY => (int) $owner->auth_session_version])->get(route('account.support.index'))->assertOk()->assertSee('1 open')
            ->assertSee($mine->order_number)->assertSee($closed->order_number)->assertDontSee($foreign->order_number)->assertDontSee($legacy->order_number);
        $this->get(route('account.support.show', $mine->id))->assertOk()
            ->assertSee('Please confirm the dispatch date.')->assertDontSee('Private handling instruction');
        $this->get(route('account.support.show', $foreign->id))->assertNotFound();
        $this->get(route('account.support.show', $legacy->id))->assertNotFound();
    }

    public function test_contact_form_uses_session_owner_only_and_never_links_anonymous_by_email(): void
    {
        $owner = $this->customer();
        $other = $this->customer();
        config(['transactional_email.enabled' => false, 'services.recaptcha.site_key' => 'test-key', 'services.recaptcha.secret_key' => 'test-secret']);
        Http::fake(['https://www.google.com/recaptcha/api/siteverify' => Http::response(['success' => true, 'hostname' => parse_url(route('contact.store'), PHP_URL_HOST)])]);
        $form = [
            'name' => 'Demo Customer', 'email' => $other->email, 'topic' => 'shipping', 'order_number' => 'NP-DEMO-01',
            'message' => 'Please confirm the dispatch date.', 'customer_user_id' => $other->id,
            'g-recaptcha-response' => 'test-token',
        ];
        $this->post(route('contact.store'), $form)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('contact_messages', ['customer_user_id' => null, 'order_number' => 'NP-DEMO-01']);
        $this->actingAs($owner, 'web')->withSession([EnforceCustomerSessionVersion::SESSION_KEY => (int) $owner->auth_session_version])->post(route('contact.store'), array_merge($form, ['order_number' => 'NP-DEMO-02']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('contact_messages', ['customer_user_id' => $owner->id, 'order_number' => 'NP-DEMO-02']);
        $this->get(route('account.support.index'))->assertOk()->assertSee('NP-DEMO-02')->assertDontSee('NP-DEMO-01');
    }

    public function test_quote_list_separates_confirmed_and_converted_and_does_not_expose_draft_prices(): void
    {
        $owner = $this->customer();
        $base = [
            'user_id' => $owner->id, 'full_name' => 'Demo Customer', 'organization' => 'Demo Club',
            'email' => $owner->email, 'phone' => '5550100', 'product_type' => 'Basketball uniforms',
            'estimated_quantity' => '10-49', 'sizes_needed' => 'S, M', 'needed_by' => now()->addDays(20), 'artwork_details' => 'Names and numbers', 'shipping_address' => 'Example address', 'country' => 'United States',
        ];
        foreach (['new', 'accepted', 'converted'] as $status) {
            BulkQuoteRequest::create($base + ['status' => $status, 'reference' => 'BQ-'.$status, 'quoted_amount' => 912.34, 'quote_currency' => 'USD']);
        }
        $this->actingAs($owner, 'web')->withSession([EnforceCustomerSessionVersion::SESSION_KEY => (int) $owner->auth_session_version])->get(route('account.bulk-quotes.index'))->assertOk()
            ->assertSee('View Quote')->assertSee('BQ-new')->assertDontSee('912.34');
        $this->get(route('account.bulk-quotes.index', ['status' => 'confirmed']))->assertOk()->assertSee('BQ-accepted')->assertDontSee('BQ-converted');
        $this->get(route('account.bulk-quotes.index', ['status' => 'converted']))->assertOk()->assertSee('BQ-converted')->assertDontSee('BQ-accepted');
    }
}
