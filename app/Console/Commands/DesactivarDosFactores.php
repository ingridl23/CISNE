<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

/**
 * Plan B si un admin pierde el celular y los códigos de recuperación.
 * Solo se puede correr desde el servidor (SSH de Hostinger), no desde la web.
 */
class DesactivarDosFactores extends Command
{
    protected $signature = 'admin:desactivar-2fa {email : Email del usuario}';

    protected $description = 'Desactiva la verificación en dos pasos de un usuario (si perdió el celular)';

    public function handle(DisableTwoFactorAuthentication $desactivar): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('No hay ningún usuario con ese email.');

            return self::FAILURE;
        }

        if ($user->two_factor_secret === null) {
            $this->info('Ese usuario no tiene la verificación en dos pasos activa.');

            return self::SUCCESS;
        }

        $desactivar($user);

        Log::channel('seguridad')->warning('2FA desactivado por consola', ['email' => $user->email]);

        $this->info("Listo. {$user->email} puede entrar solo con la contraseña y en el panel se le va a pedir configurar el 2FA de nuevo.");

        return self::SUCCESS;
    }
}
