<?php

namespace App\Http\Requests\Client;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateApartadoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'catalogo_id' => [
                'required', 'integer',
                Rule::exists('servicios', 'id_servicio')->where('estado', true),
            ],
            'cantidad' => 'required|integer|min:1|max:100',
            'fecha_limite' => 'nullable|date|after:now',
            'observaciones' => 'nullable|string|max:1000',
        ];
    }
}
