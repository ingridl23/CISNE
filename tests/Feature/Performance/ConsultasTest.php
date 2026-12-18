<?php

namespace Tests\Feature\Performance;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CargaDatosDelSitio;
use Tests\TestCase;

/**
 * Performance del backend: cuántas consultas a la base hace cada página.
 *
 * Lo importante no es el número exacto sino que NO crezca con los datos: una página
 * que hace una consulta por cada noticia (N+1) anda bien con 5 y se arrastra con 500.
 * Además, AppServiceProvider activa preventLazyLoading en los tests: cualquier N+1
 * en una vista tira una excepción.
 */
class ConsultasTest extends TestCase
{
    use CargaDatosDelSitio;
    use RefreshDatabase;

    /** Tope de consultas por página, con margen sobre lo que hacen hoy */
    private const TOPE_PUBLICAS = 12;

    private const TOPE_ADMIN = 15;

    /** Tiempo máximo orientativo por página (ms). Holgado para que no falle por azar. */
    private const TOPE_MS = 1500;

    protected function setUp(): void
    {
        parent::setUp();

        // Un navegador real: con el User-Agent de los tests el contador de visitas lo toma como bot
        $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36');
    }

    public static function paginasPublicas(): array
    {
        return [
            'home' => ['/'],
            'novedades' => ['/novedades'],
            'novedades página 2' => ['/novedades?page=2'],
            'detalle de noticia' => ['/noticias/1'],
            'buscador por título' => ['/noticias/buscadorTitulo?busqueda=Noticia'],
            'buscador por categoría' => ['/noticias/buscadorCategoria?busqueda=1'],
            'buscador por fecha' => ['/noticias/buscadorFecha?busqueda='.PHP_EOL],
        ];
    }

    public static function paginasAdmin(): array
    {
        return [
            'panel' => ['/admin/panel'],
            'estadísticas' => ['/admin/panel/estadisticas'],
            'profesionales' => ['/admin/profesionales'],
            'noticias' => ['/admin/noticias'],
            'instituciones' => ['/admin/instituciones'],
            'editar profesional' => ['/admin/profesionales/1/editar'],
            'editar noticia' => ['/admin/noticias/1/editar'],
            'editar institución' => ['/admin/instituciones/1/editar'],
        ];
    }

    #[DataProvider('paginasPublicas')]
    public function test_paginas_publicas_no_hacen_mas_consultas_con_mas_datos(string $url)
    {
        $url = $this->conFechaDeHoy($url);

        $this->cargarSitio(13); // más de una página (12 por página)
        $conPocos = $this->contarConsultas($url);

        $this->cargarSitio(27); // 40 en total
        $conMuchos = $this->contarConsultas($url);

        $this->assertSame(
            count($conPocos), count($conMuchos),
            "{$url} hace más consultas con más datos (posible N+1):\n".implode("\n", $conMuchos)
        );
        $this->assertLessThanOrEqual(self::TOPE_PUBLICAS, count($conMuchos), "{$url} hace demasiadas consultas:\n".implode("\n", $conMuchos));
    }

    #[DataProvider('paginasAdmin')]
    public function test_paginas_admin_no_hacen_mas_consultas_con_mas_datos(string $url)
    {
        $admin = $this->crearAdmin();

        $this->cargarSitio(13); // más de una página (12 por página)
        $conPocos = $this->contarConsultas($url, $admin);

        $this->cargarSitio(27);
        $conMuchos = $this->contarConsultas($url, $admin);

        $this->assertSame(
            count($conPocos), count($conMuchos),
            "{$url} hace más consultas con más datos (posible N+1):\n".implode("\n", $conMuchos)
        );
        $this->assertLessThanOrEqual(self::TOPE_ADMIN, count($conMuchos), "{$url} hace demasiadas consultas:\n".implode("\n", $conMuchos));
    }

    public function test_el_contador_de_visitas_agrega_pocas_consultas()
    {
        $this->cargarSitio(3);

        // Primera visita del día: busca si ya vino (1) y la registra (1)
        $primera = $this->consultasAVisitas('/novedades');
        $this->assertSame(1, DB::table('visitas')->count());
        $this->assertCount(2, $primera, "La primera visita debería costar 2 consultas:\n".implode("\n", $primera));

        // Recarga: solo la búsqueda, no inserta
        $recarga = $this->consultasAVisitas('/novedades');
        $this->assertSame(1, DB::table('visitas')->count());
        $this->assertCount(1, $recarga, "Al recargar, el contador debería hacer una sola consulta:\n".implode("\n", $recarga));
    }

    /** @return list<string> consultas a la tabla visitas que hizo una sola carga de la página */
    private function consultasAVisitas(string $url): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        $consultas = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        return array_values(array_filter($consultas, fn ($sql) => str_contains($sql, '"visitas"') || str_contains($sql, '`visitas`')));
    }

    #[DataProvider('paginasPublicas')]
    public function test_paginas_publicas_responden_rapido(string $url)
    {
        $url = $this->conFechaDeHoy($url);
        $this->cargarSitio(30);
        $this->get($url)->assertOk(); // la primera compila las vistas: no se mide

        $inicio = hrtime(true);
        $this->get($url)->assertOk();
        $ms = (hrtime(true) - $inicio) / 1e6;

        $this->assertLessThan(self::TOPE_MS, $ms, sprintf('%s tardó %d ms', $url, $ms));
    }

    /* ======================= Ayudantes ======================= */

    /**
     * SQL de cada consulta que hizo la página. Antes hace una carga sin medir, para no
     * contar lo que pasa una sola vez (registrar la visita del día, cachear los permisos).
     *
     * @return list<string>
     */
    private function contarConsultas(string $url, ?User $usuario = null): array
    {
        $usuario ? $this->actingAs($usuario)->get($url) : $this->get($url);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $respuesta = $usuario ? $this->actingAs($usuario)->get($url) : $this->get($url);

        $consultas = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        $respuesta->assertOk();

        return $consultas;
    }

    /** El buscador por fecha necesita la fecha en que se cargaron las noticias */
    private function conFechaDeHoy(string $url): string
    {
        return str_replace('busqueda='.PHP_EOL, 'busqueda='.now()->toDateString(), $url);
    }
}
