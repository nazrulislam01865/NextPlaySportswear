<?php

namespace App\Http\Middleware;

use App\Payments\StripeIdentity;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * Add browser security headers without changing application behavior.
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $headers = $response->headers;
        $private = $request->is(
            'account', 'account/*', 'admin', 'admin/*',
            'cart', 'cart/*', 'wishlist', 'wishlist/*', 'checkout', 'checkout/*',
            'track-order', 'orders/*', 'order-details', 'order-confirmation',
            'invoice-download', 'invoice/*', 'payment/*', 'payments/*',
            'make-a-payment', 'direct-invoices', 'direct-invoices/*',
            'bulk-quote/track', 'bulk-quote/track/*',
            'login', 'logout', 'register', 'register/*', 'auth/google/*', 'forgot-password',
            'reset-password', 'reset-password/*', 'email/verify', 'email/verify/*',
            'email/verified', 'email/verification-notification', 'api/integrations/*',
        );

        // Nominally public Blade pages still include a session-dependent
        // header, cart and form tokens. Do not share their HTML between
        // browsers. Keep public asset and sitemap caching/indexing unchanged.
        $sessionHtml = $request->hasSession()
            && str_starts_with(strtolower((string) $headers->get('Content-Type')), 'text/html');

        // These public GET fragments contain session-selected prices, even when
        // their content type is JSON rather than HTML.
        $marketResponse = $request->routeIs('shopping-region.select', 'products.suggestions',
            'home.latest-products', 'quote.products.search', 'quote.products.show', 'wishlist.*');
        if ($private || $sessionHtml || $marketResponse) {
            $headers->set('Cache-Control', 'private, no-store, max-age=0');
        }

        if ($private) {
            $headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', $private ? 'no-referrer' : 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), browsing-topics=(), payment=(self)');
        $headers->set('X-Permitted-Cross-Domain-Policies', 'none');
        $headers->set('X-Download-Options', 'noopen');

        // Production assets are local. The explicit external hosts below are
        // limited to local scripts/fonts and HTTPS product imagery selected by administrators.
        if (app()->environment('production')) {
            // Google's checkbox loads external scripts and frames only on this form.
            $recaptchaPage = $request->isMethod('GET')
                && ($request->is('bulk-quote', 'contact-us') || $request->routeIs('account.bulk-quotes.index'))
                && filled(config('services.recaptcha.site_key'))
                && filled(config('services.recaptcha.secret_key'));

            // Match the hosted redirect validator, including an explicitly
            // configured Stripe custom domain. Never interpolate an invalid host.
            $checkoutHost = config('payments.gateways.stripe.checkout_host', 'checkout.stripe.com');
            $checkoutFormOrigin = $request->isMethod('GET') && $request->routeIs(
                'checkout.review',
                'checkout.payment-method',
                'account.orders.pay',
                'direct-invoices.show',
            ) && StripeIdentity::validCheckoutHost($checkoutHost)
                ? ' https://'.strtolower($checkoutHost)
                : '';

            $policy = [
                "default-src 'self'",
                "base-uri 'self'",
                "form-action 'self'".$checkoutFormOrigin,
                "frame-ancestors 'none'",
                "object-src 'none'",
                "script-src 'self' 'unsafe-inline' 'unsafe-eval'".($recaptchaPage ? ' https://www.google.com https://www.gstatic.com' : ''),
                "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
                "font-src 'self' data: https://fonts.gstatic.com",
                "img-src 'self' data: blob: https:",
                "connect-src 'self'".($recaptchaPage ? ' https://www.google.com https://recaptcha.google.com' : ''),
                "media-src 'self'",
                "worker-src 'self' blob:",
                'upgrade-insecure-requests',
            ];

            if ($recaptchaPage) {
                $policy[] = 'frame-src https://www.google.com https://recaptcha.google.com';
            }

            if (! $headers->has('Content-Security-Policy') && ! $request->routeIs('quote.guest.file', 'admin.bulk-quotes.file')) {
                $headers->set('Content-Security-Policy', implode('; ', $policy));
            }

            if ($request->isSecure()) {
                $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
            }
        }

        return $response;
    }
}
