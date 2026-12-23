<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\Order;
use App\Models\RewardProgramSetting;
use App\Models\RewardTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountRewardsReferralsScreenTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_groups_use_live_amounts_and_referrals_and_leave_credit_opt_in_to_the_cart(): void
    {
        config(['storefront.checkout_enabled' => true]);
        $owner = $this->customer();
        $other = $this->customer();
        foreach ([[$owner, 'Owner grant', 11.25], [$other, 'Private other grant', 5.50]] as [$user, $label, $amount]) {
            RewardTransaction::create(['user_id' => $user->id, 'type' => 'admin_grant', 'status' => 'posted', 'amount' => $amount, 'description' => $label]);
        }
        RewardProgramSetting::current()->update(['referral_friend_reward_amount' => 7.25, 'referral_referrer_reward_amount' => 9]);
        $this->asCustomer($owner);
        $this->get(route('account.rewards'))->assertOk()->assertSee('Rewards & Referrals')->assertSee('$11.25')->assertSee('Owner grant')
            ->assertDontSee('Private other grant')->assertSee('Give $7.25. Get $9.')->assertSee(route('cart.index'))->assertSee('Copy')
            ->assertSessionMissing('nextplay_rewards.use_balance');
        $this->get(route('account.referrals'))->assertOk()->assertViewHas('tab', 'referrals')->assertSee('You have not referred anyone yet.');
    }

    public function test_paused_programme_and_closed_checkout_never_offer_an_active_link_or_misleading_credit_action(): void
    {
        config(['storefront.checkout_enabled' => false]);
        $this->asCustomer($this->customer());
        $this->get(route('account.rewards'))->assertOk()->assertSee('Checkout is currently paused.')->assertSee('disabled>Try in Checkout', false);
        RewardProgramSetting::current()->update(['is_active' => false]);
        $this->get(route('account.referrals'))->assertOk()->assertSee('Refer a Friend is currently paused')->assertDontSee('id="referral-share-url"', false)
            ->assertDontSee('referralShareActions(', false)->assertSee('The rewards programme is paused.');
    }

    public function test_discounts_are_from_the_signed_in_users_own_discounted_orders_only(): void
    {
        $owner = $this->customer();
        $other = $this->customer();
        foreach ([[$owner, 'A-OWN', 5.25], [$other, 'B-PRIVATE', 7], [$owner, 'A-FULL-PRICE', 0]] as [$user, $number, $discount]) {
            Order::create(['user_id' => $user->id, 'order_number' => $number, 'status' => 'completed', 'payment_status' => 'paid', 'fulfillment_status' => 'fulfilled',
                'currency' => 'USD', 'customer_name' => $user->name, 'customer_email' => $user->email, 'subtotal' => 45, 'customization_total' => 0,
                'discount_total' => $discount, 'shipping_total' => 0, 'tax_total' => 0, 'grand_total' => 45 - $discount, 'total_quantity' => 1, 'placed_at' => now()]);
        }
        $url = route('account.rewards', ['tab' => 'discounts']);
        $this->get($url)->assertRedirect(route('login'));
        $this->asCustomer($owner);
        $this->get($url)->assertOk()->assertViewHas('tab', 'discounts')->assertSee('Order A-OWN')->assertSee('−$5.25')
            ->assertDontSee('B-PRIVATE')->assertDontSee('A-FULL-PRICE');
    }

    private function customer(): User
    {
        return User::factory()->create(['role' => 'customer', 'is_active' => true]);
    }

    private function asCustomer(User $user): void
    {
        $this->actingAs($user, 'web')->withSession([EnforceCustomerSessionVersion::SESSION_KEY => (int) $user->auth_session_version]);
    }
}
