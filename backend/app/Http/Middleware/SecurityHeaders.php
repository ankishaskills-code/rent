<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Defensive headers for every API response (the API serves JSON, files and PDFs only). */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $h = $response->headers;
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('X-Frame-Options', 'DENY');
        $h->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $h->set('Cross-Origin-Resource-Policy', 'cross-origin'); // images are embedded by the website and app
        $h->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
        $h->remove('X-Powered-By');
        if ($request->isSecure()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        // Personal data must never be stored by browsers or proxies. (Symfony's default is "no-cache, private",
        // which still allows storing.) File downloads that set their own policy keep it.
        if ($request->user() && ! $response instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse
            && ! str_contains((string) $h->get('Cache-Control'), 'no-store')) {
            $h->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
