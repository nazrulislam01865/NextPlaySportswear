<?php

namespace Tests\Feature\Admin;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\CustomerReferral;
use App\Models\Order;
use App\Models\RewardProgramSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class RegionalRewardAdminTest extends TestCase
{
    use RefreshDatabase;

    private function values(string $target, string $reward, string $give, string $get, string $minimum): array
    {
        return array_combine(RewardProgramSetting::AMOUNT_FIELDS, [$target, $reward, $give, $get, $minimum]);
    }

    public function test_admin_saves_independent_programmes_and_an_old_form_does_not_remove_gbp(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin, 'admin');
        $us = $this->values('120.00', '12.00', '14.25', '13.75', '51.00');
        $uk = $this->values('78.00', '0.00', '7.25', '8.75', '26.50');
        $flags = ['is_active' => '1', 'referral_enabled' => '1'];
        $route = route('admin.reward-program.update');
        $this->put($route, $us + $flags + ['regional_amounts' => ['GBP' => $uk]])->assertSessionHasNoErrors();
        $this->get(route('admin.reward-program.edit'))->assertOk()
            ->assertSee('United Kingdom (GBP)')->assertSee('United States (USD)')
            ->assertSee('name="regional_amounts[GBP][referral_friend_reward_amount]"', false)
            ->assertSee('Give £7.25. Get £8.75.')->assertSee('Give $14.25. Get $13.75.');
        self::assertSame(0.0, (float) RewardProgramSetting::current()->forCurrency('GBP')['default_reward_amount']);

        $this->put($route, $us + $flags)->assertSessionHasNoErrors();
        self::assertSame(7.25, (float) RewardProgramSetting::current()->forCurrency('GBP')['referral_friend_reward_amount']);
        $this->put($route, $us + $flags + ['regional_amounts' => ['GBP' => ['default_progress_target' => 1]]])
            ->assertSessionHasErrors('regional_amounts.GBP.referral_friend_reward_amount');
        self::assertSame(7.25, (float) RewardProgramSetting::current()->forCurrency('GBP')['referral_friend_reward_amount']);
        $this->put($route, $us + $flags + ['regional_amounts' => ['GBP' => array_fill_keys(array_keys($uk), '')]])
            ->assertSessionHasNoErrors();
        self::assertNull(RewardProgramSetting::current()->forCurrency('GBP'));
        self::assertSame(14.25, (float) RewardProgramSetting::current()->forCurrency('USD')['referral_friend_reward_amount']);
    }

    public function test_admin_grants_and_progress_edit_one_currency_and_account_history_uses_actual_denominations(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $this->actingAs($admin, 'admin');
        $grant = route('admin.customers.rewards.store', $customer);
        $this->post($grant, ['reward_currency' => 'GBP', 'amount' => '7.25', 'reason' => 'UK service recovery'])
            ->assertSessionHasNoErrors();
        $this->post($grant, ['reward_currency' => 'USD', 'amount' => '21.75', 'reason' => 'US loyalty grant'])
            ->assertSessionHasNoErrors();
        $this->post($grant, ['reward_currency' => 'gbx', 'amount' => '100', 'reason' => 'Invalid currency'])
            ->assertSessionHasErrors('reward_currency');
        $this->patch(route('admin.customers.rewards.update', $customer), [
            'reward_currency' => 'GBP', 'progress_amount' => '12.25', 'progress_target_override' => '22', 'reward_amount_override' => '6.50',
        ])->assertSessionHasNoErrors();
        $this->get(route('admin.customers.show', ['customer' => $customer, 'reward_currency' => 'GBP']))->assertOk()
            ->assertSee('£7.25')->assertSee('UK service recovery')->assertDontSee('US loyalty grant')
            ->assertSee('name="progress_amount" value="12.25"', false);
        $this->get(route('admin.customers.show', ['customer' => $customer, 'reward_currency' => 'USD']))->assertOk()
            ->assertSee('$21.75')->assertSee('US loyalty grant')->assertDontSee('UK service recovery');
        $this->assertDatabaseMissing('customer_reward_profiles', ['user_id' => $customer->id, 'currency' => 'USD']);
        auth('admin')->logout();

        // A UK shopper can still review a historical US order without relabelling the discount as GBP.
        $this->configureStorefrontDefaultFixture('GBP');
        $usOrder = $this->order($customer, 'US-OLD', 'USD', 2.75);
        $ukOrder = $this->order($customer, 'UK-OLD', 'GBP', 3.25);
        foreach ([['GBP', $ukOrder, '8.75'], ['USD', $usOrder, '42.00']] as [$currency, $order, $bonus]) {
            CustomerReferral::create(['referrer_id' => $customer->id, 'order_id' => $order->id, 'currency' => $currency,
                'status' => 'pending', 'friend_reward_amount' => 1, 'referrer_reward_amount' => $bonus, 'minimum_order' => 0]);
        }
        $this->actingAs($customer, 'web')->withSession([EnforceCustomerSessionVersion::SESSION_KEY => (int) $customer->auth_session_version]);
        $this->get(route('account.referrals'))->assertOk()->assertSee('£7.25')->assertSee('My Referrals (1)')
            ->assertSee('£8.75 (after paid order completes)')->assertDontSee('42.00 (after paid order completes)');
        $this->get(route('account.rewards', ['tab' => 'discounts']))->assertOk()
            ->assertSee('−$2.75')->assertSee('−£3.25')->assertDontSee('−£2.75');
    }

    public function test_non_manager_cannot_save_regional_values_or_grant_credits(): void
    {
        $admin = User::factory()->create(['role' => 'support_agent', 'is_active' => true]);
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $this->actingAs($admin, 'admin');
        $this->put(route('admin.reward-program.update'), [])->assertForbidden();
        $this->post(route('admin.customers.rewards.store', $customer), ['reward_currency' => 'GBP', 'amount' => '7.25', 'reason' => 'Unauthorised'])->assertForbidden();
        $this->assertDatabaseMissing('reward_transactions', ['description' => 'Unauthorised']);
    }

    private function order(User $owner, string $number, string $currency, float $discount): Order
    {
        return Order::create(['user_id' => $owner->id, 'order_number' => $number, 'status' => 'completed',
            'payment_status' => 'paid', 'fulfillment_status' => 'fulfilled', 'currency' => $currency,
            'customer_name' => $owner->name, 'customer_email' => $owner->email, 'subtotal' => 45,
            'customization_total' => 0, 'discount_total' => $discount, 'shipping_total' => 0, 'tax_total' => 0,
            'grand_total' => 45 - $discount, 'total_quantity' => 1, 'placed_at' => now()]);
    }
}
