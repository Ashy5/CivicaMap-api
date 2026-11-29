<?php

namespace App\Http\Requests\Client;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreatePedidoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'productos' => 'required|array|min:1|max:20',
            'productos.*.catalogo_id' => [
                'required', 'integer', 'distinct',
                Rule::exists('servicios', 'id_servicio')->where('estado', true),
            ],
            'productos.*.cantidad' => 'required|integer|min:1|max:100',
            'observaciones' => 'nullable|string|max:1000',
            'payment_method' => ['nullable', Rule::in(['tarjeta', 'paypal', 'transferencia'])],
        ];
    }
}
