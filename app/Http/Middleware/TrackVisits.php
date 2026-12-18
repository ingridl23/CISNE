<?php

namespace App\Http\Middleware;

use App\Models\Visita;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cuenta las visitas al sitio público para el panel de estadísticas.
 *
 * Una visita = una IP por día: recargar o recorrer varias páginas no suma;
 * si la misma IP vuelve otro día, cuenta de nuevo. La IP no se guarda legible,
 * solo una huella HMAC con la APP_KEY (alcanza para comparar, no para leerla).
 *
 * Límite conocido: quienes comparten conexión (familia, oficina, misma compañía
 * de celular) cuentan como una. El número puede dar de menos, nunca de más.
 *
 * No se cuentan:
 * - bots, crawlers, previews de redes sociales ni scripts (curl, python, etc.)
 * - pedidos AJAX/JSON (buscadores), prefetch del navegador, POST, HEAD
 * - respuestas que no son una página OK (404, 500, redirecciones)
 * - el panel admin ni la navegación de alguien logueado
 */
class TrackVisits
{
    /**
     * User-agents automáticos. Cubre los buscadores, las previews de links
     * (WhatsApp, Facebook, Telegram...), herramientas de auditoría y librerías HTTP.
     */
    private const PATRON_BOTS = '/bot|crawl|spider|slurp|scrap|fetcher|preview|monitor'
        .'|curl|wget|python|java\/|go-http|okhttp|axios|node-fetch|guzzle|httpclient|libwww|perl|ruby'
        .'|headless|phantom|selenium|puppeteer|playwright|lighthouse|pagespeed|gtmetrix|pingdom'
        .'|facebookexternalhit|whatsapp|telegram|discord|slack|skype|vkshare|embedly|quora'
        .'|feed|rss|archive|ahrefs|semrush|mj12|dotbot|bytespider|petalbot|yandex|baidu|gptbot|ccbot/i';

    /** Rutas que no son páginas del sitio público */
    private const RUTAS_EXCLUIDAS = [
        'admin*', 'panel*', 'noticias/buscador*',
        'login', 'logout', 'forgot-password', 'reset-password*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($this->esVisitaDePersona($request, $response)) {
            $visitante = self::huella((string) $request->ip());

            $yaVinoHoy = Visita::where('visitante', $visitante)
                ->where('fecha', '>=', today())
                ->exists();

            if (! $yaVinoHoy) {
                Visita::create(['fecha' => now(), 'visitante' => $visitante]);
            }
        }

        return $response;
    }

    /** Huella de la IP: siempre igual para la misma IP, pero no se puede revertir. */
    public static function huella(string $ip): string
    {
        return hash_hmac('sha256', $ip, (string) config('app.key'));
    }

    private function esVisitaDePersona(Request $request, Response $response): bool
    {
        return $request->isMethod('GET')
            && $response->getStatusCode() === 200
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            && ! $request->ajax()
            && ! $request->expectsJson()
            && ! $this->esPrefetch($request)
            && ! $request->is(...self::RUTAS_EXCLUIDAS)
            && ! $request->user()
            && ! self::esBot($request->userAgent());
    }

    private function esPrefetch(Request $request): bool
    {
        $proposito = strtolower($request->header('Sec-Purpose', $request->header('Purpose', '')));

        return str_contains($proposito, 'prefetch') || str_contains($proposito, 'prerender');
    }

    public static function esBot(?string $userAgent): bool
    {
        $userAgent = trim((string) $userAgent);

        // Los navegadores siempre mandan user-agent; vacío o muy corto es un script
        return strlen($userAgent) < 20 || preg_match(self::PATRON_BOTS, $userAgent) === 1;
    }
}
