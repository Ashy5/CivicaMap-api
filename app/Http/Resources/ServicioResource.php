<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ServicioResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $especificaciones = $this->especificaciones;

        return [
            'id'          => $this->id_servicio,
            'nombre'      => $this->nombre,
            'descripcion' => $this->descripcion,
            'tipo'        => $this->tipo,
            'categoria'   => $this->tipo,
            'resumen'     => $this->descripcion,
            'costo'       => (float) $this->costo,
            'estado'      => (bool) $this->estado,
            'disponible'  => (bool) $this->estado,
            'imagen_url'  => $this->publicImageUrl($this->imagen_principal),
            'galeria'     => collect($this->galeria ?? [])
                ->filter(fn ($path) => is_string($path) && trim($path) !== '')
                ->map(fn (string $path) => $this->publicImageUrl($path))
                ->values(),
            'especificaciones' => $especificaciones ?: [
                'tipo' => $this->tipo,
                'costo' => (float) $this->costo,
                'estado' => $this->estado ? 'Disponible' : 'No disponible',
            ],
        ];
    }

    private function publicImageUrl(?string $path): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }

        if (filter_var($path, FILTER_VALIDATE_URL)) {
            return $path;
        }

        $relativePath = preg_replace('#^storage/#i', '', ltrim($path, '/'));

        return asset('storage/' . $relativePath);
    }
}
