<?php

namespace App\Http\Requests\Client;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncGuestDataRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'favoritos' => 'sometimes|array|max:50',
            'favoritos.*.id' => [
                'required', 'integer', 'distinct',
                Rule::exists('servicios', 'id_servicio')->where('estado', true),
            ],
            'apartados' => 'sometimes|array|max:50',
            'apartados.*.id' => [
                'required', 'integer', 'distinct',
                Rule::exists('servicios', 'id_servicio')->where('estado', true),
            ],
            'apartados.*.cantidad' => 'required|integer|min:1|max:100',
            'apartados.*.fecha_limite' => 'nullable|date|after:now',
            'apartados.*.observaciones' => 'nullable|string|max:1000',
        ];
    }
}
