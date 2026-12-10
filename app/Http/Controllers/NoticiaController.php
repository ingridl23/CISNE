<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use App\Models\NoticiasModel;
use App\Models\CategoriasNews;
use Illuminate\Support\ViewErrorBag;
/**
* @class NoticiaController
* @brief Controlador encargado de la gestión y visualización de noticias.
*
* Este controlador permite:
* - Listar noticias con paginación
* - Visualizar una noticia individual
* - Filtrar noticias por título, categoría y fecha
*
* Incluye soporte para respuestas en formato JSON para búsquedas dinámicas
* (AJAX o consumo desde frontend).
*
* @package App\Http\Controllers
*/
class NoticiaController extends Controller
{

    /**
 * @brief Muestra el listado de noticias con paginación.
 *
 * Obtiene las noticias ordenadas por fecha (más recientes primero),
 * incluyendo sus relaciones:
 * - Imágenes
 * - Categoría
 *
 * También carga todas las categorías disponibles.
 *
 * @return \Illuminate\View\View
 */
    public function index3(){
        $cantidad = 12;
        $categorias = CategoriasNews::all();

        $noticias= NoticiasModel::with('imagenesNoticias','categoria')->latest()->paginate($cantidad);
        return view('layouts.Noticias', compact('noticias','categorias'))
            ->with('i', (request()->input('page', 1) - 1) * $noticias->perPage());
    }


/**
 * @brief Muestra el detalle de una noticia específica.
 *
 * Valida que el ID sea numérico y mayor a cero.
 * Si la noticia existe, retorna la vista con sus datos.
 *
 * Si no existe (o el id no es válido) responde 404.
 *
 * @param string $id ID de la noticia (viene de la URL)
 * @return \Illuminate\View\View
 */

    public function showNoticia(string $id)
    {
        $noticia = ctype_digit($id) ? NoticiasModel::showNoticiasId((int) $id) : null;

        abort_if($noticia === null, 404);

        return view("layouts.NoticiaIndividual", compact('noticia'), [
            'errors' => session()->get('errors') ?: new ViewErrorBag,
        ]);
    }


/**
 * @brief Lee el parámetro "busqueda" como texto.
 *
 * Si llega como array (?busqueda[]=x) o con más de 100 caracteres devuelve null:
 * el buscador responde lista vacía en vez de romper.
 */
private function busqueda(Request $request): ?string
{
    $busqueda = $request->query('busqueda');

    return is_string($busqueda) && $busqueda !== '' && mb_strlen($busqueda) <= 100 ? $busqueda : null;
}

/**
 * @brief Formato común de las noticias que devuelven los buscadores.
 *
 * @param \Illuminate\Database\Eloquent\Builder<NoticiasModel> $query
 */
private function respuestaBuscador($query): \Illuminate\Http\JsonResponse
{
    $noticias = $query->with('categoria', 'imagenesNoticias')
        ->latest()
        ->limit(50)
        ->get()
        ->map(function ($n) {
            return [
                'id' => $n->id,
                'titulo' => $n->titulo,
                'categoria' => $n->categoria->nombre ?? 'Sin categoría',
                'imagen' => $n->imagenesNoticias->url ?? null,
                'created_at' => $n->created_at,
                'updated_at' => $n->updated_at,
            ];
        });

    return response()->json($noticias);
}

/**
 * @brief Filtra noticias por título (búsqueda parcial).
 *
 * % y _ se escapan: se buscan como caracteres literales, no como comodines de LIKE.
 *
 * @param Request $request Contiene el parámetro 'busqueda'
 * @return \Illuminate\Http\JsonResponse
 */
public function filterNoticiasByTittle(Request $request)
{
    $busqueda = $this->busqueda($request);
    if ($busqueda === null) {
        return response()->json([]);
    }

    // '!' como carácter de escape explícito: funciona igual en MySQL y en SQLite (tests)
    $escapada = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $busqueda);

    return $this->respuestaBuscador(
        NoticiasModel::whereRaw("titulo LIKE ? ESCAPE '!'", ['%'.$escapada.'%'])
    );
}

/**
 * @brief Filtra noticias por id de categoría (solo números).
 *
 * @param Request $request Contiene el ID de la categoría
 * @return \Illuminate\Http\JsonResponse
 */
public function filterNoticiasByCategory(Request $request)
{
    $busqueda = $this->busqueda($request);
    if ($busqueda === null || ! ctype_digit($busqueda)) {
        return response()->json([]);
    }

    return $this->respuestaBuscador(
        NoticiasModel::where('categoria_id', (int) $busqueda)
    );
}

/**
 * @brief Filtra noticias por fecha de creación (formato AAAA-MM-DD).
 *
 * @param Request $request Contiene la fecha de búsqueda
 * @return \Illuminate\Http\JsonResponse
 */
public function filterNoticiasByDate(Request $request)
{
    $busqueda = $this->busqueda($request);
    $fecha = $busqueda !== null ? \DateTime::createFromFormat('!Y-m-d', $busqueda) : false;

    if ($fecha === false || $fecha->format('Y-m-d') !== $busqueda) {
        return response()->json([]);
    }

    return $this->respuestaBuscador(
        NoticiasModel::whereDate('created_at', $fecha->format('Y-m-d'))
    );
}
}
