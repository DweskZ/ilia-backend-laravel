<?php

namespace App\Http\Requests\LuisFigueroa;

use Illuminate\Foundation\Http\FormRequest;

/** IS-803 · Tema 3.4 · Luis Figueroa: validation for POST /api/solicitudes. */
class StoreSolicitudRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'asunto' => ['required', 'string', 'min:5', 'max:150'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'asunto.required' => 'El asunto es obligatorio.',
            'asunto.string' => 'El asunto debe ser texto.',
            'asunto.min' => 'El asunto debe tener al menos :min caracteres.',
            'asunto.max' => 'El asunto no puede superar los :max caracteres.',
            'descripcion.string' => 'La descripción debe ser texto.',
            'descripcion.max' => 'La descripción no puede superar los :max caracteres.',
        ];
    }
}
