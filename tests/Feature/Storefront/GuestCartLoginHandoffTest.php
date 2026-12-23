<?php

namespace Tests\Feature\Storefront;

use App\Models\Coupon;
use App\Models\Product;
use App\Models\ShoppingCart;
use App\Models\User;
use App\Services\Cart\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\InteractsWithGoogleOAuth;
use Tests\TestCase;

final class GuestCartLoginHandoffTest extends TestCase
{
    use InteractsWithGoogleOAuth;
    use RefreshDatabase;

    private function product(): Product
    {
        return Product::query()->create([
            'name' => 'Travel kit', 'slug' => 'handoff-travel-kit', 'sku' => 'QA-HANDOFF',
            'status' => 'active', 'is_active' => true, 'published_at' => now()->subDay(),
            'base_price' => 20, 'currency' => 'USD', 'minimum_quantity' => 1, 'is_customizable' => false,
            'track_inventory' => false, 'product_profile' => 'bag', 'jersey_roster_enabled' => false,
            'shipping_methods_enabled' => false, 'production_methods_enabled' => false,
        ]);
    }

    public function test_guest_product_and_discount_survive_checkout_sign_in_without_changing_checkout_access(): void
    {
        config(['storefront.checkout_enabled' => true]);
        $product = $this->product();
        $owner = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $guestSession = Str::random(40);
        $this->withCookie(config('session.cookie'), $guestSession);
        $this->post(route('cart.items.store'), ['product_slug' => $product->slug, 'quantity' => 2, 'notes' => 'Team kit'])
            ->assertSessionHasNoErrors()->assertRedirect(route('cart.index'));
        $cart = ShoppingCart::query()->whereNull('user_id')->where('session_id', $guestSession)->sole();
        $before = $cart->items()->sole();
        Coupon::query()->create(['name' => 'Handoff coupon', 'code' => 'KIT10', 'discount_type' => 'percentage', 'discount_value' => 10, 'is_active' => true]);
        app(CartService::class)->applyCoupon('KIT10');
        $this->get(route('checkout.index'))->assertRedirect(route('login'));
        $login = $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'password']);
        $login->assertSessionHasNoErrors()->assertRedirect(route('checkout.index'));
        $this->assertAuthenticatedAs($owner);
        $this->assertNotSame($guestSession, session()->getId());
        $this->assertDatabaseHas('shopping_carts', ['id' => $cart->id, 'user_id' => $owner->id, 'status' => 'active', 'coupon_code' => 'KIT10']);
        $this->assertSame($before->customization, $cart->fresh()->items()->sole()->customization);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->get(route('cart.index'))->assertOk()->assertSee('Travel kit');
        $totals = app(CartService::class)->summary();
        $this->assertCount(1, $totals['items']);
        $this->assertSame(2, (int) $totals['items'][0]['quantity']);
        $this->assertSame(40.0, (float) $totals['subtotal']);
        $this->assertSame(4.0, (float) $totals['discount']);
    }

    public function test_identical_saved_and_guest_size_grids_keep_every_size_after_sign_in(): void
    {
        $product = $this->product();
        $group = $product->sizeGroups()->create(['name' => 'Team sizes', 'code' => 'team', 'is_active' => true]);
        foreach (['s', 'l'] as $size) {
            $group->sizes()->create(['label' => strtoupper($size), 'code' => $size, 'is_active' => true]);
        }
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $guestSession = Str::random(40);
        $this->withCookie(config('session.cookie'), $guestSession);
        $this->post(route('cart.items.store'), [
            'product_slug' => $product->slug, 'quantity' => 3,
            'configuration_json' => json_encode(['quantities' => ['team:s' => 1, 'team:l' => 2]], JSON_THROW_ON_ERROR),
        ])->assertSessionHasNoErrors()->assertRedirect(route('cart.index'));
        $guest = ShoppingCart::query()->where('session_id', $guestSession)->sole();
        $guestLine = $guest->items()->sole();
        $this->assertSame(['team:s' => 1, 'team:l' => 2], $guestLine->customization['configuration']['quantities']);
        $existing = ShoppingCart::query()->create(['user_id' => $customer->id, 'status' => 'active']);
        $savedLine = $guestLine->replicate();
        $savedLine->shopping_cart_id = $existing->id;
        $savedLine->save();
        $this->post(route('login.store'), ['email' => $customer->email, 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertSame('merged', $guest->fresh()->status);
        $merged = $existing->items()->sole();
        $this->assertSame(6, $merged->quantity);
        $this->assertSame(['team:s' => 2, 'team:l' => 4], $merged->customization['configuration']['quantities']);
    }

    public function test_roster_and_private_file_references_remain_on_their_original_lines(): void
    {
        $product = $this->product();
        $product->update(['jersey_roster_enabled' => true]);
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $guestSession = Str::random(40);
        $this->withCookie(config('session.cookie'), $guestSession);
        $this->post(route('cart.items.store'), [
            'product_slug' => $product->slug, 'quantity' => 2,
            'configuration_json' => json_encode(['roster_enabled' => true, 'roster' => [
                ['values' => ['name' => 'One']], ['values' => ['name' => 'Two']],
            ]], JSON_THROW_ON_ERROR),
        ])->assertSessionHasNoErrors()->assertRedirect(route('cart.index'));
        $guest = ShoppingCart::query()->where('session_id', $guestSession)->sole();
        $line = $guest->items()->sole();
        $details = $line->customization;
        $details['personalization_files'] = [['row' => 1, 'key' => 'crest', 'path' => 'customer-personalization/test/crest.png', 'original_name' => 'crest.png']];
        $details['artwork_files'] = [['path' => 'customer-artwork/test/team.pdf', 'original_name' => 'team.pdf']];
        $line->update(['customization' => $details]);
        $existing = ShoppingCart::query()->create(['user_id' => $customer->id, 'status' => 'active']);
        $saved = $line->replicate();
        $saved->shopping_cart_id = $existing->id;
        $saved->save();

        $this->post(route('login.store'), ['email' => $customer->email, 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertSame(2, $existing->items()->count());
        $this->assertSame(4, (int) $existing->items()->sum('quantity'));
        foreach ($existing->items()->get() as $item) {
            $this->assertSame(['One','Two'], array_column(array_column($item->customization['configuration']['roster'], 'values'), 'name'));
            $this->assertSame($details['personalization_files'], $item->customization['personalization_files']);
            $this->assertSame('customer-artwork/test/team.pdf', $item->customization['artwork_files'][0]['path']);
        }
        app(CartService::class)->claimSessionCart($customer, $guestSession);
        $this->assertSame(2, $existing->items()->count());
    }

    public function test_google_sign_in_claims_only_this_guest_session_and_merges_an_existing_cart_once(): void
    {
        $this->configureGoogle();
        $product = $this->product();
        $owner = User::factory()->create(['role' => 'customer', 'is_active' => true, 'email' => 'casey.player@example.com']);
        $guestSession = Str::random(40);
        $this->withCookie(config('session.cookie'), $guestSession);
        $this->post(route('cart.items.store'), ['product_slug' => $product->slug, 'quantity' => 2, 'notes' => 'Team kit'])
            ->assertSessionHasNoErrors()->assertRedirect(route('cart.index'));
        $guest = ShoppingCart::query()->whereNull('user_id')->where('session_id', $guestSession)->sole();
        $otherSession = ShoppingCart::query()->create(['session_id' => Str::random(40), 'status' => 'active']);
        $existing = ShoppingCart::query()->create(['user_id' => $owner->id, 'status' => 'active']);
        $item = $guest->items()->sole()->replicate();
        $item->shopping_cart_id = $existing->id;
        $item->save();

        $this->post(route('login.store'), ['email' => $owner->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors('email');
        $this->assertNull($guest->fresh()->user_id);
        $this->startGoogleSignIn();
        $this->returnFromGoogle()->assertSessionHasNoErrors()->assertRedirect(route('account.dashboard'));
        $this->assertAuthenticatedAs($owner);
        $this->assertSame('merged', $guest->fresh()->status);
        $this->assertSame(4, $existing->items()->sole()->quantity);
        $this->assertSame('Team kit', $existing->items()->sole()->customization['notes']);
        // A retried completion must not reapply the same guest cart.
        app(CartService::class)->claimSessionCart($owner, $guestSession);
        $this->assertSame(4, $existing->items()->sole()->quantity);
        $this->assertNull($otherSession->fresh()->user_id);
        $this->assertSame('active', $otherSession->fresh()->status);
    }
}
