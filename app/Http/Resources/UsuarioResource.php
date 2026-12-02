<?php

namespace App\Http\Resources;

use App\Services\CloudinaryService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UsuarioResource extends JsonResource
{
    // Solo se exponen campos seguros: nunca password ni campos internos.
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id_usuario,
            'nombre'         => $this->nombre,
            'correo'         => $this->correo,
            'fecha_registro' => $this->fecha_registro?->toIso8601String(),
            'avatar_url'     => $this->avatar_url,
            'avatar_thumb'   => CloudinaryService::transform($this->avatar_url, 'c_fill,g_face,w_160,h_160,q_auto,f_auto'),
            'con_google'     => $this->google_id !== null,
            'roles'          => $this->whenLoaded('roles', fn () => $this->roles->pluck('nombre')),
        ];
    }
}
