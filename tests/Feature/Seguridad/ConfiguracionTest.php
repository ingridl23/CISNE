<?php

namespace Tests\Feature\Seguridad;

use App\Mail\EnvioDeForm;
use App\Models\CategoriasNews;
use App\Models\NoticiasModel;
use App\Models\User;
use Database\Seeders\CategoriaNewsSeeder;
use Database\Seeders\RoleAndPermissionsSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Monolog\Handler\TestHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Configuración de seguridad: CSP con nonce, política de contraseñas,
 * registro de accesos, páginas de error propias y destino del formulario.
 */
class ConfiguracionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CategoriaNewsSeeder::class, RoleAndPermissionsSeeder::class]);
    }

    // ---------------------------------------------------------------
    // Content-Security-Policy
    // ---------------------------------------------------------------

    private function nonceDe(TestResponse $r): string
    {
        $csp = (string) $r->headers->get('Content-Security-Policy');
        $this->assertMatchesRegularExpression("/script-src [^;]*'nonce-([A-Za-z0-9+\/=]+)'/", $csp);
        preg_match("/'nonce-([A-Za-z0-9+\/=]+)'/", $csp, $m);

        return $m[1];
    }

    /** Todo <script> en línea (sin src) tiene que llevar el nonce de la respuesta. */
    private function assertScriptsEnLineaConNonce(TestResponse $r): void
    {
        $nonce = $this->nonceDe($r);
        preg_match_all('/<script\b([^>]*)>/i', $r->getContent(), $tags);

        foreach ($tags[1] as $atributos) {
            if (preg_match('/\bsrc\s*=/i', $atributos)) {
                continue;
            }
            $this->assertStringContainsString(
                'nonce="'.$nonce.'"',
                $atributos,
                "Hay un <script> en línea sin nonce: la CSP lo va a bloquear (<script$atributos>)"
            );
        }
    }

    /** Los onclick="" y similares no se pueden habilitar con nonce: no tiene que haber ninguno. */
    private function assertSinHandlersEnLinea(TestResponse $r): void
    {
        $this->assertDoesNotMatchRegularExpression(
            '/<[a-z][^>]*\son[a-z]+\s*=/i',
            $r->getContent(),
            'Hay un atributo on*="" en el HTML: la CSP lo va a bloquear'
        );
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    public function test_la_csp_es_estricta_con_los_scripts()
    {
        $csp = (string) $this->get('/')->headers->get('Content-Security-Policy');

        $this->assertNotSame('', $csp, 'No se manda Content-Security-Policy');
        $this->assertStringNotContainsString("'unsafe-inline' 'nonce", $csp);
        $this->assertDoesNotMatchRegularExpression("/script-src[^;]*'unsafe-(inline|eval)'/", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("base-uri 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("form-action 'self'", $csp);
    }

    public function test_cada_respuesta_usa_un_nonce_distinto()
    {
        $this->assertNotSame($this->nonceDe($this->get('/')), $this->nonceDe($this->get('/')));
    }

    public static function paginasPublicas(): array
    {
        return [
            'home' => ['/'],
            'novedades' => ['/novedades'],
            'forgot-password' => ['/forgot-password'],
        ];
    }

    #[DataProvider('paginasPublicas')]
    public function test_paginas_publicas_compatibles_con_la_csp(string $uri)
    {
        $r = $this->withSession(['success' => 'ok', 'error' => 'mal'])->get($uri)->assertOk();

        $this->assertScriptsEnLineaConNonce($r);
        $this->assertSinHandlersEnLinea($r);
    }

    public function test_detalle_de_noticia_compatible_con_la_csp()
    {
        $noticia = NoticiasModel::create([
            'titulo' => 'Noticia de prueba',
            'descripcion' => 'Texto',
            'categoria_id' => CategoriasNews::firstOrFail()->id,
        ]);

        $r = $this->withSession(['success' => 'ok'])->get('/noticias/'.$noticia->id)->assertOk();

        $this->assertScriptsEnLineaConNonce($r);
        $this->assertSinHandlersEnLinea($r);
    }

    public static function paginasAdmin(): array
    {
        return [
            'panel' => ['admin.panel'],
            'profesionales' => ['admin.profesionales'],
            'noticias' => ['admin.noticias'],
            'instituciones' => ['admin.instituciones'],
        ];
    }

    #[DataProvider('paginasAdmin')]
    public function test_paginas_admin_compatibles_con_la_csp(string $ruta)
    {
        // Con un registro, para que aparezcan los botones de eliminar
        NoticiasModel::create([
            'titulo' => 'Noticia de prueba',
            'descripcion' => 'Texto',
            'categoria_id' => CategoriasNews::firstOrFail()->id,
        ]);

        $r = $this->actingAs($this->admin())
            ->withSession(['success' => 'Guardado'])
            ->get(route($ruta))
            ->assertOk();

        $this->assertScriptsEnLineaConNonce($r);
        $this->assertSinHandlersEnLinea($r);
    }

    public function test_listado_admin_pasa_el_mensaje_al_dialogo_escapado()
    {
        $r = $this->actingAs($this->admin())
            ->withSession(['success' => '"><script>alert(1)</script>'])
            ->get(route('admin.noticias'))
            ->assertOk();

        $r->assertSee('data-mensaje="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"', false);
    }

    public function test_csp_en_modo_report_no_bloquea()
    {
        config(['seguridad.csp' => 'report']);
        $r = $this->get('/');

        $this->assertFalse($r->headers->has('Content-Security-Policy'));
        $this->assertTrue($r->headers->has('Content-Security-Policy-Report-Only'));
    }

    public function test_csp_se_puede_apagar()
    {
        config(['seguridad.csp' => 'off']);
        $r = $this->get('/');

        $this->assertFalse($r->headers->has('Content-Security-Policy'));
        $this->assertFalse($r->headers->has('Content-Security-Policy-Report-Only'));
    }

    // ---------------------------------------------------------------
    // Contraseñas
    // ---------------------------------------------------------------

    public static function contraseniasDebiles(): array
    {
        return [
            'corta' => ['Ab1'],
            'sin números' => ['ClaveSinNumeros'],
            'sin mayúsculas' => ['clavesegura2026'],
            'sin minúsculas' => ['CLAVESEGURA2026'],
            'clásica' => ['password'],
        ];
    }

    #[DataProvider('contraseniasDebiles')]
    public function test_no_se_puede_restablecer_con_una_contrasenia_debil(string $clave)
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use ($user, $clave) {
            $this->post('/reset-password', [
                'token' => $n->token,
                'email' => $user->email,
                'password' => $clave,
                'password_confirmation' => $clave,
            ])->assertSessionHasErrors('password');

            return true;
        });
    }

    // ---------------------------------------------------------------
    // Registro de accesos (storage/logs/seguridad-*.log)
    // ---------------------------------------------------------------

    private function logDeSeguridad(): TestHandler
    {
        $handler = new TestHandler;
        config(['logging.channels.seguridad' => ['driver' => 'monolog', 'handler' => TestHandler::class]]);
        Log::forgetChannel('seguridad');
        Log::channel('seguridad')->getLogger()->setHandlers([$handler]);

        return $handler;
    }

    public function test_login_fallido_queda_registrado_sin_la_contrasenia()
    {
        $log = $this->logDeSeguridad();
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'clave-equivocada-123']);

        $this->assertTrue($log->hasWarningThatContains('Login fallido'));
        $registro = collect($log->getRecords())->first(fn ($r) => $r->message === 'Login fallido');
        $this->assertSame($user->email, $registro->context['email']);
        $this->assertTrue($registro->context['usuario_existe']);
        $this->assertStringNotContainsString('clave-equivocada-123', json_encode($log->getRecords()));
    }

    public function test_login_correcto_queda_registrado()
    {
        $log = $this->logDeSeguridad();
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertTrue($log->hasInfoThatContains('Login correcto'));
        $this->assertFalse($log->hasWarningThatContains('Login fallido'));
        $this->assertCount(1, $log->getRecords(), 'El login se registró más de una vez (listener duplicado)');
    }

    public function test_bloqueo_por_intentos_queda_registrado()
    {
        $log = $this->logDeSeguridad();

        for ($i = 0; $i < 6; $i++) {
            $this->post('/login', ['email' => 'nadie@example.com', 'password' => "mala-$i"]);
        }

        $this->assertTrue($log->hasWarningThatContains('Límite de intentos superado'));
    }

    // ---------------------------------------------------------------
    // Páginas de error propias
    // ---------------------------------------------------------------

    public function test_pagina_429_explica_que_hay_que_esperar()
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'nadie@example.com', 'password' => "mala-$i"]);
        }

        $this->post('/login', ['email' => 'nadie@example.com', 'password' => 'otra'])
            ->assertStatus(429)
            ->assertSee('Demasiados intentos')
            ->assertSee('esperá')
            ->assertHeader('Content-Security-Policy');
    }

    public function test_pagina_419_explica_que_vencio_el_formulario()
    {
        Route::get('/_test/419', fn () => abort(419));

        $this->get('/_test/419')
            ->assertStatus(419)
            ->assertSee('La página venció');
    }

    // ---------------------------------------------------------------
    // Formulario de contacto
    // ---------------------------------------------------------------

    public function test_el_destino_del_formulario_sale_de_la_configuracion()
    {
        Mail::fake();
        config(['seguridad.mail_contacto' => 'equipo@example.com']);

        $this->from('/')->post('/contacto', [
            'opcion' => 'particular',
            'name' => 'Juan Gómez',
            'email' => 'juan@example.com',
            'tel' => '3415551234',
        ])->assertSessionHas('success');

        Mail::assertSent(EnvioDeForm::class, fn ($m) => $m->hasTo('equipo@example.com'));
    }
}
