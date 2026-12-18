<?php

namespace Tests\Feature\Seguridad;

use App\Models\CategoriasNews;
use App\Models\HogarModel;
use App\Models\NoticiasModel;
use App\Models\ProfesionalEnvioCV;
use App\Models\ProfesionalesModel;
use App\Models\User;
use App\Services\CloudinaryService;
use Database\Seeders\CategoriaNewsSeeder;
use Database\Seeders\RoleAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Archivos subidos: CV del formulario público e imágenes del panel.
 *
 * El "archivo PHP" de prueba es inofensivo (solo imprime un texto): alcanza para
 * verificar que se rechaza, y no dispara el antivirus como haría una webshell real.
 */
class UploadTest extends TestCase
{
    use RefreshDatabase;

    private const PHP = '<?php echo "archivo de prueba"; ?>';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('public');
        Storage::fake('local');
        $this->seed([CategoriaNewsSeeder::class, RoleAndPermissionsSeeder::class]);

        // Ninguna imagen tiene que llegar a Cloudinary en estos tests
        $this->mock(CloudinaryService::class, function (MockInterface $mock) {
            $mock->shouldReceive('subir')->andReturn(['url' => 'https://res.cloudinary.com/demo/x.jpg', 'public_id' => 'x']);
            $mock->shouldReceive('borrar');
        });
    }

    /**
     * Archivo real en disco (no UploadedFile::fake()): el fake deduce el tipo por el
     * nombre, en cambio un archivo real se valida por su contenido, como en producción.
     */
    private static function real(string $nombre, string $contenido): UploadedFile
    {
        $ruta = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($ruta, $contenido);

        return new UploadedFile($ruta, $nombre, null, null, true);
    }

    public static function cvsMaliciosos(): array
    {
        return [
            'php renombrado a pdf' => [fn () => self::real('cv.pdf', self::PHP)],
            'doble extensión' => [fn () => self::real('cv.pdf.php', "%PDF-1.4\n".self::PHP)],
            'extensión php' => [fn () => UploadedFile::fake()->create('cv.php', 10, 'application/pdf')],
            'html' => [fn () => self::real('cv.html', '<script>alert(1)</script>')],
            'svg' => [fn () => self::real('cv.svg', '<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>')],
            'más de 2 MB' => [fn () => UploadedFile::fake()->create('cv.pdf', 3000, 'application/pdf')],
            'vacío' => [fn () => self::real('cv.pdf', '')],
        ];
    }

    #[DataProvider('cvsMaliciosos')]
    public function test_cv_malicioso_es_rechazado(\Closure $archivo)
    {
        $this->from('/')->post('/contacto', [
            'opcion' => 'profesional',
            'name' => 'Ana Pérez',
            'email' => 'ana@example.com',
            'cv' => $archivo(),
        ])->assertSessionHasErrors('cv');

        $this->assertSame(0, ProfesionalEnvioCV::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
        Mail::assertNothingSent();
    }

    public function test_cv_no_queda_en_el_disco_publico_si_falla_el_mail()
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP caído'));

        $this->from('/')->post('/contacto', [
            'opcion' => 'profesional',
            'name' => 'Ana Pérez',
            'email' => 'ana@example.com',
            'cv' => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'),
        ])->assertSessionHas('error');

        $this->assertSame([], Storage::disk('public')->allFiles(), 'El CV quedó accesible en storage/app/public');
    }

    /* ======================= IMÁGENES DEL PANEL ======================= */

    public static function imagenesMaliciosas(): array
    {
        return [
            'svg con script' => [fn () => self::real('foto.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')],
            // (sin código PHP adentro: Windows Defender bloquea los GIF+PHP y el test fallaría por permisos)
            'gif falso disfrazado de jpg' => [fn () => self::real('foto.jpg', 'GIF89a esto no es una imagen')],
            'php renombrado' => [fn () => self::real('foto.png', self::PHP)],
            'pdf' => [fn () => UploadedFile::fake()->create('foto.pdf', 10, 'application/pdf')],
            'más de 2 MB' => [fn () => UploadedFile::fake()->image('foto.jpg')->size(3000)],
        ];
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    #[DataProvider('imagenesMaliciosas')]
    public function test_profesional_rechaza_imagen_maliciosa(\Closure $archivo)
    {
        $this->actingAs($this->admin())->from('/admin/profesionales/crear')->post('/admin/profesionales', [
            'nombre' => 'Ana Pérez',
            'especialidad' => 'Psicología',
            'imagen' => $archivo(),
        ])->assertSessionHasErrors('imagen');

        $this->assertSame(0, ProfesionalesModel::count());
    }

    #[DataProvider('imagenesMaliciosas')]
    public function test_noticia_rechaza_imagen_maliciosa(\Closure $archivo)
    {
        $this->actingAs($this->admin())->from('/admin/noticias/crear')->post('/admin/noticias', [
            'titulo' => 'Noticia',
            'descripcion' => 'Texto',
            'categoria' => CategoriasNews::firstOrFail()->id,
            'imagen' => $archivo(),
        ])->assertSessionHasErrors('imagen');

        $this->assertSame(0, NoticiasModel::count());
    }

    #[DataProvider('imagenesMaliciosas')]
    public function test_institucion_rechaza_imagen_maliciosa(\Closure $archivo)
    {
        $this->actingAs($this->admin())->from('/admin/instituciones/crear')->post('/admin/instituciones', [
            'nombre' => 'Hogar',
            'descripcion' => 'Texto',
            'instagram' => 'hogar', 'facebook' => 'hogar', 'whatsapp' => '3415550000',
            'provincia' => 'Santa Fe', 'localidad' => 'Rosario', 'ciudad' => 'Rosario', 'calleYAltura' => 'Calle 123',
            'imagen' => $archivo(),
        ])->assertSessionHasErrors('imagen');

        $this->assertSame(0, HogarModel::count());
    }
}
