<?php

namespace Tests\Feature\Seguridad;

use App\Models\User;
use App\Models\Visita;
use Database\Seeders\RoleAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * TrustProxies: la IP del visitante solo se toma de X-Forwarded-For si el
 * pedido viene de un proxy configurado en TRUSTED_PROXIES.
 */
class ProxiesTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionsSeeder::class);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    public function test_sin_proxies_un_x_forwarded_for_falso_no_saltea_el_limite()
    {
        config(['seguridad.proxies' => '']);

        $ultimo = null;
        for ($i = 1; $i <= 4; $i++) {
            $ultimo = $this->withHeader('X-Forwarded-For', "200.0.0.$i")->post('/contacto', []);
        }

        $ultimo->assertStatus(429);
    }

    public function test_sin_proxies_un_x_forwarded_for_falso_no_infla_las_visitas()
    {
        config(['seguridad.proxies' => '']);

        for ($i = 1; $i <= 5; $i++) {
            $this->withHeaders(['User-Agent' => self::CHROME, 'X-Forwarded-For' => "200.0.0.$i"])->get('/');
        }

        $this->assertSame(1, Visita::count());
    }

    public function test_desde_un_proxy_configurado_se_usa_la_ip_real()
    {
        config(['seguridad.proxies' => '10.0.0.1, 10.0.1.0/24']);

        foreach (['10.0.0.1', '10.0.1.77'] as $proxy) {
            $this->actingAs($this->admin())
                ->withServerVariables(['REMOTE_ADDR' => $proxy])
                ->withHeader('X-Forwarded-For', '181.10.20.30')
                ->get(route('admin.diagnostico-ip'))
                ->assertOk()
                ->assertSee('Proxy configurado correctamente')
                ->assertSee('181.10.20.30');
        }
    }

    public function test_desde_una_ip_que_no_es_el_proxy_se_ignora_el_header()
    {
        config(['seguridad.proxies' => '10.0.0.1']);

        $this->actingAs($this->admin())
            ->withServerVariables(['REMOTE_ADDR' => '200.50.60.70'])
            ->withHeader('X-Forwarded-For', '1.2.3.4')
            ->get(route('admin.diagnostico-ip'))
            ->assertOk()
            ->assertSee('falta configurarlo');
    }

    public function test_diagnostico_sin_proxy_dice_que_esta_todo_bien()
    {
        $this->actingAs($this->admin())
            ->get(route('admin.diagnostico-ip'))
            ->assertOk()
            ->assertSee('no hay que configurar nada');
    }

    public function test_diagnostico_detecta_cloudflare()
    {
        $this->actingAs($this->admin())
            ->withHeaders(['CF-Connecting-IP' => '181.10.20.30', 'X-Forwarded-For' => '181.10.20.30'])
            ->get(route('admin.diagnostico-ip'))
            ->assertOk()
            ->assertSee('Cloudflare');
    }

    public function test_diagnostico_escapa_los_headers()
    {
        $this->actingAs($this->admin())
            ->withHeader('X-Forwarded-For', '<script>alert(1)</script>')
            ->get(route('admin.diagnostico-ip'))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false);
    }
}
