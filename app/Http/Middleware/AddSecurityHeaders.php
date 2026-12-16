<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AddSecurityHeaders
{
    /**
     * Tambahkan header keamanan HTTP standar pada setiap response web.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set('Content-Security-Policy', $this->buildContentSecurityPolicy());

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }

    /**
     * Bangun kebijakan Content-Security-Policy yang kompatibel dengan Livewire 4, Alpine/Flux,
     * WebSocket Reverb, dan gambar QRIS resmi Midtrans tanpa mengizinkan object/frame asing.
     */
    private function buildContentSecurityPolicy(): string
    {
        $isLocal = app()->isLocal();
        $scriptSrc = $isLocal
            ? "'self' 'unsafe-inline' 'unsafe-eval' http://localhost:* http://127.0.0.1:*"
            : "'self' 'unsafe-inline' 'unsafe-eval'";
        $styleSrc = $isLocal
            ? "'self' 'unsafe-inline' http://localhost:* http://127.0.0.1:*"
            : "'self' 'unsafe-inline'";
        $connectSrc = $isLocal
            ? "'self' ws: wss: http://localhost:* http://127.0.0.1:*"
            : "'self' wss:";

        return implode('; ', [
            "default-src 'self'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
            "object-src 'none'",
            "script-src {$scriptSrc}",
            "style-src {$styleSrc}",
            "img-src 'self' data: blob: https://api.midtrans.com https://api.sandbox.midtrans.com",
            "font-src 'self' data:",
            "connect-src {$connectSrc}",
        ]);
    }
}
