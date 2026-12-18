<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

/**
 * Proxies de confianza (TRUSTED_PROXIES en el .env).
 *
 * Solo si el pedido llega desde uno de estos proxies se cree en los headers
 * X-Forwarded-* para saber la IP real del visitante. Sin proxies configurados
 * se usa la IP de la conexión: así nadie puede mandar un X-Forwarded-For falso
 * para saltarse el límite de intentos o inflar el contador de visitas.
 *
 * Para saber si hace falta configurarlo: /admin/diagnostico-ip
 */
class TrustProxies extends Middleware
{
    /**
     * The headers that should be used to detect proxies.
     *
     * @var int
     */
    protected $headers =
        Request::HEADER_X_FORWARDED_FOR |
        Request::HEADER_X_FORWARDED_HOST |
        Request::HEADER_X_FORWARDED_PORT |
        Request::HEADER_X_FORWARDED_PROTO |
        Request::HEADER_X_FORWARDED_AWS_ELB;

    /**
     * @return array<int, string>|string|null
     */
    protected function proxies()
    {
        $configurados = trim((string) config('seguridad.proxies'));

        if ($configurados === '') {
            return null;
        }

        return $configurados === '*'
            ? '*'
            : array_values(array_filter(array_map('trim', explode(',', $configurados))));
    }
}
