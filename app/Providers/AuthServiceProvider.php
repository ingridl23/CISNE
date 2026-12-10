<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        // 'App\Models\Model' => 'App\Policies\ModelPolicy',
    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerPolicies();

        if (config('app.env') === 'production') {
            URL::forceScheme('https');
        }

        // Política de contraseñas (la usa Password::default() al restablecerla).
        // En producción además se rechazan las que aparecen en filtraciones conocidas
        // (consulta a haveibeenpwned por k-anonimato: nunca se manda la contraseña).
        Password::defaults(function () {
            $regla = Password::min(10)->letters()->mixedCase()->numbers();

            return $this->app->isProduction() ? $regla->uncompromised() : $regla;
        });
    }
}
