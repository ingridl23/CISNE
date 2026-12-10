<?php

namespace App\Providers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // En los tests, cargar una relación sin with() (consulta N+1) tira una excepción:
        // así un listado que hace una consulta por cada registro no pasa desapercibido.
        // Solo en tests: en producción nunca rompe una página.
        Model::preventLazyLoading($this->app->runningUnitTests());
    }
}
