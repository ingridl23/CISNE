<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        // Los 429 no se reportan por defecto: se dejan en el log de seguridad
        // para ver si alguien está probando contraseñas o abusando del formulario.
        $this->renderable(function (ThrottleRequestsException $e, Request $request) {
            Log::channel('seguridad')->warning('Límite de intentos superado', [
                'ip' => $request->ip(),
                'metodo' => $request->method(),
                'ruta' => $request->path(),
            ]);

            return null; // sigue con la respuesta normal (errors/429)
        });
    }
}
