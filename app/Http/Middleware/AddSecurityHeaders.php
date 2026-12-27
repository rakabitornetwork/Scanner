<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class AddSecurityHeaders
{
    /**
     * Alpine.js evaluates expressions at runtime and the Tailwind browser build injects a style element,
     * which is why 'unsafe-eval' and inline styles are allowed. Inline scripts need the nonce.
     */
    private const string CONTENT_SECURITY_POLICY = "default-src 'self'; "
        ."script-src 'self' https://cdn.jsdelivr.net/npm/ 'nonce-%s' 'unsafe-eval'; "
        ."style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; object-src 'none'; "
        ."base-uri 'none'; form-action 'self'; frame-ancestors 'none'";

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $response = $next($request);

        $response->headers->add([
            'Content-Security-Policy' => sprintf(self::CONTENT_SECURITY_POLICY, $nonce),
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        ]);

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
