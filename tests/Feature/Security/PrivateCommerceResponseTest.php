<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PrivateCommerceResponseTest extends TestCase
{
    use RefreshDatabase;

    public static function privateSurfaces(): array
    {
        return [
            'sign in' => ['/login', 200],
            'account access' => ['/account/orders', 302],
            'wishlist access' => ['/wishlist/status', 302],
            'admin sign in' => ['/admin/login', 200],
            'checkout access' => ['/checkout', 302],
            'tracking' => ['/track-order', 200],
            'guest quote tracking' => ['/bulk-quote/track', 200],
            'payment return' => ['/payments/stripe/return', 200],
        ];
    }

    #[DataProvider('privateSurfaces')]
    public function test_private_commerce_responses_are_not_cached_or_indexed(string $uri, int $status): void
    {
        Http::preventStrayRequests();
        config()->set('storefront.checkout_enabled', true);

        $response = $this->get($uri);
        $response->assertStatus($status)
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }

    public function test_session_html_is_private_without_removing_a_public_policy_page_from_indexing(): void
    {
        Http::preventStrayRequests();

        $response = $this->get('/privacy-policy')->assertOk()
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeaderMissing('X-Robots-Tag');

        $this->assertTrue($response->headers->hasCacheControlDirective('private'));
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
    }
}
