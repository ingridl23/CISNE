<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * El panel admin exige tener la verificación en dos pasos activa.
 * Sin 2FA, cualquier página del panel lleva a /admin/seguridad para configurarlo.
 *
 * Se apaga con ADMIN_2FA_OBLIGATORIO=false (config/seguridad.php).
 */
class RequiereDosFactores
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (config('seguridad.admin_2fa_obligatorio')
            && $user instanceof User
            && ! $user->hasEnabledTwoFactorAuthentication()) {
            if ($request->expectsJson()) {
                abort(403, 'Activá la verificación en dos pasos para usar el panel.');
            }

            return redirect()->route('admin.seguridad')
                ->with('aviso', 'Para usar el panel tenés que activar la verificación en dos pasos.');
        }

        return $next($request);
    }
}
