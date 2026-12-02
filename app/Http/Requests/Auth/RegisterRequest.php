<?php

namespace App\Http\Requests\Auth;

use App\Rules\CaptchaValido;
use App\Support\ReglasUsuario;
use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normaliza correo, nombres, teléfono y documento antes de validar.
     */
    protected function prepareForValidation(): void
    {
        $this->merge(ReglasUsuario::limpiar($this->only([
            'nombre_u', 'apellido_u', 'telefono_u', 'tipo_documento_u', 'documento_u', 'correo_u',
        ])));
    }

    public function rules(): array
    {
        return [
            'tipo_documento_u' => 'required|string|max:30',
            'documento_u' => [
                'required',
                'string',
                'max:12',
                'regex:' . ReglasUsuario::patronDocumento($this->input('tipo_documento_u')),
                'unique:usuario,documento_u',
            ],
            'nombre_u' => ['required', 'string', 'max:50', 'regex:' . ReglasUsuario::NOMBRE],
            'apellido_u' => ['required', 'string', 'max:50', 'regex:' . ReglasUsuario::NOMBRE],
            'telefono_u' => 'required|digits_between:7,15|unique:usuario,telefono_u',
            'correo_u' => ['required', 'email', 'max:80', ReglasUsuario::correoUnico()],
            'contrasena_u' => ReglasUsuario::contrasena(),
            'fecha_nacimiento_u' => 'required|date|after:1900-01-01|before_or_equal:' . ReglasUsuario::fechaMaximaNacimiento(),
            'contexto' => 'sometimes|string|in:deportivo,social',
                            'acepta_terminos'   => 'required|accepted',
                'acepta_privacidad' => 'required|accepted',
            // Verificación "No soy un robot": la imagen (captcha_id) y lo que
            // escribió la persona (captcha). Ver App\Support\GeneradorCaptcha.
            // Un administrador con sesión que crea la cuenta desde su panel no
            // resuelve captcha (antes la creación desde el panel fallaba por eso).
            'captcha_id' => $this->pideCaptcha() ? ['required', 'string', 'max:64'] : ['nullable'],
            'captcha' => $this->pideCaptcha()
                ? ['required', 'string', 'max:20', new CaptchaValido()]
                : ['nullable'],


        ];
    }

    /**
     * El captcha se pide en el registro público. Si quien llama es un
     * administrador con sesión (crea la cuenta desde el panel de Usuarios),
     * no se pide: ya está identificado y no es un robot.
     */
    private function pideCaptcha(): bool
    {
        if (!config('services.captcha.enabled')) {
            return false;
        }

        $quien = auth('sanctum')->user();

        return !($quien instanceof \App\Models\User && $quien->esAdministrador());
    }

    public function messages(): array
    {
        return ReglasUsuario::mensajes() + [
            'acepta_terminos.accepted'   => 'Debes aceptar los términos y condiciones.',
            'acepta_terminos.required'   => 'Debes aceptar los términos y condiciones.',
            'acepta_privacidad.accepted' => 'Debes aceptar la política de privacidad.',
            'acepta_privacidad.required' => 'Debes aceptar la política de privacidad.',
            'captcha.required' => 'Escribe los caracteres de la imagen para confirmar que no eres un robot.',
            'captcha_id.required' => 'Carga la imagen de verificación e inténtalo de nuevo.',
            
        ];
    }
}
