<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Background JSON reads must not consume the next HTML redirect's form feedback. */
final class PreserveAdminFormFlash
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession()) {
            $session = $request->session();
            $keys = array_values(array_intersect(
                ['errors', '_old_input', 'status'],
                $session->get('_flash.old', [])
            ));
            if ($keys !== []) {
                $session->keep($keys);
            }
        }

        return $next($request);
    }
}
