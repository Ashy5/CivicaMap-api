<?php

namespace App\Http\Requests\Client;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateReservacionRequest extends FormRequest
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
            'fecha' => 'required|date_format:Y-m-d',
            'hora' => 'required|date_format:H:i',
            'observaciones' => 'nullable|string|max:1000',
        ];
    }
}
