<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;

class LoginController extends Controller
{
    /**
     * Maneja el intento de login del usuario
     */
    public function login(Request $request)
    {
        // Validar los datos del formulario
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ], [
            'email.required' => 'El email es obligatorio',
            'email.email' => 'Debe ser un email válido',
            'password.required' => 'La contraseña es obligatoria',
        ]);

        $guard = Auth::guard('web');
        $provider = $guard->getProvider();
        $user = $provider->retrieveByCredentials($credentials);

        if (! $user || ! $provider->validateCredentials($user, $credentials)) {
            // Mismo evento que Auth::attempt: lo registra RegistrarAccesos
            event(new Failed('web', $user, $credentials));

            return back()->withErrors([
                'email' => 'Las credenciales no coinciden con nuestros registros.',
            ])->withInput($request->only('email'));
        }

        $provider->rehashPasswordIfRequired($user, $credentials);

        // Con el 2FA activo, la contraseña sola no alcanza: se guarda quién es y se pide
        // el código en /two-factor-challenge (lo verifica Fortify y recién ahí inicia sesión).
        if ($user instanceof User && $user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->put([
                'login.id' => $user->getKey(),
                'login.remember' => $request->boolean('remember'),
            ]);

            event(new TwoFactorAuthenticationChallenged($user));

            return redirect()->route('two-factor.login');
        }

        $guard->login($user, $request->boolean('remember'));

        // Regenerar la sesión para prevenir session fixation
        $request->session()->regenerate();

        // Acaba de escribir la contraseña: no se la vuelve a pedir enseguida para activar el 2FA
        $request->session()->passwordConfirmed();

        return redirect()->intended('/admin/panel')->with('success', '¡Bienvenido de nuevo!');
    }

    /**
     * Cierra la sesión del usuario
     */
    public function logout(Request $request)
    {
        Auth::logout();

        // Invalidar la sesión actual
        $request->session()->invalidate();

        // Regenerar el token CSRF
        $request->session()->regenerateToken();

        // Redirigir al home con mensaje
        return redirect('/')->with('success', 'Sesión cerrada correctamente');
    }

    /**
     * Muestra el formulario de login
     */
    public function showLoginForm()
    {
        // Si ya está autenticado, redirigir al panel
        if (Auth::check()) {
            return redirect('/admin/panel');
        }

        return view('layouts.templateHome'); // o la vista que uses para el modal
    }
}
