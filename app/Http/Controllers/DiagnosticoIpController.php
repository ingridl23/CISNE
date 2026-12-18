<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * /admin/diagnostico-ip: muestra qué IP ve Laravel y si hay un proxy/CDN
 * delante del sitio, para decidir si hay que configurar TRUSTED_PROXIES.
 */
class DiagnosticoIpController extends Controller
{
    private const HEADERS_DE_PROXY = [
        'X-Forwarded-For',
        'X-Real-IP',
        'CF-Connecting-IP',
        'True-Client-IP',
        'Forwarded',
        'Via',
    ];

    public function __invoke(Request $request): View
    {
        $conexion = (string) $request->server('REMOTE_ADDR');
        $detectada = (string) $request->ip();

        $headers = [];
        foreach (self::HEADERS_DE_PROXY as $nombre) {
            if ($request->headers->has($nombre)) {
                $headers[$nombre] = mb_substr((string) $request->headers->get($nombre), 0, 300);
            }
        }

        $hayProxy = $headers !== [];
        $proxiesConfigurados = (string) config('seguridad.proxies');

        $diagnostico = match (true) {
            ! $hayProxy => [
                'estado' => 'ok',
                'titulo' => 'Todo bien, no hay que configurar nada',
                'detalle' => 'No hay proxy ni CDN delante del sitio: la IP de la conexión es la del visitante.',
            ],
            $detectada !== $conexion => [
                'estado' => 'ok',
                'titulo' => 'Proxy configurado correctamente',
                'detalle' => 'Hay un proxy delante y Laravel ya toma la IP real del visitante desde sus headers.',
            ],
            default => [
                'estado' => 'atencion',
                'titulo' => 'Hay un proxy o CDN delante y falta configurarlo',
                'detalle' => isset($headers['CF-Connecting-IP'])
                    ? 'El sitio pasa por Cloudflare. Hay que poner en TRUSTED_PROXIES los rangos de IP de Cloudflare.'
                    : "Laravel ve la IP del proxy ($conexion) en lugar de la del visitante. Hay que poner las IPs del proxy en TRUSTED_PROXIES.",
            ],
        };

        return view('admin.diagnostico-ip', compact(
            'conexion', 'detectada', 'headers', 'proxiesConfigurados', 'diagnostico'
        ));
    }
}
