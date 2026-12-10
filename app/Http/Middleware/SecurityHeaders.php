<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Headers de seguridad para todas las respuestas, incluida la
 * Content-Security-Policy.
 *
 * Cada petición genera un nonce que las vistas reciben como $cspNonce.
 * Un <script> en línea solo se ejecuta si lleva nonce="{{ $cspNonce }}":
 * un script inyectado por un atacante no conoce el nonce y el navegador lo bloquea.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = base64_encode(random_bytes(16));
        View::share('cspNonce', $nonce);

        $response = $next($request);

        $headers = $response->headers;

        // Nadie puede meter el sitio en un iframe de otro dominio (clickjacking)
        $headers->set('X-Frame-Options', 'SAMEORIGIN');
        // El navegador no "adivina" tipos: un .txt subido no se ejecuta como script
        $headers->set('X-Content-Type-Options', 'nosniff');
        // A otros sitios solo se manda el dominio, nunca la URL completa
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // El sitio no usa cámara, micrófono, ubicación ni pagos
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');

        // HSTS solo en producción y sobre HTTPS (en local rompería http://)
        if (app()->isProduction() && $request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $modo = config('seguridad.csp', 'enforce');
        if ($modo !== 'off' && ! $headers->has('Content-Security-Policy')) {
            $nombre = $modo === 'report'
                ? 'Content-Security-Policy-Report-Only'
                : 'Content-Security-Policy';
            $headers->set($nombre, $this->politica($nonce));
        }

        return $response;
    }

    private function politica(string $nonce): string
    {
        $o = fn (string $tipo) => implode(' ', (array) config("seguridad.csp_origenes.$tipo", []));

        $directivas = [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}' ".$o('script'),
            // 'unsafe-inline' en estilos: hay atributos style="" y Font Awesome inyecta
            // su CSS. Los estilos no ejecutan código, el riesgo es bajo.
            "style-src 'self' 'unsafe-inline' ".$o('style'),
            "font-src 'self' data: ".$o('font'),
            "img-src 'self' data: ".$o('img'),
            "connect-src 'self'",
            "frame-src ".$o('frame'),
            "frame-ancestors 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ];

        if (app()->isProduction()) {
            $directivas[] = 'upgrade-insecure-requests';
        }

        return implode('; ', array_map('trim', $directivas));
    }
}
