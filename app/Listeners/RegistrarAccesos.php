<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Log;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/**
 * Deja rastro en storage/logs/seguridad-*.log de los intentos de acceso
 * y de los cambios en la verificación en dos pasos.
 * Nunca se registra la contraseña ni los códigos.
 */
class RegistrarAccesos
{
    public function handle(
        Failed|Login|Logout|PasswordReset|TwoFactorAuthenticationFailed|TwoFactorAuthenticationConfirmed|TwoFactorAuthenticationDisabled|RecoveryCodeReplaced|RecoveryCodesGenerated $event
    ): void {
        $request = request();
        $contexto = [
            'ip' => $request->ip(),
            'agente' => mb_substr((string) $request->userAgent(), 0, 200),
        ];

        $log = Log::channel('seguridad');

        match (true) {
            $event instanceof Failed => $log->warning('Login fallido', $contexto + [
                'email' => mb_substr((string) ($event->credentials['email'] ?? ''), 0, 255),
                'usuario_existe' => $event->user !== null,
            ]),
            $event instanceof Login => $log->info('Login correcto', $contexto + [
                'user_id' => $event->user->getAuthIdentifier(),
            ]),
            $event instanceof Logout => $log->info('Logout', $contexto + [
                'user_id' => $event->user->getAuthIdentifier(),
            ]),
            $event instanceof PasswordReset => $log->notice('Contraseña restablecida', $contexto + [
                'user_id' => $event->user->getAuthIdentifier(),
            ]),
            $event instanceof TwoFactorAuthenticationFailed => $log->warning('Código 2FA incorrecto', $contexto + [
                'user_id' => $event->user->getAuthIdentifier(),
            ]),
            $event instanceof RecoveryCodeReplaced => $log->notice('Login con código de recuperación', $contexto + [
                'user_id' => $event->user->getAuthIdentifier(),
            ]),
            $event instanceof TwoFactorAuthenticationConfirmed => $log->notice('2FA activado', $contexto + [
                'user_id' => $event->user->getAuthIdentifier(),
            ]),
            $event instanceof TwoFactorAuthenticationDisabled => $log->notice('2FA desactivado', $contexto + [
                'user_id' => $event->user->getAuthIdentifier(),
            ]),
            $event instanceof RecoveryCodesGenerated => $log->notice('Códigos de recuperación regenerados', $contexto + [
                'user_id' => $event->user->getAuthIdentifier(),
            ]),
        };
    }
}
