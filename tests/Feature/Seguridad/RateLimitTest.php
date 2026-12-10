<?php

namespace Tests\Feature\Seguridad;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Fuerza bruta y abuso de formularios públicos.
 */
class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_bloquea_tras_5_intentos_fallidos()
    {
        $user = User::factory()->create();

        for ($i = 1; $i <= 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => "mala-$i"])
                ->assertStatus(302);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'mala-6'])->assertStatus(429);

        // Bloqueado: ni con la contraseña correcta entra hasta que pase el minuto
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertStatus(429);
        $this->assertGuest();
    }

    public function test_forgot_password_tiene_limite()
    {
        Notification::fake();
        $user = User::factory()->create();

        $respuestas = [];
        for ($i = 0; $i < 10; $i++) {
            $respuestas[] = $this->post('/forgot-password', ['email' => $user->email])->getStatusCode();
        }

        $this->assertContains(429, $respuestas, 'Se pueden pedir links de reseteo sin límite');
    }

    public function test_formulario_de_contacto_tiene_limite()
    {
        Mail::fake();

        $respuestas = [];
        for ($i = 0; $i < 10; $i++) {
            $respuestas[] = $this->from('/')->post('/contacto', [
                'opcion' => 'institucion',
                'name' => 'Spam',
                // Cada envío manda un mail de confirmación a esta dirección: sirve para spamear a terceros
                'email' => "victima$i@example.com",
            ])->getStatusCode();
        }

        $this->assertContains(429, $respuestas, 'El formulario de contacto acepta envíos ilimitados');
        $this->assertLessThanOrEqual(5, Mail::sent(\App\Mail\ConfirmacionFormulario::class)->count());
    }

    public function test_buscadores_tienen_limite()
    {
        $respuestas = [];
        for ($i = 0; $i < 80; $i++) {
            $respuestas[] = $this->getJson('/noticias/buscadorTitulo?busqueda=a')->getStatusCode();
        }

        $this->assertContains(429, $respuestas, 'Los buscadores aceptan pedidos ilimitados');
    }

    /** Recuperar contraseña no debe revelar qué emails están registrados */
    public function test_forgot_password_responde_igual_si_el_email_existe_o_no()
    {
        Notification::fake();
        $user = User::factory()->create();

        $existe = $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email]);
        $existe->assertSessionHasNoErrors()->assertSessionHas('status');
        $mensaje = session('status');

        $this->flushSession();

        // Con un email inexistente hoy devuelve un error distinto: permite averiguar qué usuarios existen
        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'nadie@example.com'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', $mensaje);
    }
}
