<?php

use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\NoticiaController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\ProfesionalController;
use App\Http\Controllers\FormController;
use App\Http\Controllers\AdminController;
use Illuminate\Support\Facades\Password;

/* ==========================
   RUTAS DEL SITIO PÚBLICO
   ========================== */

Route::get('/', [HomeController::class, 'index'])->name('home');


Route::middleware('throttle:buscador')->group(function () {
    Route::get('/noticias/buscadorTitulo', [NoticiaController::class, 'filterNoticiasByTittle']);
    Route::get('/noticias/buscadorCategoria', [NoticiaController::class, 'filterNoticiasByCategory']);
    Route::get('/noticias/buscadorFecha', [NoticiaController::class, 'filterNoticiasByDate']);
});
Route::get('/novedades', [NoticiaController::class, 'index3'])->name('novedades');


Route::get("/noticias/{id}", [NoticiaController::class, "showNoticia"]);



/* ==========================
   FORMULARIO DE CONTACTO
   ========================== */

Route::post('/contacto', [FormController::class, 'enviar'])->middleware('throttle:contacto')->name('enviar');

/* ==========================
   LOGIN
   ========================== */

// throttle:login = 5 intentos por minuto por email + IP (definido en FortifyServiceProvider)
Route::post('/login',  [LoginController::class, 'login'])->middleware('throttle:login')->name("login.store");
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');



/* ==========================
   PANEL ADMIN (solo admin)
   ========================== */
// Verificación en dos pasos: queda fuera del middleware 2fa para poder configurarla.
// password.confirm: hay que haber escrito la contraseña en las últimas 3 horas.
Route::get('/admin/seguridad', \App\Http\Controllers\SeguridadController::class)
    ->middleware(['auth', 'role:admin', 'password.confirm'])
    ->name('admin.seguridad');

// RUTAS DEL PANEL ADMIN (2fa: sin verificación en dos pasos activa lleva a /admin/seguridad)
Route::middleware(['auth', 'role:admin', '2fa'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {

        // PANEL
        Route::get('/panel', [AdminController::class, 'adminPanel'])->name('panel');
    // Endpoint de estadísticas (AJAX)
    Route::get('/panel/estadisticas', [AdminController::class, 'estadisticasPanel'])
        ->name('panel.estadisticas');
    // Qué IP ve el sitio (para configurar TRUSTED_PROXIES)
    Route::get('/diagnostico-ip', \App\Http\Controllers\DiagnosticoIpController::class)
        ->name('diagnostico-ip');
        //DESCARGAR EXCEL
Route::get('/panel/descargas', [AdminController::class, 'descargarContactos'])
     ->name('panel.descargas');

    // PROFESIONALES
    Route::get('/profesionales', [AdminController::class, 'profesionales'])->name('profesionales');
    Route::get('/profesionales/crear', [ProfesionalController::class, 'create'])->name('profesionales.create');
    Route::post('/profesionales', [AdminController::class, 'store'])->name('profesionales.store');

Route::get('/profesionales/{profesional}/editar',
    [AdminController::class, 'showFormEditarProfesional']
)->name('profesionales.edit');
    Route::put('/profesionales/{id}', [AdminController::class, 'updateProfesional'])->name('profesionales.update');

   Route::post('/profesionales/{id}/imagen', [AdminController::class, 'editarImagenProfesional'])->name('profesionales.editarImagen');
    Route::delete('/profesionales/{id}', [AdminController::class, 'eliminarProfesional'])->name('profesionales.destroy');


    //INSTITUCIONES

    Route::get('/instituciones', [AdminController::class, 'instituciones'])->name('instituciones');
    Route::get('/instituciones/crear', [AdminController::class,'createHogar'])->name('instituciones.create');

    Route::get('/instituciones/{id}/editar', [AdminController::class, 'editShowHogar'])->name('instituciones.edit');
    Route::post('/instituciones', [AdminController::class, 'storeHogar'])->name('instituciones.storeHogar');
    Route::put('/instituciones/{id}', [AdminController::class, 'updateHogar'])->name('instituciones.update');

   // Route::post('/instituciones/{id}/imagen', [InstitucionController::class, 'editarImagenProfesional'])->name('profesionales.editarImagen');
    Route::delete('/instituciones/{id}', [AdminController::class, 'eliminarHogar'])->name('instituciones.destroy');


    // NOTICIAS
    Route::get('/noticias', [AdminController::class, 'noticias'])->name('noticias');
    Route::get('/noticias/crear', [AdminController::class, 'showFormCreateNoticia'])->name('noticias.create');
    Route::post('/noticias', [AdminController::class, 'storeNoticia'])->name('noticias.storeNoticia');

    Route::get('/noticias/{id}/editar', [AdminController::class, 'showFormEditNoticia'])->name('noticias.edit');
    Route::post('/noticias/{id}/imagen', [AdminController::class, 'editarImagenNoticia'])->name('noticias.editarImagen');
    Route::put('/noticias/{id}', [AdminController::class, 'editNoticia'])->name('noticias.update');
    Route::delete('/noticias/{id}', [AdminController::class, 'deleteNoticia'])->name('noticias.destroy');
    });



Route::get('/forgot-password', function () {
    return view('auth.forgot-password');
})->middleware('guest')->name('password.request');

Route::post('/forgot-password', function (Illuminate\Http\Request $request) {
    $request->validate(['email' => 'required|email|max:255']);

    Password::sendResetLink($request->only('email'));

    // Misma respuesta exista o no el email: así no se puede averiguar quién está registrado
    return back()->with('status', 'Si el email está registrado, te enviamos un enlace para restablecer la contraseña.');
})->middleware(['guest', 'throttle:password-reset'])->name('password.email');
/*
Route::get('/testmail', function () {
    Mail::raw('Correo de prueba desde Laravel', function ($message) {
        $message->to('cisneconsultorios@gmail.com')
                ->subject('Test correo CISNE');
    });

    return "Correo enviado";
});*/