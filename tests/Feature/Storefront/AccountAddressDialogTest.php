<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\CountryCallingCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountAddressDialogTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_address_dialog_saves_real_fields_and_reopens_after_invalid_input(): void
    {
        $owner = $this->customer();
        $this->signIn($owner);
        $this->get(route('account.addresses.index', ['add' => 1]))->assertOk()
            ->assertSee('data-acct-modal-initial', false)->assertSee('Address nickname')->assertSee('Use for')
            ->assertSee('Search your saved addresses')->assertSee('Recipient name')->assertSee('Save Changes');
        $data = $this->address();
        $this->from(route('account.addresses.index', ['add' => 1]))
            ->post(route('account.addresses.store'), array_merge($data, ['nickname' => '']))
            ->assertSessionHasErrors('nickname');
        $this->get(route('account.addresses.index', ['add' => 1]))->assertSee('data-acct-modal-initial', false)
            ->assertSee('River Testing');
        $this->post(route('account.addresses.store'), $data)
            ->assertRedirect(route('account.addresses.index'))->assertSessionHasNoErrors();
        $address = $owner->customerAddresses()->sole();
        $this->assertSame('Test office', $address->nickname);
        $this->assertSame('business', $address->premises_type);
        $this->assertSame('River Testing', $address->formattedName());
        $this->assertTrue($address->is_default);
        $this->get(route('account.addresses.index'))->assertOk()->assertSee('Test office')
            ->assertSee('Synthetic road')->assertDontSee('data-acct-modal-initial', false);
    }

    public function test_address_lookup_and_edit_never_include_another_customers_records(): void
    {
        $owner = $this->customer();
        $this->signIn($owner);
        $this->post(route('account.addresses.store'), $this->address())->assertSessionHasNoErrors();
        $saved = $owner->customerAddresses()->sole();
        $this->get(route('account.addresses.index', ['edit' => $saved->id]))
            ->assertOk()->assertSee('data-acct-modal-initial', false)->assertSee('Test office');
        $this->patch(route('account.addresses.update', $saved), array_merge($this->address(), [
            'nickname' => 'Home', 'premises_type' => 'residential', 'delivery_instruction' => 'Use front door',
        ]))->assertSessionHasNoErrors();
        $this->assertSame('Home', $saved->fresh()->nickname);
        $this->assertSame('Use front door', $saved->fresh()->delivery_instruction);
        $this->signIn($this->customer());
        $this->get(route('account.addresses.index'))->assertOk()->assertDontSee('Synthetic road')
            ->assertDontSee('Use front door');
        $this->get(route('account.addresses.index', ['edit' => $saved->id]))->assertNotFound();
        $this->patch(route('account.addresses.update', $saved), $this->address())->assertNotFound();
    }

    private function address(): array
    {
        CountryCallingCode::query()->updateOrCreate(['iso_code' => 'GB'], [
            'country_name' => 'United Kingdom', 'dial_code' => '+44', 'is_active' => true,
        ]);

        return ['type' => 'shipping', 'recipient_name' => 'River Testing', 'nickname' => 'Test office',
            'premises_type' => 'business', 'country' => 'United Kingdom', 'postal_code' => 'AB1 2CD',
            'address_line_1' => '101 Synthetic road', 'city' => 'Test City'];
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => 'customer', 'is_active' => true]);
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user, 'web')->withSession([EnforceCustomerSessionVersion::SESSION_KEY => (int) $user->auth_session_version]);
    }
}
