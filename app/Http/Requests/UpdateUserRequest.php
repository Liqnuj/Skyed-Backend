<?php

namespace App\Http\Requests;

use App\Support\ReglasUsuario;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** Misma limpieza que el registro: correo en minúsculas, teléfono sin separadores, etc. */
    protected function prepareForValidation(): void
    {
        $user = User::find($this->route('id'));
        $tipoDocumento = $this->input('tipo_documento_u', $user?->tipo_documento_u);
        $this->merge(ReglasUsuario::limpiar($this->all(), $tipoDocumento));
    }

    public function rules(): array
    {
        // El id del usuario que se está editando viene en la URL
        // (/users/{id}), lo usamos para que las reglas "unique"
        // no rechacen al propio usuario por sus propios datos.
        $id = $this->route('id');
        $tipoDocumento = $this->input('tipo_documento_u', User::find($id)?->tipo_documento_u);

        return [
            'tipo_documento_u' => 'sometimes|string|max:30',
            'documento_u' => [
                'sometimes',
                'required',
                'string',
                'max:12',
                'regex:' . ReglasUsuario::patronDocumento($tipoDocumento),
                'unique:usuario,documento_u,' . $id . ',id_u',
            ],
            'nombre_u' => ['sometimes', 'string', 'max:50', 'regex:' . ReglasUsuario::NOMBRE],
            'apellido_u' => ['sometimes', 'string', 'max:50', 'regex:' . ReglasUsuario::NOMBRE],
            // 'N/A' es el valor con el que se guarda al registrarse sin RH.
            'rh_u' => ['sometimes', 'string', Rule::in(array_merge(ReglasUsuario::RH, ['N/A']))],
            'telefono_u' => 'sometimes|digits_between:7,15|unique:usuario,telefono_u,' . $id . ',id_u',
            'correo_u' => ['sometimes', 'email', 'max:80', ReglasUsuario::correoUnico((int) $id)],
            'contrasena_u' => ['sometimes', 'string', 'min:8', 'max:72', 'regex:/[a-z]/', 'regex:/[A-Z]/', 'regex:/[0-9]/'],
            'fecha_nacimiento_u' => [
                'nullable', 'date',
                'before_or_equal:' . now()->subYears(10)->toDateString(),
                'after_or_equal:' . now()->subYears(100)->toDateString(),
            ],
            'estado_u' => 'sometimes|in:activo,inactivo',
            
        ];
    }
}
