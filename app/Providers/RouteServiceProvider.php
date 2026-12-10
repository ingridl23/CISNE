<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * This is used by Laravel authentication to redirect users after login.
     *
     * @var string
     */
    public const HOME = '/admin/panel';


    /**
     * Define your route model bindings, pattern filters, etc.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        // En producción todas las URLs generadas usan APP_URL, nunca el Host que manda el cliente
        if ($this->app->isProduction()) {
            URL::forceRootUrl((string) config('app.url'));
        }

        $this->routes(function () {
            Route::prefix('api')
                ->middleware('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by(optional($request->user())->id ?: $request->ip());
        });

        // El limiter 'login' (5 intentos por minuto por email + IP) está en FortifyServiceProvider.

        // Pedir link de reseteo: manda mails, así que es caro y abusable
        RateLimiter::for('password-reset', function (Request $request) {
            return [
                Limit::perMinute(3)->by('reset-ip|'.$request->ip()),
                Limit::perHour(10)->by('reset-ip-hora|'.$request->ip()),
            ];
        });

        // Formulario de contacto: cada envío manda 2 mails (uno a un email que escribe el público)
        RateLimiter::for('contacto', function (Request $request) {
            return [
                Limit::perMinute(3)->by('contacto|'.$request->ip()),
                Limit::perDay(20)->by('contacto-dia|'.$request->ip()),
            ];
        });

        // Buscadores de noticias (AJAX mientras se escribe)
        RateLimiter::for('buscador', function (Request $request) {
            return Limit::perMinute(60)->by('buscador|'.$request->ip());
        });
    }
}
