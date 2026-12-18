<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Fortify;

/**
 * Fortify se usa para restablecer la contraseña y para el 2FA.
 * El login/logout lo maneja App\Http\Controllers\Auth\LoginController.
 */
class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        // El link del mail se arma con APP_URL y no con el Host de la petición:
        // si no, un atacante que manda el pedido con otro Host recibe el token en su dominio.
        ResetPassword::createUrlUsing(function ($user, string $token) {
            return rtrim((string) config('app.url'), '/').route('password.reset', [
                'token' => $token,
                'email' => $user->getEmailForPasswordReset(),
            ], false);
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        // El formulario de login es un modal en la home: GET /login redirige ahí.
        Fortify::loginView(function () {
            return redirect()->route('home');
        });

        // 2FA: 5 códigos por minuto por intento de login (si no, 6 dígitos se adivinan por fuerza bruta)
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by((string) $request->session()->get('login.id').'|'.$request->ip());
        });

        Fortify::twoFactorChallengeView(fn () => view('auth.two-factor-challenge'));

        Fortify::confirmPasswordView(fn () => view('auth.confirm-password'));

        Fortify::requestPasswordResetLinkView(function () {
            return view('auth.forgot-password');
        });

        Fortify::resetPasswordView(function ($request) {
            return view('auth.reset-password', ['request' => $request]);
        });
    }
}
