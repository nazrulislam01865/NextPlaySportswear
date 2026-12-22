<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\EnforceCustomerSessionVersion;
use App\Models\Product;
use App\Models\ProductWishlist;
use App\Models\ShoppingCart;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomerPrivacyBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_account_and_checkout_routes_keep_customer_middleware_and_signed_downloads(): void
    {
        app(\Illuminate\Contracts\Http\Kernel::class);
        $router = app('router');
        foreach ($router->getRoutes() as $route) {
            $name = $route->getName() ?? '';
            if (! str_starts_with($name, 'account.') && ! str_starts_with($name, 'checkout.')) {
                continue;
            }

            $middleware = $route->gatherMiddleware();
            foreach (['not.admin', 'auth:web', 'customer', 'verified'] as $required) {
                $this->assertContains($required, $middleware, $name);
            }
            $this->assertContains(EnforceCustomerSessionVersion::class, $router->gatherRouteMiddleware($route), $name);
        }

        foreach (['orders.invoice.download', 'return-attachments.download', 'credit-notes.download', 'downloads.download'] as $file) {
            $route = $router->getRoutes()->getByName('account.'.$file);
            $this->assertNotNull($route);
            $this->assertContains('signed', $route->gatherMiddleware(), $file);
        }
    }

    public function test_profile_address_payment_and_referral_data_stay_with_the_signed_in_account(): void
    {
        $owner = $this->customer('private-profile@example.test');
        $other = $this->customer('different-profile@example.test');
        $address = $owner->customerAddresses()->create([
            'type' => 'shipping', 'first_name' => 'Test', 'last_name' => 'Owner', 'address_line_1' => '27 Synthetic Avenue',
            'city' => 'Boston', 'state' => 'MA', 'country' => 'United States', 'postal_code' => '02101',
        ]);
        $card = $owner->customerPaymentMethods()->create([
            'provider' => 'stripe', 'provider_reference' => 'synthetic-wallet-reference', 'brand' => 'visa',
            'last_four' => '4628', 'expiry_month' => 8, 'expiry_year' => 2032, 'billing_name' => 'Test Owner',
        ]);

        $this->get(route('account.profile.edit'))->assertRedirect(route('login'));
        $this->asCustomer($owner);
        $this->get(route('account.profile.edit'))->assertOk()->assertSee($owner->email)->assertDontSee($other->email);
        $this->get(route('account.addresses.index'))->assertOk()->assertSee('27 Synthetic Avenue');
        $this->get(route('account.payment-methods.index'))->assertOk()->assertSee('4628')->assertDontSee('synthetic-wallet-reference');
        $ownerReferral = (string) $this->get(route('account.referrals'))->assertOk()->viewData('referrals')['share_url'];

        $this->asCustomer($other);
        $this->get(route('account.profile.edit'))->assertOk()->assertSee($other->email)->assertDontSee($owner->email);
        $this->get(route('account.addresses.index'))->assertOk()->assertDontSee('27 Synthetic Avenue');
        $this->get(route('account.payment-methods.index'))->assertOk()->assertDontSee('4628');
        $this->get(route('account.referrals'))->assertOk()->assertDontSee($ownerReferral, false);
        $this->patch(route('account.addresses.default', $address))->assertNotFound();
        $this->delete(route('account.payment-methods.destroy', $card))->assertNotFound();
        $this->assertModelExists($card);
    }

    public function test_wishlist_status_reads_only_the_calling_customer_saved_products(): void
    {
        $first = $this->customer('one-wishlist@example.test');
        $second = $this->customer('two-wishlist@example.test');
        $product = Product::query()->create([
            'name' => 'Public catalogue jersey', 'slug' => 'wishlist-privacy-jersey', 'sku' => 'WISH-PRIVATE-01',
            'status' => 'active', 'base_price' => 12, 'currency' => 'USD', 'minimum_quantity' => 1,
            'is_active' => true, 'published_at' => now(),
        ]);
        ProductWishlist::query()->create(['user_id' => $first->id, 'product_id' => $product->id]);
        $status = route('wishlist.status', ['product_ids' => [$product->id]]);
        $this->get($status)->assertRedirect(route('login'));
        $this->asCustomer($first);
        $this->getJson($status)->assertOk()->assertJsonPath('product_ids.0', $product->id)->assertJsonPath('wishlist_count', 1);
        $this->asCustomer($second);
        $this->getJson($status)->assertOk()->assertJsonPath('product_ids', [])->assertJsonPath('wishlist_count', 0);
    }

    public function test_cart_owner_keeps_raster_preview_and_private_attachment_fallback(): void
    {
        Storage::fake('local');
        $owner = $this->customer('cart-art-owner@example.test');
        $other = $this->customer('cart-art-other@example.test');
        $product = Product::query()->create([
            'name' => 'Cart artwork jersey', 'slug' => 'cart-artwork-privacy-jersey', 'sku' => 'CART-ART-PRIV-01',
            'status' => 'active', 'base_price' => 10, 'currency' => 'USD', 'minimum_quantity' => 1,
            'is_active' => true, 'published_at' => now(),
        ]);
        $cart = ShoppingCart::query()->create(['user_id' => $owner->id, 'status' => 'active', 'currency' => 'USD']);
        $path = 'customer-artwork/cart-test/team-logo.png';
        $item = $cart->items()->create([
            'product_id' => $product->id, 'product_slug' => $product->slug, 'item_key' => 'cart-owner-item', 'quantity' => 1,
            'unit_price' => 10, 'line_subtotal' => 10, 'line_total' => 10,
            'customization' => ['artwork_files' => [['path' => $path, 'original_name' => 'team-logo.png', 'mime_type' => 'image/png']]],
        ]);
        Storage::disk('local')->put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAFklEQVR4nGM0CblolZGBgYGBiYGBgQEAH3EBXaIypdwAAAAASUVORK5CYII='));
        $url = route('cart.items.artwork.show', [$item->item_key, 0]);

        $this->asCustomer($other);
        $this->get($url)->assertNotFound();
        $this->asCustomer($owner);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Disposition', 'inline; filename="team-logo.png"');
        Storage::disk('local')->put($path, 'Synthetic unsupported document');
        $this->get($url)->assertOk()->assertDownload('team-logo.png')->assertHeader('Content-Type', 'application/octet-stream');
    }

    private function customer(string $email): User
    {
        return User::factory()->create(['email' => $email, 'role' => 'customer', 'is_active' => true]);
    }

    private function asCustomer(User $customer): void
    {
        $this->actingAs($customer, 'web')->withSession([
            EnforceCustomerSessionVersion::SESSION_KEY => (int) $customer->auth_session_version,
        ]);
    }
}
