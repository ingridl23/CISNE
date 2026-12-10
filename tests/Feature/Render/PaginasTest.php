<?php

namespace Tests\Feature\Render;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CargaDatosDelSitio;
use Tests\TestCase;

/**
 * Renderizado del lado del servidor: cada página carga (200), muestra lo importante,
 * no tiene restos de errores ni acentos rotos y todos sus archivos locales existen.
 */
class PaginasTest extends TestCase
{
    use CargaDatosDelSitio;
    use RefreshDatabase;

    /** Textos que delatan un error o un problema de codificación en el HTML */
    private const TEXTOS_PROHIBIDOS = [
        'Ã¡', 'Ã©', 'Ã­', 'Ã³', 'Ãº', 'Ã±', 'Â¡', 'Â¿', 'Ã', // acentos rotos (UTF-8 leído como Latin-1)
        'Undefined variable', 'Undefined array key', 'Undefined index',
        'Trying to access array offset', 'Attempt to read property',
        'ErrorException', 'Stack trace', 'Whoops', 'SQLSTATE',
    ];

    /* ===================== Páginas públicas ===================== */

    public function test_home_con_datos()
    {
        $this->cargarSitio(4);

        $html = $this->paginaSana('/');

        $this->assertStringContainsString('Lucía Fernández', $html);
        $this->assertStringContainsString('Hogar San José', $html);
        $this->assertMatchesRegularExpression('/<form[^>]+action="[^"]*\/contacto"/', $html, 'Falta el formulario de contacto');
        $this->assertMatchesRegularExpression('/<form[^>]+action="[^"]*\/login"/', $html, 'Falta el formulario de login');
        $this->assertStringContainsString('name="_token"', $html, 'Los formularios no tienen token CSRF');
    }

    public function test_home_con_la_base_vacia()
    {
        $this->paginaSana('/');
    }

    public function test_novedades_con_datos()
    {
        $this->cargarSitio(4);

        $html = $this->paginaSana('/novedades');

        $this->assertStringContainsString('Noticia número 1', $html);
        $this->assertStringContainsString('Noticia número 4', $html);
    }

    public function test_novedades_con_la_base_vacia()
    {
        $this->paginaSana('/novedades');
    }

    public function test_novedades_pagina_2()
    {
        $this->cargarSitio(15);

        $this->paginaSana('/novedades?page=2');
    }

    public function test_detalle_de_noticia_con_imagen()
    {
        $noticia = $this->crearNoticia(conImagen: true, titulo: 'Taller de memoria');

        $html = $this->paginaSana("/noticias/{$noticia->id}");

        $this->assertStringContainsString('Taller de memoria', $html);
        $this->assertStringContainsString("noticias/n{$noticia->id}.jpg", $html);
        $this->assertStringContainsString('Segunda línea', $html);
    }

    public function test_detalle_de_noticia_sin_imagen()
    {
        $noticia = $this->crearNoticia(conImagen: false, titulo: 'Noticia sin foto');

        $this->assertStringContainsString('Noticia sin foto', $this->paginaSana("/noticias/{$noticia->id}"));
    }

    public function test_home_con_registros_sin_imagen_ni_matricula()
    {
        $this->crearProfesional(conImagen: false, matricula: null);
        $this->crearHogar(conImagen: false);

        $this->paginaSana('/');
    }

    public function test_recuperar_contrasena()
    {
        $html = $this->paginaSana('/forgot-password');

        $this->assertStringContainsString('name="email"', $html);
    }

    public function test_pagina_404()
    {
        $respuesta = $this->get('/esta-pagina-no-existe');

        $respuesta->assertNotFound();
        $this->assertSinErrores($respuesta->getContent());
    }

    public function test_pagina_500_no_muestra_detalles_internos()
    {
        config(['app.debug' => false]);
        Route::get('/_prueba-error', fn () => throw new \RuntimeException('detalle interno secreto'));

        $respuesta = $this->get('/_prueba-error');

        $respuesta->assertStatus(500);
        $respuesta->assertDontSee('detalle interno secreto');
        $respuesta->assertDontSee('RuntimeException');
    }

    /* ======================= Panel admin ======================= */

    public static function paginasAdmin(): array
    {
        return [
            'panel' => ['/admin/panel'],
            'profesionales' => ['/admin/profesionales'],
            'profesional nuevo' => ['/admin/profesionales/crear'],
            'noticias' => ['/admin/noticias'],
            'noticia nueva' => ['/admin/noticias/crear'],
            'instituciones' => ['/admin/instituciones'],
            'institución nueva' => ['/admin/instituciones/crear'],
            'diagnóstico de IP' => ['/admin/diagnostico-ip'],
        ];
    }

    #[DataProvider('paginasAdmin')]
    public function test_admin_con_datos(string $url)
    {
        $admin = $this->crearAdmin();
        $this->cargarSitio(4);

        $this->paginaSana($url, $admin);
    }

    #[DataProvider('paginasAdmin')]
    public function test_admin_con_la_base_vacia(string $url)
    {
        $this->paginaSana($url, $this->crearAdmin());
    }

    public function test_admin_formularios_de_edicion()
    {
        $admin = $this->crearAdmin();
        $profesional = $this->crearProfesional();
        $noticia = $this->crearNoticia();
        $hogar = $this->crearHogar();

        $html = $this->paginaSana("/admin/profesionales/{$profesional->id}/editar", $admin);
        $this->assertStringContainsString('Lucía Fernández', $html);
        $this->assertStringContainsString("profesionales/p{$profesional->id}.jpg", $html, 'No muestra la imagen actual del profesional');

        $html = $this->paginaSana("/admin/noticias/{$noticia->id}/editar", $admin);
        $this->assertStringContainsString('Jornada de salud mental', $html);
        $this->assertStringContainsString("noticias/n{$noticia->id}.jpg", $html, 'No muestra la imagen actual de la noticia');

        $html = $this->paginaSana("/admin/instituciones/{$hogar->id}/editar", $admin);
        $this->assertStringContainsString('Hogar San José', $html);
        $this->assertStringContainsString("hogares/h{$hogar->id}.jpg", $html, 'No muestra la imagen actual de la institución');
    }

    public function test_admin_formularios_de_edicion_sin_imagen()
    {
        $admin = $this->crearAdmin();
        $profesional = $this->crearProfesional(conImagen: false);
        $noticia = $this->crearNoticia(conImagen: false);
        $hogar = $this->crearHogar(conImagen: false);

        $this->paginaSana("/admin/profesionales/{$profesional->id}/editar", $admin);
        $this->paginaSana("/admin/noticias/{$noticia->id}/editar", $admin);
        $this->paginaSana("/admin/instituciones/{$hogar->id}/editar", $admin);
    }

    public function test_estadisticas_del_panel()
    {
        $admin = $this->crearAdmin();
        $this->cargarSitio(3);

        $this->actingAs($admin)
            ->getJson('/admin/panel/estadisticas')
            ->assertOk()
            ->assertJson(['profesionales' => 3, 'noticias' => 3, 'hogares' => 3]);
    }

    /* ======================= Metadatos ======================= */

    /** La noticia 1 existe porque cada test carga el sitio antes de pedir la página */
    public static function paginasPublicas(): array
    {
        return [
            'home' => ['/'],
            'novedades' => ['/novedades'],
            'detalle de noticia' => ['/noticias/1'],
            'recuperar contraseña' => ['/forgot-password'],
        ];
    }

    #[DataProvider('paginasPublicas')]
    public function test_metadatos_basicos(string $url)
    {
        $this->cargarSitio(3);

        $html = $this->paginaSana($url);

        $this->assertMatchesRegularExpression('/<html[^>]*\blang="es/i', $html, 'Falta lang="es" en <html>');
        $this->assertMatchesRegularExpression('/<title>\s*\S.*<\/title>/is', $html, 'Falta un <title> con texto');
        $this->assertMatchesRegularExpression('/<meta[^>]+name="viewport"/i', $html, 'Falta la meta viewport');
        $this->assertMatchesRegularExpression('/<meta[^>]+charset="?utf-8/i', $html, 'Falta la meta charset utf-8');
    }

    #[DataProvider('paginasPublicas')]
    public function test_todas_las_imagenes_tienen_alt(string $url)
    {
        $this->cargarSitio(3);

        preg_match_all('/<img\b[^>]*>/i', $this->paginaSana($url), $imgs);

        $sinAlt = array_filter($imgs[0], fn ($img) => ! preg_match('/\balt\s*=/i', $img));
        $this->assertSame([], array_values($sinAlt), 'Imágenes sin atributo alt');
    }

    #[DataProvider('paginasPublicas')]
    public function test_los_archivos_locales_que_pide_el_html_existen(string $url)
    {
        $this->cargarSitio(3); // la tercera noticia, profesional e institución no tienen imagen

        $faltantes = $this->archivosLocalesFaltantes($this->paginaSana($url));

        $this->assertSame([], $faltantes, 'El HTML pide archivos que no existen en public/');
    }

    public function test_los_archivos_locales_del_panel_existen()
    {
        $admin = $this->crearAdmin();
        $this->cargarSitio(3);

        $faltantes = [];
        foreach (array_column(self::paginasAdmin(), 0) as $url) {
            $faltantes = [...$faltantes, ...$this->archivosLocalesFaltantes($this->paginaSana($url, $admin))];
        }

        $this->assertSame([], array_values(array_unique($faltantes)), 'El panel pide archivos que no existen en public/');
    }

    /* ======================= Ayudantes ======================= */

    /** Pide la página, verifica 200 y que no haya errores; devuelve el HTML. */
    private function paginaSana(string $url, ?User $usuario = null): string
    {
        $respuesta = $usuario ? $this->actingAs($usuario)->get($url) : $this->get($url);

        $this->assertOkConDetalle($respuesta, $url);

        $html = (string) $respuesta->getContent();
        $this->assertSinErrores($html, $url);

        return $html;
    }

    private function assertOkConDetalle(TestResponse $respuesta, string $url): void
    {
        $detalle = $respuesta->getStatusCode() === 200 ? '' : ($respuesta->exception?->getMessage()
            ?? mb_substr(strip_tags((string) $respuesta->getContent()), 0, 300));

        $this->assertSame(200, $respuesta->getStatusCode(), "{$url} respondió {$respuesta->getStatusCode()}: {$detalle}");
    }

    private function assertSinErrores(string $html, string $url = ''): void
    {
        $encontrados = [];
        foreach (self::TEXTOS_PROHIBIDOS as $texto) {
            $pos = mb_strpos($html, $texto);
            if ($pos !== false) {
                $encontrados[] = "\"{$texto}\": …".trim(preg_replace('/\s+/', ' ', mb_substr($html, max(0, $pos - 60), 140))).'…';
            }
        }

        $this->assertSame([], $encontrados, "{$url} tiene errores o acentos rotos");
    }

    /**
     * Rutas locales (css, js, imágenes) que no existen en public/, y rutas relativas
     * ("assets/x.png" sin "/" adelante): funcionan en la home pero se rompen en /noticias/5.
     *
     * @return list<string>
     */
    private function archivosLocalesFaltantes(string $html): array
    {
        preg_match_all('/\b(?:src|href)\s*=\s*"([^"#]+)"/i', $html, $m);

        $base = rtrim((string) config('app.url'), '/');
        $faltantes = [];

        foreach ($m[1] as $ref) {
            $ref = html_entity_decode($ref);
            if (str_starts_with($ref, $base)) {
                $ref = substr($ref, strlen($base));
            }
            if (preg_match('#^(?:[a-z][a-z0-9+.-]*:|//)#i', $ref)) {
                continue; // externo (https:, mailto:, tel:, data:, javascript:...)
            }

            $ruta = parse_url($ref, PHP_URL_PATH) ?: '';
            if (! preg_match('/\.(css|js|png|jpe?g|gif|svg|webp|ico|woff2?|ttf)$/i', $ruta)) {
                continue; // es una página, no un archivo
            }

            if (! str_starts_with($ruta, '/')) {
                $faltantes[] = "{$ruta} (ruta relativa: usar asset())";
            } elseif (! is_file(public_path(ltrim($ruta, '/')))) {
                $faltantes[] = $ruta;
            }
        }

        return array_values(array_unique($faltantes));
    }
}
