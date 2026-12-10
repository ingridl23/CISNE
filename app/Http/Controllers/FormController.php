<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use App\Mail\EnvioDeForm;
use App\Models\InstitucionContacto;
use App\Models\Paciente_Contacto;
use App\Models\ProfesionalEnvioCV;
use App\Http\Requests\ValidacionFormularioContacto;
use App\Mail\ConfirmacionFormulario;
use Illuminate\Support\Facades\Storage;

/**
 * @class FormController
 * @brief Controlador encargado del manejo del formulario de contacto.
 *
 * Gestiona el envío de formularios desde la web, contemplando
 * distintos tipos de usuarios:
 *
 * - Profesionales (envío de CV)
 * - Pacientes/particulares
 * - Instituciones
 *
 * Funcionalidades principales:
 * - Validación de datos del formulario
 * - Almacenamiento en base de datos según el tipo
 * - Subida de archivos (CV)
 * - Envío de correos (notificación + confirmación)
 *
 * @package App\Http\Controllers
 */
class FormController extends Controller
{

    /**
 * @brief Procesa y envía el formulario de contacto.
 *
 * Este método maneja distintos tipos de formularios según el campo "opcion":
 *
 * - profesional:
 *   - Valida y almacena el CV
 *   - Guarda los datos en la tabla ProfesionalEnvioCV
 *
 * - particular:
 *   - Guarda los datos en la tabla Paciente_contacto
 *
 * - institucion:
 *   - Guarda los datos en la tabla InstitucionContacto
 *
 * Funcionalidades adicionales:
 * - Protección contra bots mediante campo oculto (honeypot)
 * - Envío de correo al administrador
 * - Envío de correo de confirmación al usuario
 *
 * @param ValidacionFormularioContacto $request Datos validados del formulario
 *
 * @return \Illuminate\Http\RedirectResponse
 *
 * @throws \Exception En caso de error en envío de correo o almacenamiento
 */

    function enviar(ValidacionFormularioContacto $request){

        if ($request->filled('oculto')) {
            return back()->with("error", "Formulario rechazado")->withInput();
        }

        $cvPath = null;

        try {
            // Solo los campos validados: nada de lo que el público agregue (p. ej. 'asunto') llega al mail
            $data = $request->safe()->only(['opcion', 'name', 'email', 'tel']);
            $registro = [
                'nombre' => $data['name'],
                'email' => $data['email'],
                'telefono' => $data['tel'] ?? null,
            ];

            if ($data['opcion'] === 'profesional') {
                if (! $request->hasFile('cv') || ! $request->file('cv')->isValid()) {
                    return back()->withErrors(['cv' => 'Archivo de currículum inválido'])->withInput();
                }

                // Disco privado (storage/app/private): el CV nunca queda accesible por URL
                $cvPath = $request->file('cv')->store('cvs', 'local');

                ProfesionalEnvioCV::create($registro + ['cv_path' => $cvPath]);

                $data['cv'] = $request->file('cv');
            } elseif ($data['opcion'] === 'particular') {
                Paciente_Contacto::create($registro);
            } else { // institucion (la validación solo admite estas tres opciones)
                InstitucionContacto::create($registro);
            }

            // Aviso al equipo y confirmación automática al usuario
            Mail::to(config('seguridad.mail_contacto'))->send(new EnvioDeForm($data));
            Mail::to($data['email'])->send(new ConfirmacionFormulario($data));

            return back()->with('success', 'Enviado correctamente,en la brevedad el equipo Cisne se pondra en contacto.');
        } catch (\Exception $e) {
            Log::error('Error al enviar el formulario: ' . $e->getMessage());
            return back()->with('error', 'Ocurrió un error al enviar el formulario.');
        } finally {
            // El CV va como adjunto en el mail: la copia local se borra siempre, haya salido bien o no
            if ($cvPath) {
                Storage::disk('local')->delete($cvPath);
            }
        }
    }


}
