<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Laravel\Fortify\Fortify;

/**
 * Página del panel para activar, ver y desactivar la verificación en dos pasos.
 *
 * Los botones mandan los formularios a las rutas de Fortify (/user/two-factor-*),
 * que vuelven acá con session('status'). Esta página solo muestra el estado:
 * - sin 2FA: botón "Activar"
 * - activado pero sin confirmar: QR + clave + campo para el primer código
 * - confirmado: códigos de recuperación (recién activado o regenerados) y botones
 */
class SeguridadController extends Controller
{
    public function __invoke(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $pendiente = $user->two_factor_secret !== null && $user->two_factor_confirmed_at === null;
        $activo = $user->hasEnabledTwoFactorAuthentication();

        // Los códigos de recuperación se muestran solo justo después de generarlos
        $mostrarCodigos = $activo && in_array(session('status'), [
            Fortify::TWO_FACTOR_AUTHENTICATION_CONFIRMED,
            Fortify::RECOVERY_CODES_GENERATED,
        ], true);

        return view('admin.seguridad', [
            'activo' => $activo,
            'pendiente' => $pendiente,
            'qr' => $pendiente ? $user->twoFactorQrCodeSvg() : null,
            'clave' => $pendiente ? decrypt($user->two_factor_secret) : null,
            'codigos' => $mostrarCodigos ? $user->recoveryCodes() : [],
            'activadoEl' => $user->two_factor_confirmed_at,
        ]);
    }
}
