<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * En producción se corre `php artisan optimize`, que cachea las rutas.
 * Si dos rutas comparten nombre, ese paso falla.
 */
class RutasTest extends TestCase
{
    public function test_no_hay_nombres_de_ruta_repetidos(): void
    {
        $nombres = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($ruta) => $ruta->getName())
            ->filter();

        $repetidos = $nombres->duplicates()->unique()->values()->all();

        $this->assertSame([], $repetidos, 'Nombres de ruta repetidos: '.implode(', ', $repetidos));
    }

    public function test_las_rutas_se_pueden_cachear(): void
    {
        $this->artisan('route:cache')->assertSuccessful();
        $this->artisan('route:clear')->assertSuccessful();
    }
}
