<?php

namespace Tests\Feature\Seguridad;

use App\Mail\ConfirmacionFormulario;
use App\Mail\EnvioDeForm;
use App\Models\HogarModel;
use App\Models\InstitucionContacto;
use App\Models\Paciente_Contacto;
use App\Models\ProfesionalesModel;
use App\Models\User;
use App\Services\CloudinaryService;
use Database\Seeders\RoleAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Entradas inesperadas: campos extra, tipos incorrectos, tamaños extremos.
 * Regla general: error de validación, nunca un 500, nunca datos guardados de más.
 */
class EntradasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed(RoleAndPermissionsSeeder::class);
        $this->mock(CloudinaryService::class, function (MockInterface $mock) {
            $mock->shouldReceive('subir')->andReturn(['url' => 'https://res.cloudinary.com/demo/x.jpg', 'public_id' => 'x']);
            $mock->shouldReceive('borrar');
        });
    }

    private function contacto(array $datos)
    {
        return $this->from('/')->post('/contacto', $datos + [
            'opcion' => 'particular',
            'name' => 'Juan Gómez',
            'email' => 'juan@example.com',
        ]);
    }

    /* ======================= FORMULARIO DE CONTACTO ======================= */

    public function test_opcion_desconocida_es_rechazada()
    {
        $this->contacto(['opcion' => 'administrador'])->assertSessionHasErrors('opcion');

        Mail::assertNothingSent();
    }

    public function test_campos_extra_no_se_guardan()
    {
        $this->contacto([
            'id' => 999,
            'created_at' => '2000-01-01 00:00:00',
            'role' => 'admin',
        ])->assertSessionHas('success');

        $paciente = Paciente_Contacto::firstOrFail();
        $this->assertNotSame(999, $paciente->id);
        $this->assertNotSame('2000', $paciente->created_at->format('Y'));
        $this->assertFalse(User::where('email', 'juan@example.com')->exists());
    }

    /** Hoy el asunto del mail al admin sale de $request->all()['asunto']: lo controla quien envía el formulario */
    public function test_el_publico_no_controla_el_asunto_del_mail()
    {
        $this->contacto(['asunto' => 'URGENTE: cambie su contraseña en http://phishing.example'])
            ->assertSessionHas('success');

        Mail::assertSent(EnvioDeForm::class, function (EnvioDeForm $mail) {
            $mail->build();

            return ! str_contains((string) $mail->subject, 'phishing');
        });
    }

    public static function valoresInvalidos(): array
    {
        return [
            'nombre array' => [['name' => ['Juan']], 'name'],
            'email array' => [['email' => ['a@example.com']], 'email'],
            'opcion array' => [['opcion' => ['particular']], 'opcion'],
            'nombre gigante' => [['name' => str_repeat('a', 100_000)], 'name'],
            'email gigante' => [['email' => str_repeat('a', 300).'@example.com'], 'email'],
            'tel con letras' => [['tel' => '341-ABC-1234'], 'tel'],
            'tel exponente' => [['tel' => '1e99'], 'tel'],
            'tel negativo' => [['tel' => '-34155512'], 'tel'],
            'email con salto de línea (inyección de cabeceras)' => [['email' => "juan@example.com\r\nBcc: todos@example.com"], 'email'],
            'email sin dominio' => [['email' => 'juan@'], 'email'],
            'nombre solo espacios' => [['name' => '     '], 'name'],
        ];
    }

    #[DataProvider('valoresInvalidos')]
    public function test_valores_invalidos_dan_error_de_validacion(array $datos, string $campo)
    {
        $r = $this->contacto($datos);

        $this->assertLessThan(500, $r->getStatusCode());
        $r->assertSessionHasErrors($campo);
        $this->assertSame(0, Paciente_Contacto::count());
        Mail::assertNothingSent();
    }

    public function test_nombre_con_byte_nulo_no_se_guarda_tal_cual()
    {
        $r = $this->contacto(['name' => "Juan\0Gómez"]);

        $this->assertLessThan(500, $r->getStatusCode());
        $this->assertFalse(
            Paciente_Contacto::where('nombre', "Juan\0Gómez")->exists(),
            'Se guardó un byte nulo en la base'
        );
    }

    public function test_unicode_y_emojis_validos_se_aceptan()
    {
        $this->contacto(['name' => 'Zoë Ñandú 😊', 'opcion' => 'institucion'])->assertSessionHas('success');

        $this->assertSame('Zoë Ñandú 😊', InstitucionContacto::firstOrFail()->nombre);
    }

    public function test_respuesta_de_error_no_filtra_detalles_internos()
    {
        config(['app.debug' => false]);

        $r = $this->contacto(['name' => ['x' => ['y' => 'z']]]);

        $this->assertLessThan(500, $r->getStatusCode());
        $this->assertStringNotContainsString('SQLSTATE', (string) $r->getContent());
    }

    /* ======================= PANEL ADMIN ======================= */

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    /** storeHogar hoy no valida nada */
    public function test_crear_institucion_sin_datos_da_error_de_validacion()
    {
        $r = $this->actingAs($this->admin())->from('/admin/instituciones/crear')->post('/admin/instituciones', []);

        $this->assertLessThan(500, $r->getStatusCode());
        $r->assertSessionHasErrors(['nombre', 'descripcion']);
        $this->assertSame(0, HogarModel::count());
    }

    public function test_crear_institucion_con_textos_gigantes_da_error_de_validacion()
    {
        $r = $this->actingAs($this->admin())->from('/admin/instituciones/crear')->post('/admin/instituciones', [
            'nombre' => str_repeat('a', 10_000),
            'descripcion' => 'Texto',
            'instagram' => 'hogar', 'facebook' => 'hogar', 'whatsapp' => '3415550000',
            'provincia' => 'Santa Fe', 'localidad' => 'Rosario', 'ciudad' => 'Rosario', 'calleYAltura' => 'Calle 123',
        ]);

        $this->assertLessThan(500, $r->getStatusCode());
        $r->assertSessionHasErrors('nombre');
    }

    public function test_redes_de_institucion_rechazan_urls_javascript()
    {
        $this->actingAs($this->admin())->from('/admin/instituciones/crear')->post('/admin/instituciones', [
            'nombre' => 'Hogar',
            'descripcion' => 'Texto',
            'instagram' => 'javascript:alert(1)',
            'facebook' => 'javascript:alert(1)',
            'whatsapp' => '3415550000',
            'provincia' => 'Santa Fe', 'localidad' => 'Rosario', 'ciudad' => 'Rosario', 'calleYAltura' => 'Calle 123',
        ])->assertSessionHasErrors(['instagram', 'facebook']);
    }

    public function test_profesional_ignora_campos_extra()
    {
        $this->actingAs($this->admin())->post('/admin/profesionales', [
            'id' => 999,
            'nombre' => 'Ana Pérez',
            'especialidad' => 'Psicología',
            'created_at' => '2000-01-01',
            'imagen' => UploadedFile::fake()->image('foto.jpg'),
        ])->assertSessionHasNoErrors();

        $prof = ProfesionalesModel::firstOrFail();
        $this->assertNotSame(999, $prof->id);
        $this->assertNotSame('2000', $prof->created_at->format('Y'));
    }

    /** updateProfesional hoy valida solo 'required', sin 'string' ni 'max' */
    public function test_update_profesional_con_array_no_rompe()
    {
        $prof = ProfesionalesModel::create(['nombre' => 'Ana', 'especialidad' => 'Psicología', 'matricula' => null]);

        $r = $this->actingAs($this->admin())->from('/admin/profesionales')
            ->put("/admin/profesionales/{$prof->id}", ['nombre' => ['x'], 'especialidad' => ['y']]);

        $this->assertLessThan(500, $r->getStatusCode());
        $r->assertSessionHasErrors(['nombre', 'especialidad']);
    }
}
