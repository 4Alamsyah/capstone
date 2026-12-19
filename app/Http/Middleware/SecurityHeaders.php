<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // Generate a unique CSP nonce for each request.
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        // IMP-01: Anti-clickjacking protection.
        $response->headers->set(
            'X-Frame-Options',
            'SAMEORIGIN'
        );

        // IMP-02: Content Security Policy.
        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'",
            "style-src 'self' 'unsafe-inline' https://fonts.bunny.net",
            "font-src 'self' data: https://fonts.bunny.net",
            "img-src 'self' data: blob:",
            "connect-src 'self'",
            "object-src 'none'",
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "form-action 'self'",
        ]);

        $response->headers->set(
            'Content-Security-Policy',
            $csp
        );

        // IMP-03: MIME-sniffing protection.
        $response->headers->set(
            'X-Content-Type-Options',
            'nosniff'
        );

        return $response;
    }
}
