<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Aviso que el admin manda a Telegram. El permiso lo revisa el Gate 'administrar' del grupo de rutas.
 */
class StoreAvisoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Quita los espacios de más al inicio y al final antes de validar
     * (Laravel ya lo hace con TrimStrings, pero no con los saltos de línea del textarea).
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->mensaje)) {
            $this->merge(['mensaje' => trim($this->mensaje)]);
        }
    }

    public function rules(): array
    {
        return [
            // Telegram acepta hasta 4096 caracteres; se deja margen para el encabezado y el nombre
            'mensaje' => ['required', 'string', 'min:3', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'mensaje.required' => 'Escribe el aviso.',
            'mensaje.string' => 'El aviso no es válido.',
            'mensaje.min' => 'El aviso debe tener al menos 3 caracteres.',
            'mensaje.max' => 'El aviso no puede tener más de 2000 caracteres.',
        ];
    }
}
