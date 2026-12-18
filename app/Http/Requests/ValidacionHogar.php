<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validación de instituciones (hogares) al crear (POST) y editar (PUT).
 */
class ValidacionHogar extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Usuario de la red ("hogarsanjose") o la URL completa que guarda el sistema
     * ("https://instagram.com/hogarsanjose"). Así no entra "javascript:..." ni otros dominios.
     */
    private function red(string $dominio): string
    {
        $dominio = preg_quote($dominio, '/');

        return 'regex:/^(https:\/\/(www\.)?'.$dominio.'\/)?[A-Za-z0-9._-]{1,100}\/?$/';
    }

    public function rules(): array
    {
        // Al editar, Facebook e Instagram siguen siendo obligatorios (como antes)
        $redObligatoria = $this->isMethod('put') ? 'required' : 'nullable';

        return [
            'nombre' => 'bail|required|string|min:3|max:255',
            'descripcion' => 'bail|required|string|max:5000',
            'facebook' => [$redObligatoria, 'string', 'max:150', $this->red('facebook.com')],
            'instagram' => [$redObligatoria, 'string', 'max:150', $this->red('instagram.com')],
            'whatsapp' => ['required', 'string', 'regex:/^\d{8,15}$/'],
            'provincia' => 'required|string|max:100',
            'localidad' => 'required|string|max:100',
            'ciudad' => 'required|string|max:100',
            'calleYAltura' => 'required|string|max:255',
            'imagen' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:2048',
        ];
    }

    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre es obligatorio.',
            'nombre.min' => 'El nombre debe tener al menos 3 caracteres.',
            'nombre.max' => 'El nombre no debe superar los 255 caracteres.',
            'descripcion.required' => 'La descripción es obligatoria.',
            'descripcion.max' => 'La descripción no debe superar los 5000 caracteres.',

            'facebook.required' => 'El usuario de Facebook es obligatorio.',
            'facebook.regex' => 'Ingresá solo el usuario de Facebook (letras, números, puntos o guiones).',
            'instagram.required' => 'El usuario de Instagram es obligatorio.',
            'instagram.regex' => 'Ingresá solo el usuario de Instagram (letras, números, puntos o guiones).',

            'whatsapp.required' => 'El número de WhatsApp es obligatorio.',
            'whatsapp.regex' => 'El WhatsApp debe tener entre 8 y 15 números, sin espacios ni signos.',

            'provincia.required' => 'La provincia es obligatoria.',
            'localidad.required' => 'La localidad es obligatoria.',
            'ciudad.required' => 'La ciudad es obligatoria.',
            'calleYAltura.required' => 'La calle y altura son obligatorias.',

            'imagen.image' => 'El archivo debe ser una imagen.',
            'imagen.mimes' => 'La imagen debe ser jpeg, jpg, png o webp.',
            'imagen.max' => 'La imagen no debe superar los 2 MB.',
        ];
    }
}
