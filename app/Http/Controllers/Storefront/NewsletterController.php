<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Requests\Storefront\StoreNewsletterSubscriptionRequest;
use App\Models\NewsletterSubscriber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

class NewsletterController extends Controller
{
    public function store(StoreNewsletterSubscriptionRequest $request): JsonResponse|RedirectResponse
    {
        $email = (string) $request->validated('email');
        $hashKey = (string) config('app.key');
        $ip = $request->ip();
        $userAgent = trim((string) $request->userAgent());

        // An unverified public form can register a new opt-in, but it must not
        // replace an existing consent record or reverse an unsubscribe.
        NewsletterSubscriber::firstOrCreate(
            ['email' => $email],
            [
                'status' => NewsletterSubscriber::STATUS_ACTIVE,
                'source' => (string) ($request->validated('source') ?: 'homepage-newsletter'),
                'subscribed_at' => now(),
                'unsubscribed_at' => null,
                'ip_hash' => $ip ? hash_hmac('sha256', $ip, $hashKey) : null,
                'user_agent_hash' => $userAgent !== '' ? hash_hmac('sha256', $userAgent, $hashKey) : null,
            ]
        );

        $message = 'Thanks for your interest in team offers and kit ideas. We’ve received your request.';

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'ok' => true,
                'message' => $message,
            ], 201)->withHeaders(['Cache-Control' => 'no-store, private']);
        }

        return back()
            ->with('newsletter_status', $message)
            ->withHeaders(['Cache-Control' => 'no-store, private']);
    }
}
