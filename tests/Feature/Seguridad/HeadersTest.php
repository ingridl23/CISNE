<?php

namespace Tests\Feature\Seguridad;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Headers de seguridad y configuración que se ve desde afuera.
 */
class HeadersTest extends TestCase
{
    use RefreshDatabase;

    public static function paginasPublicas(): array
    {
        return [
            'home' => ['/'],
            'novedades' => ['/novedades'],
            'forgot-password' => ['/forgot-password'],
        ];
    }

    #[DataProvider('paginasPublicas')]
    public function test_paginas_publicas_mandan_headers_de_seguridad(string $uri)
    {
        $r = $this->get($uri)->assertOk();

        $r->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $r->assertHeader('X-Content-Type-Options', 'nosniff');
        $r->assertHeader('Referrer-Policy');
        $r->assertHeader('Permissions-Policy');
    }

    public function test_cookie_de_sesion_es_httponly_y_samesite()
    {
        config(['session.driver' => 'file']);

        $cookie = collect($this->get('/')->headers->getCookies())
            ->first(fn ($c) => $c->getName() === config('session.cookie'));

        $this->assertNotNull($cookie, 'No se envió la cookie de sesión');
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertContains(strtolower((string) $cookie->getSameSite()), ['lax', 'strict']);
    }

    public function test_con_debug_apagado_un_error_no_muestra_detalles()
    {
        config(['app.debug' => false]);
        Route::get('/_test/error', fn () => throw new \RuntimeException('detalle-interno-secreto'));

        $r = $this->get('/_test/error');

        $r->assertStatus(500);
        $r->assertDontSee('detalle-interno-secreto');
        $r->assertDontSee('RuntimeException');
        $r->assertDontSee(base_path(), false);
    }

    /**
     * Host header poisoning: si alguien manda la petición con otro Host,
     * el link del mail para resetear la contraseña no puede apuntar a su dominio.
     */
    public function test_link_de_reseteo_no_usa_un_host_falso()
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->post('http://atacante.example/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use ($user) {
            $url = $n->toMail($user)->actionUrl;
            $this->assertStringNotContainsString('atacante.example', $url, "Link de reseteo envenenado: $url");

            return true;
        });
    }

    public function test_cors_no_acepta_cualquier_origen()
    {
        $r = $this->withHeaders([
            'Origin' => 'https://atacante.example',
            'Access-Control-Request-Method' => 'POST',
        ])->options('/contacto');

        $this->assertNotSame('*', $r->headers->get('Access-Control-Allow-Origin'));
        $this->assertNotSame('https://atacante.example', $r->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_archivos_sensibles_no_son_accesibles()
    {
        foreach (['/.env', '/composer.json', '/storage/logs/laravel.log', '/.git/config'] as $uri) {
            $this->assertNotSame(200, $this->get($uri)->getStatusCode(), "$uri es accesible");
        }
    }
}
