<?php

namespace Tests\Feature;

use App\Http\Middleware\TrackVisits;
use App\Models\CategoriasNews;
use App\Models\NoticiasModel;
use App\Models\User;
use App\Models\Visita;
use Database\Seeders\CategoriaNewsSeeder;
use Database\Seeders\RoleAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Contador de visitas del panel (middleware TrackVisits): solo personas,
 * una vez por sesión cada 30 minutos.
 */
class VisitasTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CategoriaNewsSeeder::class, RoleAndPermissionsSeeder::class]);
        $this->withHeader('User-Agent', self::CHROME);
    }

    public function test_una_persona_que_entra_cuenta_una_visita()
    {
        $this->get('/')->assertOk();

        $this->assertSame(1, Visita::count());
    }

    public function test_recargar_y_recorrer_paginas_cuenta_una_vez()
    {
        $this->get('/');
        $this->get('/');
        $this->get('/novedades');
        $this->flushSession();   // aunque borre cookies, la IP es la misma
        $this->get('/');

        $this->assertSame(1, Visita::count());
    }

    public function test_dos_ips_distintas_son_dos_visitas()
    {
        $this->withServerVariables(['REMOTE_ADDR' => '181.1.1.1'])->get('/');
        $this->withServerVariables(['REMOTE_ADDR' => '190.2.2.2'])->get('/');
        $this->withServerVariables(['REMOTE_ADDR' => '181.1.1.1'])->get('/novedades');

        $this->assertSame(2, Visita::count());
    }

    public function test_la_misma_ip_vuelve_a_contar_al_dia_siguiente()
    {
        $this->travelTo(now()->setTime(23, 50));
        $this->get('/');
        $this->travel(5)->minutes();
        $this->get('/');
        $this->assertSame(1, Visita::count());

        $this->travel(10)->minutes(); // ya es el día siguiente
        $this->get('/');
        $this->assertSame(2, Visita::count());
    }

    public function test_la_ip_no_se_guarda_legible()
    {
        $this->withServerVariables(['REMOTE_ADDR' => '181.45.67.89'])->get('/');

        $visita = Visita::firstOrFail();
        $this->assertSame(TrackVisits::huella('181.45.67.89'), $visita->visitante);
        $this->assertStringNotContainsString('181.45', (string) $visita->visitante);
    }

    public static function navegadores(): array
    {
        return [
            'chrome' => [self::CHROME],
            'firefox' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0'],
            'safari iphone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1'],
            'chrome android' => ['Mozilla/5.0 (Linux; Android 14; SM-A546E) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.6778.81 Mobile Safari/537.36'],
            'samsung' => ['Mozilla/5.0 (Linux; Android 14; SAMSUNG SM-A546E) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/26.0 Chrome/122.0.0.0 Mobile Safari/537.36'],
            'edge' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0'],
            'navegador de instagram' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Instagram 345.0.0.0 (iPhone14,5; iOS 17_5; es_AR; es)'],
            'navegador de facebook' => ['Mozilla/5.0 (Linux; Android 14; moto g54) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/131.0.0.0 Mobile Safari/537.36 [FB_IAB/FB4A;FBAV/490.0.0.0;]'],
        ];
    }

    #[DataProvider('navegadores')]
    public function test_los_navegadores_reales_no_se_confunden_con_bots(string $ua)
    {
        $this->assertFalse(TrackVisits::esBot($ua));
    }

    public static function bots(): array
    {
        return [
            'google' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'],
            'bing' => ['Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)'],
            'preview de whatsapp' => ['WhatsApp/2.23.20.0 A'],
            'preview de facebook' => ['facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)'],
            'curl' => ['curl/8.4.0'],
            'python' => ['python-requests/2.31.0'],
            'chrome headless' => ['Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/131.0.0.0 Safari/537.36'],
            'lighthouse' => ['Mozilla/5.0 (Linux; Android 11; moto g power (2022)) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36 Chrome-Lighthouse'],
            'ahrefs' => ['Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)'],
            'gptbot' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)'],
            'vacío' => [''],
        ];
    }

    #[DataProvider('bots')]
    public function test_los_bots_no_cuentan(string $ua)
    {
        $this->withHeader('User-Agent', $ua)->get('/')->assertOk();

        $this->assertSame(0, Visita::count());
    }

    public function test_pedidos_ajax_y_json_no_cuentan()
    {
        NoticiasModel::create(['titulo' => 'Hola', 'descripcion' => 'x', 'categoria_id' => CategoriasNews::firstOrFail()->id]);

        $this->getJson('/noticias/buscadorTitulo?busqueda=Hola')->assertOk();
        $this->get('/', ['X-Requested-With' => 'XMLHttpRequest']);

        $this->assertSame(0, Visita::count());
    }

    public function test_prefetch_del_navegador_no_cuenta()
    {
        $this->get('/', ['Sec-Purpose' => 'prefetch']);
        $this->get('/', ['Purpose' => 'prefetch']);

        $this->assertSame(0, Visita::count());
    }

    public function test_paginas_que_no_existen_no_cuentan()
    {
        $this->get('/no-existe')->assertNotFound();
        $this->get('/noticias/999999')->assertNotFound();

        $this->assertSame(0, Visita::count());
    }

    public function test_formularios_y_post_no_cuentan()
    {
        $this->get('/forgot-password')->assertOk();
        $this->post('/contacto', []);

        $this->assertSame(0, Visita::count());
    }

    public function test_el_admin_navegando_no_cuenta()
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->get('/admin/panel')->assertOk();
        $this->actingAs($admin)->get('/')->assertOk();

        $this->assertSame(0, Visita::count());
    }
}
