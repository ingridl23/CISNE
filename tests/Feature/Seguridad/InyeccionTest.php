<?php

namespace Tests\Feature\Seguridad;

use App\Models\CategoriasNews;
use App\Models\NoticiasModel;
use App\Models\Paciente_Contacto;
use App\Models\User;
use Database\Seeders\CategoriaNewsSeeder;
use Database\Seeders\RoleAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Inyección SQL y parámetros manipulados en buscadores, ids de rutas y filtros.
 * Regla general: nunca un 500 y nunca datos de más.
 */
class InyeccionTest extends TestCase
{
    use RefreshDatabase;

    private CategoriasNews $cat1;

    private CategoriasNews $cat2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CategoriaNewsSeeder::class, RoleAndPermissionsSeeder::class]);

        [$this->cat1, $this->cat2] = CategoriasNews::orderBy('id')->take(2)->get()->all();

        NoticiasModel::create(['titulo' => 'Jornada de salud mental', 'descripcion' => 'x', 'categoria_id' => $this->cat1->id]);
        NoticiasModel::create(['titulo' => 'Taller para familias', 'descripcion' => 'x', 'categoria_id' => $this->cat2->id]);
    }

    private function assertSinErrorDeServidor(TestResponse $r): void
    {
        $this->assertLessThan(500, $r->getStatusCode(), "Error {$r->getStatusCode()} del servidor");
    }

    public static function payloadsSql(): array
    {
        return [
            'or clásico' => ["' OR '1'='1"],
            'comentario' => ["' OR 1=1 -- "],
            'union' => ["%' UNION SELECT id, email, password, name, 1, 1 FROM users -- "],
            'stacked' => ["x'; DROP TABLE noticias; -- "],
            'comilla sola' => ["'"],
            'barra invertida' => ['\\'],
        ];
    }

    #[DataProvider('payloadsSql')]
    public function test_buscador_por_titulo_no_es_inyectable(string $payload)
    {
        $r = $this->getJson('/noticias/buscadorTitulo?busqueda='.urlencode($payload));

        $this->assertSinErrorDeServidor($r);
        $r->assertOk()->assertJsonCount(0);
        $this->assertSame(2, NoticiasModel::count(), 'La tabla fue modificada');
    }

    /** % y _ son comodines de LIKE: buscarlos tiene que buscar el carácter literal */
    public static function comodinesLike(): array
    {
        return [
            'porcentaje' => ['%'],
            'guion bajo' => ['_'],
            'varios' => ['%%__'],
        ];
    }

    #[DataProvider('comodinesLike')]
    public function test_buscador_por_titulo_escapa_comodines_like(string $comodin)
    {
        $this->getJson('/noticias/buscadorTitulo?busqueda='.urlencode($comodin))
            ->assertOk()
            ->assertJsonCount(0);
    }

    #[DataProvider('payloadsSql')]
    public function test_buscador_por_categoria_no_es_inyectable(string $payload)
    {
        $r = $this->getJson('/noticias/buscadorCategoria?busqueda='.urlencode($payload));

        $this->assertSinErrorDeServidor($r);
        $this->assertSame([], $r->json() ?? [], 'Devolvió noticias con un id de categoría inválido');
    }

    public function test_buscador_por_categoria_con_or_no_trae_otras_categorias()
    {
        $r = $this->getJson('/noticias/buscadorCategoria?busqueda='.urlencode($this->cat2->id.' OR 1=1'));

        $this->assertSinErrorDeServidor($r);
        foreach ($r->json() ?? [] as $noticia) {
            $this->assertSame($this->cat2->nombre, $noticia['categoria']);
        }
    }

    #[DataProvider('payloadsSql')]
    public function test_buscador_por_fecha_no_es_inyectable(string $payload)
    {
        $r = $this->getJson('/noticias/buscadorFecha?busqueda='.urlencode('2025-01-01'.$payload));

        $this->assertSinErrorDeServidor($r);
        $this->assertSame([], $r->json() ?? []);
    }

    public static function parametrosArray(): array
    {
        return [
            'titulo' => ['/noticias/buscadorTitulo'],
            'categoria' => ['/noticias/buscadorCategoria'],
            'fecha' => ['/noticias/buscadorFecha'],
        ];
    }

    /** ?busqueda[]=x llega como array en vez de string */
    #[DataProvider('parametrosArray')]
    public function test_buscadores_con_parametro_array_no_rompen(string $uri)
    {
        $this->assertSinErrorDeServidor($this->getJson($uri.'?busqueda[]=x&busqueda[]=y'));
    }

    public static function idsManipulados(): array
    {
        return [
            'or' => ['1 OR 1=1'],
            'stacked' => ['1; DROP TABLE noticias'],
            'negativo' => ['-1'],
            'decimal' => ['1.5'],
            'enorme' => ['99999999999999999999999999'],
            'hex' => ['0x1'],
        ];
    }

    #[DataProvider('idsManipulados')]
    public function test_detalle_publico_de_noticia_con_id_manipulado_da_404(string $id)
    {
        $this->get('/noticias/'.rawurlencode($id))->assertNotFound();
    }

    #[DataProvider('idsManipulados')]
    public function test_rutas_admin_con_id_manipulado_dan_404(string $id)
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $id = rawurlencode($id);

        foreach (["/admin/noticias/$id/editar", "/admin/profesionales/$id/editar", "/admin/instituciones/$id/editar"] as $uri) {
            $r = $this->actingAs($admin)->get($uri);
            $this->assertSame(404, $r->getStatusCode(), "$uri devolvió {$r->getStatusCode()}");
        }

        $this->actingAs($admin)->delete("/admin/noticias/$id");
        $this->assertSame(2, NoticiasModel::count(), 'Se borró una noticia con un id manipulado');
    }

    public function test_editar_noticia_inexistente_da_404()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->get('/admin/noticias/99999/editar')->assertNotFound();
    }

    public static function filtrosExcel(): array
    {
        return [
            'desde no es fecha' => [['tipo' => 'pacientes', 'desde' => 'no-es-fecha']],
            'desde con sql' => [['tipo' => 'pacientes', 'desde' => "2025-01-01' OR '1'='1"]],
            'hasta array' => [['tipo' => 'pacientes', 'hasta' => ['x']]],
            'tipo array' => [['tipo' => ['pacientes']]],
        ];
    }

    #[DataProvider('filtrosExcel')]
    public function test_descarga_excel_con_filtros_manipulados_no_rompe(array $filtros)
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        Paciente_Contacto::create(['nombre' => 'Juan', 'email' => 'juan@example.com', 'telefono' => null]);

        $r = $this->actingAs($admin)->from('/admin/panel')->get('/admin/panel/descargas?'.http_build_query($filtros));

        $this->assertSinErrorDeServidor($r);
    }
}
