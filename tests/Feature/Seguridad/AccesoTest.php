<?php

namespace Tests\Feature\Seguridad;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use Database\Seeders\RoleAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Ingresos no autorizados: invitados, usuarios sin rol admin, sesión y CSRF.
 */
class AccesoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionsSeeder::class);
    }

    /** Todas las rutas del panel (los {id} se reemplazan por 1) */
    public static function rutasAdmin(): array
    {
        return [
            'panel' => ['get', '/admin/panel'],
            'estadisticas' => ['get', '/admin/panel/estadisticas'],
            'descargas' => ['get', '/admin/panel/descargas?tipo=pacientes'],
            'profesionales' => ['get', '/admin/profesionales'],
            'profesional crear form' => ['get', '/admin/profesionales/crear'],
            'profesional store' => ['post', '/admin/profesionales'],
            'profesional editar form' => ['get', '/admin/profesionales/1/editar'],
            'profesional update' => ['put', '/admin/profesionales/1'],
            'profesional imagen' => ['post', '/admin/profesionales/1/imagen'],
            'profesional destroy' => ['delete', '/admin/profesionales/1'],
            'instituciones' => ['get', '/admin/instituciones'],
            'institucion crear form' => ['get', '/admin/instituciones/crear'],
            'institucion editar form' => ['get', '/admin/instituciones/1/editar'],
            'institucion store' => ['post', '/admin/instituciones'],
            'institucion update' => ['put', '/admin/instituciones/1'],
            'institucion destroy' => ['delete', '/admin/instituciones/1'],
            'noticias' => ['get', '/admin/noticias'],
            'noticia crear form' => ['get', '/admin/noticias/crear'],
            'noticia store' => ['post', '/admin/noticias'],
            'noticia editar form' => ['get', '/admin/noticias/1/editar'],
            'noticia imagen' => ['post', '/admin/noticias/1/imagen'],
            'noticia update' => ['put', '/admin/noticias/1'],
            'noticia destroy' => ['delete', '/admin/noticias/1'],
        ];
    }

    #[DataProvider('rutasAdmin')]
    public function test_invitado_no_accede_al_panel(string $metodo, string $uri)
    {
        $this->{$metodo}($uri)->assertRedirect(route('home'));
        $this->assertGuest();
    }

    #[DataProvider('rutasAdmin')]
    public function test_usuario_sin_rol_admin_recibe_403(string $metodo, string $uri)
    {
        $usuario = User::factory()->create();
        $usuario->assignRole('user');

        $this->actingAs($usuario)->{$metodo}($uri)->assertForbidden();
    }

    #[DataProvider('rutasAdmin')]
    public function test_usuario_sin_ningun_rol_recibe_403(string $metodo, string $uri)
    {
        $this->actingAs(User::factory()->create())->{$metodo}($uri)->assertForbidden();
    }

    /** Si mañana se agrega una ruta /admin sin protección, este test lo detecta */
    public function test_toda_ruta_admin_exige_auth_y_rol_admin()
    {
        $desprotegidas = [];

        foreach (Route::getRoutes() as $ruta) {
            if (! str_starts_with($ruta->uri(), 'admin')) {
                continue;
            }
            $middleware = $ruta->gatherMiddleware();
            if (! in_array('auth', $middleware, true) || ! in_array('role:admin', $middleware, true)) {
                $desprotegidas[] = implode('|', $ruta->methods()).' '.$ruta->uri();
            }
        }

        $this->assertNotEmpty(iterator_to_array(Route::getRoutes()), 'No se cargaron rutas');
        $this->assertSame([], $desprotegidas, 'Rutas /admin sin auth + role:admin');
    }

    public function test_el_login_cambia_el_id_de_sesion()
    {
        $user = User::factory()->create();
        $this->startSession();
        $idAnterior = session()->getId();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($idAnterior, session()->getId(), 'Session fixation: el id no cambió');
    }

    public function test_despues_del_logout_no_se_puede_volver_al_panel()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->get('/admin/panel')->assertOk();
        $this->post('/logout');

        $this->assertGuest();
        $this->get('/admin/panel')->assertRedirect(route('home'));
    }

    public function test_login_con_usuario_inexistente_no_autentica()
    {
        $this->post('/login', ['email' => 'nadie@example.com', 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    /* ======================= CSRF ======================= */

    /**
     * Laravel desactiva el CSRF al correr tests: lo reactivamos para estos casos.
     */
    private function activarCsrf(): void
    {
        $this->app->bind(VerifyCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends VerifyCsrfToken {
            protected function runningUnitTests()
            {
                return false;
            }
        });
    }

    public static function postsSinToken(): array
    {
        return [
            'login' => ['/login', ['email' => 'a@example.com', 'password' => 'x']],
            'contacto' => ['/contacto', ['opcion' => 'particular', 'name' => 'Juan', 'email' => 'j@example.com']],
            'forgot-password' => ['/forgot-password', ['email' => 'a@example.com']],
            'logout' => ['/logout', []],
        ];
    }

    #[DataProvider('postsSinToken')]
    public function test_post_sin_token_csrf_es_rechazado(string $uri, array $datos)
    {
        $this->activarCsrf();

        $this->post($uri, $datos)->assertStatus(419);
    }

    public function test_admin_logueado_sin_token_csrf_no_puede_borrar()
    {
        $this->activarCsrf();
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->delete('/admin/noticias/1')->assertStatus(419);
    }
}
