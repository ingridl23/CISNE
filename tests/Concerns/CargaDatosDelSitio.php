<?php

namespace Tests\Concerns;

use App\Models\CategoriasNews;
use App\Models\DireccionHogarModel;
use App\Models\HogarModel;
use App\Models\ImagesHogarModel;
use App\Models\ImagesNoticiasModel;
use App\Models\ImagesProfesionalesModel;
use App\Models\NoticiasModel;
use App\Models\ProfesionalesModel;
use App\Models\RedesHogarModel;
use App\Models\User;
use Database\Seeders\CategoriaNewsSeeder;
use Database\Seeders\RoleAndPermissionsSeeder;

/**
 * Carga datos parecidos a los reales (noticias, profesionales e instituciones,
 * con y sin imagen) para los tests de renderizado y de performance.
 */
trait CargaDatosDelSitio
{
    protected function cargarCategorias(): void
    {
        if (CategoriasNews::count() === 0) {
            $this->seed(CategoriaNewsSeeder::class);
        }
    }

    protected function crearAdmin(): User
    {
        $this->seed(RoleAndPermissionsSeeder::class);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    protected function crearNoticia(bool $conImagen = true, string $titulo = 'Jornada de salud mental'): NoticiasModel
    {
        $this->cargarCategorias();

        $noticia = NoticiasModel::create([
            'titulo' => $titulo,
            'descripcion' => "Primera línea de la descripción.\nSegunda línea con acentos: áéíóú ñ ¿? ¡!",
            'categoria_id' => CategoriasNews::inRandomOrder()->value('id'),
        ]);

        if ($conImagen) {
            ImagesNoticiasModel::create([
                'noticia_id' => $noticia->id,
                'url' => "https://res.cloudinary.com/demo/noticias/n{$noticia->id}.jpg",
                'public_id' => "noticias/n{$noticia->id}",
            ]);
        }

        return $noticia;
    }

    protected function crearProfesional(bool $conImagen = true, ?string $matricula = 'MP12345'): ProfesionalesModel
    {
        $profesional = ProfesionalesModel::create([
            'nombre' => 'Lucía Fernández',
            'especialidad' => 'Psicología',
            'matricula' => $matricula ?? '',
        ]);

        if ($conImagen) {
            ImagesProfesionalesModel::create([
                'profesional_id' => $profesional->id,
                'url' => "https://res.cloudinary.com/demo/profesionales/p{$profesional->id}.jpg",
                'public_id' => "profesionales/p{$profesional->id}",
            ]);
        }

        return $profesional;
    }

    protected function crearHogar(bool $conImagen = true): HogarModel
    {
        $redes = RedesHogarModel::create([
            'facebook' => 'hogar.ejemplo',
            'instagram' => 'hogar_ejemplo',
            'whatsapp' => 5493511234567,
        ]);

        $direccion = DireccionHogarModel::create([
            'provincia' => 'Córdoba',
            'localidad' => 'Capital',
            'ciudad' => 'Córdoba',
            'calleYAltura' => 'Av. Colón 1234',
        ]);

        $hogar = HogarModel::create([
            'nombre' => 'Hogar San José',
            'descripcion' => 'Residencia para adultos mayores.',
            'redes_id' => $redes->id,
            'direccion_id' => $direccion->id,
        ]);

        if ($conImagen) {
            ImagesHogarModel::create([
                'hogar_id' => $hogar->id,
                'url' => "https://res.cloudinary.com/demo/hogares/h{$hogar->id}.jpg",
                'public_id' => "hogares/h{$hogar->id}",
            ]);
        }

        return $hogar;
    }

    /** Carga $n registros de cada tipo; uno de cada tres sin imagen. */
    protected function cargarSitio(int $n): void
    {
        for ($i = 1; $i <= $n; $i++) {
            $conImagen = $i % 3 !== 0;
            $this->crearNoticia($conImagen, "Noticia número {$i}");
            $this->crearProfesional($conImagen);
            $this->crearHogar($conImagen);
        }
    }
}
