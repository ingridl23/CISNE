<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Log;

/**
 * Deja rastro en storage/logs/seguridad-*.log de los intentos de acceso.
 * Nunca se registra la contraseña.
 */
class RegistrarAccesos
{
    public function handle(Failed|Login|Logout|PasswordReset $event): void
    {
        $request = request();
        $contexto = [
            'ip' => $request->ip(),
            'agente' => mb_substr((string) $request->userAgent(), 0, 200),
        ];

        match (true) {
            $event instanceof Failed => Log::channel('seguridad')->warning('Login fallido', $contexto + [
                'email' => mb_substr((string) ($event->credentials['email'] ?? ''), 0, 255),
                'usuario_existe' => $event->user !== null,
            ]),
            $event instanceof Login => Log::channel('seguridad')->info('Login correcto', $contexto + [
                'user_id' => $event->user->getAuthIdentifier(),
            ]),
            $event instanceof Logout => Log::channel('seguridad')->info('Logout', $contexto + [
                'user_id' => $event->user->getAuthIdentifier(),
            ]),
            $event instanceof PasswordReset => Log::channel('seguridad')->notice('Contraseña restablecida', $contexto + [
                'user_id' => $event->user->getAuthIdentifier(),
            ]),
        };
    }
}
