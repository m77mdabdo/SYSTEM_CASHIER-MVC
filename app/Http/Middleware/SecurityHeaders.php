<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Http\MiddlewareInterface;
use App\Core\Http\Request;
use App\Core\Http\Response;
use Closure;

final class SecurityHeaders implements MiddlewareInterface
{
    private const CSP = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; "
        . "font-src 'self'; connect-src 'self'; frame-ancestors %s; base-uri 'self'; form-action 'self'";

    public function handle(Request $request, Closure $next, string ...$parameters): Response
    {
        $response = $next($request);

        // A page may allow framing by this site only (the POS prints receipts in a hidden frame).
        $sameOrigin = $response->header('X-Frame-Options') === 'SAMEORIGIN';
        $response->setHeader('Content-Security-Policy', sprintf(self::CSP, $sameOrigin ? "'self'" : "'none'"));
        $response->setHeader('X-Content-Type-Options', 'nosniff');
        $response->setHeader('X-Frame-Options', $sameOrigin ? 'SAMEORIGIN' : 'DENY');
        if (! $response->hasHeader('Referrer-Policy')) {
            $response->setHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        $response->setHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if ($request->isSecure()) {
            $response->setHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        // Business data must never sit in shared or browser caches.
        if (! $response->hasHeader('Cache-Control')) {
            $response->setHeader('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
