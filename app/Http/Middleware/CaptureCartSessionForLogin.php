<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class CaptureCartSessionForLogin
{
    public const ATTRIBUTE = '_nextplay_cart_session_before_auth';

    public function handle(Request $request, Closure $next): Response
    {
        // SessionGuard rotates the ID before firing Login (password, Socialite
        // and remember-me). Keep the server-loaded ID only for this request.
        // Never accept a cart or guest-session identifier from an input field.
        $request->attributes->set(self::ATTRIBUTE, $request->session()->getId());

        return $next($request);
    }
}
