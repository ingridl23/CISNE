<?php

namespace Tests\Feature\Seguridad;

use App\Models\User;
use Database\Seeders\RoleAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

/**
 * CSS compilado con Vite: en producción se sirve desde public/build y en
 * desarrollo (npm run dev) desde el servidor de Vite, que la CSP tiene que permitir.
 */
class ViteTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(RoleAndPermissionsSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    public function test_el_panel_usa_el_css_compilado()
    {
        $html = $this->actingAs($this->admin())->get('/admin/panel')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<link[^>]+href="[^"]*/build/assets/app-[^"]+\.css"#', $html);
        $this->assertStringNotContainsString('mix-manifest', $html);
    }

    public function test_en_produccion_la_csp_no_permite_otros_puertos()
    {
        $csp = $this->get('/')->headers->get('Content-Security-Policy');

        $this->assertStringNotContainsString(':5173', $csp);
        $this->assertStringContainsString("connect-src 'self';", $csp);
    }

    public function test_con_npm_run_dev_la_csp_permite_el_servidor_de_vite()
    {
        $hot = tempnam(sys_get_temp_dir(), 'hot');
        file_put_contents($hot, 'http://localhost:5173');
        Vite::useHotFile($hot);

        try {
            $respuesta = $this->actingAs($this->admin())->get('/admin/panel')->assertOk();
            $csp = $respuesta->headers->get('Content-Security-Policy');

            $this->assertMatchesRegularExpression("#script-src 'self' 'nonce-[^']+' http://localhost:5173#", $csp);
            $this->assertStringContainsString('connect-src \'self\' http://localhost:5173 ws://localhost:5173', $csp);

            // El cliente de Vite lleva el nonce de la página
            preg_match("#'nonce-([^']+)'#", $csp, $m);
            $this->assertStringContainsString('src="http://localhost:5173/@vite/client"', $respuesta->getContent());
            $this->assertStringContainsString('nonce="'.$m[1].'"', $respuesta->getContent());
        } finally {
            unlink($hot);
        }
    }
}
