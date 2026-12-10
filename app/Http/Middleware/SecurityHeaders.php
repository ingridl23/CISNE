<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Headers de seguridad para todas las respuestas.
 *
 * La Content-Security-Policy queda pendiente: el sitio carga recursos de varios
 * CDN (Cloudinary, íconos, fuentes) y hay que relevarlos antes de activarla.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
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

        return $response;
    }
}
