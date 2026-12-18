<?php

namespace Tests\Feature\Seguridad;

use App\Models\User;
use Database\Seeders\RoleAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Verificación en dos pasos (2FA) del panel admin.
 */
class DosFactoresTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'ClaveSegura2026';

    private const CODIGOS = ['aaaaaaaaaa-1111111111', 'bbbbbbbbbb-2222222222'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionsSeeder::class);
        config(['seguridad.admin_2fa_obligatorio' => true]);
    }

    private function admin(bool $con2fa = false): User
    {
        $admin = User::factory()->create(['email' => 'admin@cisne.test', 'password' => Hash::make(self::CLAVE)]);
        $admin->assignRole('admin');

        if ($con2fa) {
            $admin->forceFill([
                'two_factor_secret' => encrypt((new Google2FA)->generateSecretKey()),
                'two_factor_recovery_codes' => encrypt(json_encode(self::CODIGOS)),
                'two_factor_confirmed_at' => now(),
            ])->save();
        }

        return $admin;
    }

    private function codigoActual(User $user): string
    {
        return (new Google2FA)->getCurrentOtp(decrypt($user->fresh()->two_factor_secret));
    }

    private function loginConClave(): \Illuminate\Testing\TestResponse
    {
        return $this->post('/login', ['email' => 'admin@cisne.test', 'password' => self::CLAVE]);
    }

    /* ================= Obligatorio para el panel ================= */

    public function test_admin_sin_2fa_es_llevado_a_configurarlo()
    {
        $this->actingAs($this->admin());

        foreach (['/admin/panel', '/admin/noticias', '/admin/profesionales/crear'] as $url) {
            $this->get($url)->assertRedirect(route('admin.seguridad'));
        }

        $this->getJson('/admin/panel/estadisticas')->assertForbidden();
    }

    public function test_admin_con_2fa_usa_el_panel()
    {
        $this->actingAs($this->admin(con2fa: true))->get('/admin/panel')->assertOk();
    }

    public function test_sin_obligacion_el_panel_funciona_sin_2fa()
    {
        config(['seguridad.admin_2fa_obligatorio' => false]);

        $this->actingAs($this->admin())->get('/admin/panel')->assertOk();
    }

    /* ================= Activarlo ================= */

    public function test_la_pagina_de_seguridad_pide_la_contrasena()
    {
        $this->actingAs($this->admin())->get('/admin/seguridad')->assertRedirect(route('password.confirm'));

        $this->get(route('password.confirm'))->assertOk()->assertSee('Confirmá tu contraseña');
    }

    public function test_despues_del_login_no_vuelve_a_pedir_la_contrasena()
    {
        $this->admin();

        $this->loginConClave()->assertRedirect('/admin/panel');
        $this->get('/admin/panel')->assertRedirect(route('admin.seguridad'));
        $this->get('/admin/seguridad')->assertOk()->assertSee('Activar');
    }

    public function test_activar_escanear_y_confirmar()
    {
        $admin = $this->admin();
        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()]);

        // 1. Activar: genera la clave y muestra el QR
        $this->post(route('two-factor.enable'))->assertRedirect();
        $this->get('/admin/seguridad')
            ->assertOk()
            ->assertSee('<svg', false)
            ->assertSee(decrypt($admin->fresh()->two_factor_secret));

        // Todavía no está confirmado: el panel sigue bloqueado
        $this->get('/admin/panel')->assertRedirect(route('admin.seguridad'));

        // 2. Código incorrecto
        $this->from('/admin/seguridad')->post(route('two-factor.confirm'), ['code' => '000000'])
            ->assertRedirect('/admin/seguridad');
        $this->assertNull($admin->fresh()->two_factor_confirmed_at);

        // 3. Código correcto: queda activo y muestra los códigos de recuperación una sola vez
        $this->from('/admin/seguridad')->post(route('two-factor.confirm'), ['code' => $this->codigoActual($admin)])
            ->assertRedirect('/admin/seguridad');
        $this->assertNotNull($admin->fresh()->two_factor_confirmed_at);

        $codigos = $admin->fresh()->recoveryCodes();
        $this->assertCount(8, $codigos);
        $this->get('/admin/seguridad')->assertOk()->assertSee('está activa')->assertSee($codigos[0]);
        $this->get('/admin/seguridad')->assertOk()->assertDontSee($codigos[0]);

        $this->get('/admin/panel')->assertOk();
    }

    public function test_activar_pide_contrasena_reciente()
    {
        $this->actingAs($this->admin())->post(route('two-factor.enable'))->assertRedirect(route('password.confirm'));
        $this->assertNull(User::first()->two_factor_secret);
    }

    /* ================= Login con 2FA ================= */

    public function test_con_2fa_la_contrasena_sola_no_alcanza()
    {
        $this->admin(con2fa: true);

        $this->loginConClave()->assertRedirect(route('two-factor.login'));
        $this->assertGuest();

        $this->get('/admin/panel')->assertRedirect();
        $this->assertGuest();

        $this->get(route('two-factor.login'))->assertOk()->assertSee('Verificación en dos pasos');
    }

    public function test_codigo_incorrecto_no_entra()
    {
        $this->admin(con2fa: true);
        $this->loginConClave();

        $this->post(route('two-factor.login.store'), ['code' => '000000'])
            ->assertRedirect(route('two-factor.login'))
            ->assertSessionHasErrors('code');

        $this->assertGuest();
        $this->followingRedirects()->get(route('two-factor.login'))->assertSee('El código no es válido');
    }

    public function test_codigo_correcto_entra_al_panel()
    {
        $admin = $this->admin(con2fa: true);
        $this->loginConClave();

        $this->post(route('two-factor.login.store'), ['code' => $this->codigoActual($admin)])
            ->assertRedirect('/admin/panel');

        $this->assertAuthenticatedAs($admin);
        $this->get('/admin/panel')->assertOk();
    }

    public function test_codigo_de_recuperacion_entra_una_sola_vez()
    {
        $admin = $this->admin(con2fa: true);

        $this->loginConClave();
        $this->post(route('two-factor.login.store'), ['recovery_code' => self::CODIGOS[0]])->assertRedirect('/admin/panel');
        $this->assertAuthenticatedAs($admin);
        $this->assertNotContains(self::CODIGOS[0], $admin->fresh()->recoveryCodes());

        $this->post('/logout');
        $this->loginConClave();
        $this->post(route('two-factor.login.store'), ['recovery_code' => self::CODIGOS[0]])
            ->assertSessionHasErrors('recovery_code');
        $this->assertGuest();
    }

    public function test_pantalla_del_codigo_sin_haber_puesto_la_contrasena()
    {
        $this->get(route('two-factor.login'))->assertRedirect();
        $this->post(route('two-factor.login.store'), ['code' => '123456'])->assertRedirect();
        $this->assertGuest();
    }

    public function test_contrasena_incorrecta_no_llega_al_codigo()
    {
        $this->admin(con2fa: true);

        $this->post('/login', ['email' => 'admin@cisne.test', 'password' => 'otra-cosa'])
            ->assertSessionHasErrors('email');

        $this->assertFalse(session()->has('login.id'));
    }

    public function test_fuerza_bruta_del_codigo_se_bloquea()
    {
        $this->admin(con2fa: true);
        $this->loginConClave();

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('two-factor.login.store'), ['code' => '00000'.$i])->assertRedirect();
        }

        $this->post(route('two-factor.login.store'), ['code' => '999999'])->assertStatus(429);
    }

    /* ================= Plan B ================= */

    public function test_comando_para_desactivarlo_si_se_pierde_el_celular()
    {
        $admin = $this->admin(con2fa: true);

        $this->artisan('admin:desactivar-2fa', ['email' => 'admin@cisne.test'])->assertSuccessful();

        $this->assertNull($admin->fresh()->two_factor_secret);
        $this->assertNull($admin->fresh()->two_factor_confirmed_at);

        $this->artisan('admin:desactivar-2fa', ['email' => 'nadie@cisne.test'])->assertFailed();
    }
}
