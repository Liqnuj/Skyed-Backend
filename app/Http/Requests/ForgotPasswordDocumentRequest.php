<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Support\ReglasUsuario;

class ForgotPasswordDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(ReglasUsuario::limpiar($this->only([
            'tipo_documento_u', 'documento_u',
        ])));
    }

    public function rules(): array
    {
        return [
            'tipo_documento_u' => 'required|string',
            'documento_u' => [
                'required',
                'string',
                'max:12',
                'regex:' . ReglasUsuario::patronDocumento($this->input('tipo_documento_u')),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'tipo_documento_u.required' => 'El tipo de documento es obligatorio.',
            'documento_u.required' => 'El número de documento es obligatorio.',
            'documento_u.regex' => 'El documento no tiene un formato válido para el tipo seleccionado.',
        ];
    }
}