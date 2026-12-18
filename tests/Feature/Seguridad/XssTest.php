<?php

namespace Tests\Feature\Seguridad;

use App\Mail\ConfirmacionFormulario;
use App\Mail\EnvioDeForm;
use App\Models\CategoriasNews;
use App\Models\DireccionHogarModel;
use App\Models\HogarModel;
use App\Models\NoticiasModel;
use App\Models\ProfesionalesModel;
use App\Models\RedesHogarModel;
use App\Models\User;
use Database\Seeders\CategoriaNewsSeeder;
use Database\Seeders\RoleAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * XSS: todo texto cargado por usuarios o por el admin se muestra escapado.
 *
 * Nota: el buscador de /novedades arma las tarjetas en JavaScript con innerHTML
 * (public/js/noticias/buscarNoticias.js). Eso no se puede probar con PHPUnit:
 * queda para los tests de navegador.
 */
class XssTest extends TestCase
{
    use RefreshDatabase;

    private const SCRIPT = '<script>alert("xss")</script>';

    private const IMG = '<img src=x onerror=alert(1)>';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CategoriaNewsSeeder::class, RoleAndPermissionsSeeder::class]);
    }

    private function noticiaMaliciosa(): NoticiasModel
    {
        return NoticiasModel::create([
            'titulo' => 'Titulo '.self::SCRIPT,
            'descripcion' => "Linea 1\n".self::IMG."\nLinea 3 ".self::SCRIPT,
            'categoria_id' => CategoriasNews::firstOrFail()->id,
        ]);
    }

    public function test_detalle_de_noticia_escapa_titulo_y_descripcion()
    {
        $noticia = $this->noticiaMaliciosa();

        $this->get("/noticias/{$noticia->id}")
            ->assertOk()
            ->assertDontSee(self::SCRIPT, false)
            ->assertDontSee(self::IMG, false)
            ->assertSee(e(self::IMG), false)
            // Los saltos de línea se siguen mostrando
            ->assertSee('<br', false);
    }

    public function test_listado_de_novedades_escapa_el_titulo()
    {
        $this->noticiaMaliciosa();

        $this->get('/novedades')
            ->assertOk()
            ->assertDontSee(self::SCRIPT, false);
    }

    public function test_home_escapa_profesionales_e_instituciones()
    {
        ProfesionalesModel::create([
            'nombre' => 'Ana '.self::SCRIPT,
            'especialidad' => self::IMG,
            'matricula' => 'MP 12345',
        ]);

        $redes = RedesHogarModel::crearRedes(self::SCRIPT, 'javascript:alert(1)', self::IMG);
        $direccion = DireccionHogarModel::crearDireccion('Santa Fe', self::SCRIPT, 'Rosario', 'Calle 123');
        HogarModel::crearHogar('Hogar '.self::SCRIPT, self::IMG, $redes->id, $direccion->id);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString(self::SCRIPT, $html);
        $this->assertStringNotContainsString(self::IMG, $html);
        $this->assertDoesNotMatchRegularExpression('/href\s*=\s*["\']\s*javascript:/i', $html, 'Link con javascript: en la home');
    }

    public function test_panel_admin_escapa_lo_que_cargo_el_publico()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $noticia = $this->noticiaMaliciosa();

        foreach (['/admin/noticias', "/admin/noticias/{$noticia->id}/editar"] as $uri) {
            $this->actingAs($admin)->get($uri)
                ->assertOk()
                ->assertDontSee(self::SCRIPT, false)
                ->assertDontSee(self::IMG, false);
        }
    }

    public function test_mail_al_administrador_escapa_los_datos_del_formulario()
    {
        $html = (new EnvioDeForm([
            'opcion' => 'particular',
            'name' => self::SCRIPT,
            'email' => 'juan@example.com',
            'tel' => self::IMG,
        ]))->render();

        $this->assertStringNotContainsString(self::SCRIPT, $html);
        $this->assertStringNotContainsString(self::IMG, $html);
    }

    public function test_mail_de_confirmacion_escapa_los_datos_del_formulario()
    {
        $html = (new ConfirmacionFormulario([
            'opcion' => 'institucion',
            'name' => self::SCRIPT,
            'email' => 'juan@example.com',
        ]))->render();

        $this->assertStringNotContainsString(self::SCRIPT, $html);
    }

    /** El JSON del buscador no tiene que romperse con HTML en los títulos */
    public function test_buscador_devuelve_json_valido_con_html_en_el_titulo()
    {
        $this->noticiaMaliciosa();

        $this->getJson('/noticias/buscadorTitulo?busqueda=Titulo')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonCount(1);
    }
}
