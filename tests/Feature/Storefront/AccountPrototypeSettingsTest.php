<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\CountryCallingCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountPrototypeSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_edits_their_address_without_creating_a_duplicate_or_erasing_delivery_notes(): void
    {
        $owner = $this->customer();
        $this->signIn($owner);
        $data = $this->addressData();
        $saved = $owner->customerAddresses()->create($data + ['delivery_instruction' => 'Synthetic note', 'is_default' => true]);

        $this->get(route('account.addresses.index', ['edit' => $saved->id]))
            ->assertOk()->assertSee('Edit address')->assertSee('Synthetic Street');
        $this->patch(route('account.addresses.update', $saved), array_merge($data, ['address_line_1' => 'Revised street', 'is_default' => '1']))
            ->assertSessionHasNoErrors()->assertRedirect(route('account.addresses.index'));
        $this->assertSame(1, $owner->customerAddresses()->count());
        $this->assertSame('Revised street', $saved->fresh()->address_line_1);
        $this->assertSame('Synthetic note', $saved->fresh()->delivery_instruction);
        $this->assertTrue($saved->fresh()->is_default);
    }

    public function test_address_edit_is_owner_scoped_and_still_validated(): void
    {
        $owner = $this->customer();
        $data = $this->addressData();
        $saved = $owner->customerAddresses()->create($data);
        $this->signIn($this->customer());
        $this->get(route('account.addresses.index', ['edit' => $saved->id]))->assertNotFound();
        $this->patch(route('account.addresses.update', $saved), $data)->assertNotFound();

        $this->signIn($owner);
        $this->from(route('account.addresses.index', ['edit' => $saved->id]))
            ->patch(route('account.addresses.update', $saved), array_merge($data, ['city' => '']))
            ->assertSessionHasErrors('city');
        $this->assertSame('Test City', $saved->fresh()->city);
    }

    public function test_payment_reference_page_does_not_accept_card_details(): void
    {
        $this->signIn($this->customer());
        $this->get(route('account.payment-methods.index', ['add' => 1]))
            ->assertOk()->assertSee('New cards cannot be saved directly')
            ->assertDontSee('autocomplete="cc-number"', false)
            ->assertDontSee('autocomplete="cc-csc"', false);
        $this->assertNull(app('router')->getRoutes()->getByName('account.payment-methods.store'));
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => 'customer', 'is_active' => true]);
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user, 'web')->withSession([EnforceCustomerSessionVersion::SESSION_KEY => (int) $user->auth_session_version]);
    }

    private function addressData(): array
    {
        CountryCallingCode::query()->updateOrCreate(['iso_code' => 'GB'], [
            'country_name' => 'United Kingdom', 'dial_code' => '+44', 'is_active' => true,
        ]);

        return [
            'type' => 'shipping', 'first_name' => 'Alex', 'last_name' => 'Test', 'address_line_1' => 'Synthetic Street',
            'country' => 'United Kingdom', 'city' => 'Test City', 'postal_code' => 'AB1 2CD',
        ];
    }
}
