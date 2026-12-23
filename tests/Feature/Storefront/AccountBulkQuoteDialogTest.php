<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\BulkQuoteRequest;
use App\Models\CountryCallingCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AccountBulkQuoteDialogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['transactional_email.enabled' => false, 'flowtrack.enabled' => false,
            'services.recaptcha.site_key' => 'fake-public', 'services.recaptcha.secret_key' => 'fake-secret']);
        Storage::fake('local');
        Http::preventStrayRequests();
        Http::fake(['www.google.com/recaptcha/api/siteverify' => Http::response([
            'success' => true, 'hostname' => parse_url(config('app.url'), PHP_URL_HOST),
        ])]);
    }

    private function owner(): User
    {
        return User::factory()->create(['role' => 'customer', 'is_active' => true, 'email_verified_at' => now()]);
    }

    private function login(User $customer): void
    {
        $this->actingAs($customer, 'web')->withSession([
            EnforceCustomerSessionVersion::SESSION_KEY => (int) $customer->auth_session_version,
        ]);
    }

    private function payload(): array
    {
        $code = CountryCallingCode::query()->firstOrCreate(['iso_code' => 'GB'], [
            'country_name' => 'United Kingdom', 'dial_code' => '+44', 'is_active' => true,
        ]);
        return ['_quote_dialog' => 'yes', 'organization' => 'Example Sports Club',
            'full_name' => 'Example Customer', 'country' => $code->country_name,
            'phone' => '7700900123', 'phone_country_code_id' => $code->id,
            'quote_product' => 'Warmup jersey', 'quote_quantity' => 40, 'quote_sizes' => 'S, M',
            'quote_material' => 'Cotton', 'quote_colors' => 'Red', 'additional_notes' => 'No sleeve numbers.',
            'shipping_address' => '12 Example Street, London', 'needed_by' => today()->addDays(20)->toDateString(),
            'g-recaptcha-response' => 'fixture','company' => ''];
    }

    public function test_compact_quote_persists_actual_details_to_authenticated_customer_and_private_storage(): void
    {
        $owner = $this->owner();
        $other = $this->owner();
        $this->login($owner);
        $payload = $this->payload();
        $this->get(route('account.bulk-quotes.index'))->assertOk()->assertSee('data-acct-modal-open="quote-request"', false)
            ->assertSee('Team / Organisation')->assertSeeText('Reference file (Optional)')->assertSee('data-acct-attachment', false)->assertSeeText('10 MB / file · 1 file')->assertSee(route('account.bulk-quotes.store'));
        $response = $this->post(route('account.bulk-quotes.store'), $payload + [
            'email' => $other->email, 'user_id' => $other->id,
            'attachment' => UploadedFile::fake()->createWithContent('reference.pdf', "%PDF-1.4\n%test\n%%EOF"),
        ]);
        $response->assertSessionHasNoErrors();
        $quote = BulkQuoteRequest::query()->sole();
        $response->assertRedirect(route('account.bulk-quotes.show', $quote->reference));
        self::assertEquals($owner->id, $quote->user_id);
        self::assertSame($owner->email, $quote->email);
        self::assertSame(40, data_get($quote->product_information, 'selected_products.0.quantity'));
        self::assertSame('Cotton', data_get($quote->product_information, 'selected_products.0.material'));
        self::assertSame('No sleeve numbers.', $quote->additional_notes);
        Storage::disk('local')->assertExists($quote->attachment['path']);
        $this->login($other);
        $this->get(route('account.bulk-quotes.show', $quote->reference))->assertNotFound();
    }

    public function test_guest_cannot_submit_account_popup_as_a_guest_request(): void
    {
        $this->post(route('account.bulk-quotes.store'), $this->payload())->assertRedirect();
        $this->assertDatabaseCount('bulk_quote_requests', 0);
    }

    public function test_captcha_needed_date_and_real_product_fields_remain_required(): void
    {
        $this->login($this->owner());
        $data = $this->payload();
        $data['attachment'] = UploadedFile::fake()->createWithContent('note.txt', 'plain text not a reference image');
        unset($data['g-recaptcha-response'], $data['needed_by'], $data['quote_material']);
        $this->from(route('account.bulk-quotes.index'))->post(route('account.bulk-quotes.store'), $data)
            ->assertRedirect(route('account.bulk-quotes.index'))->assertSessionHasErrors(['g-recaptcha-response', 'needed_by', 'quote_products.0.material', 'attachment']);
        $this->assertDatabaseCount('bulk_quote_requests', 0);
    }
}
