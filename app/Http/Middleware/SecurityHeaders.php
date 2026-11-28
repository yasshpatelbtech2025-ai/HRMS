<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser hardening headers on every response: no framing by other sites,
 * no MIME sniffing of uploaded files, no full URLs leaked to other sites,
 * only the camera (employee photos) among powerful browser features, and
 * HTTPS-only once the site is served over HTTPS.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->add([
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(self), microphone=(), geolocation=(), payment=(), usb=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ]);

        // Pages (not PDFs or downloads): no plugins, no <base> that re-points links, no framing by other sites,
        // and forms post only to the HRMS itself - so injected markup cannot send a form, or the session, elsewhere.
        if (str_contains((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')) {
            $response->headers->set('Content-Security-Policy', "object-src 'none'; base-uri 'self'; frame-ancestors 'self'; form-action 'self'");
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Which PHP version runs the HRMS is nobody else's business (it helps an attacker pick an exploit).
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }
        $response->headers->remove('X-Powered-By');

        return $response;
    }
}
