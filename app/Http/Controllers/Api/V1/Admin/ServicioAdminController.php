<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ServicioResource;
use App\Http\Traits\ApiResponse;
use App\Models\Servicio;
use App\Services\CloudinaryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Throwable;

class ServicioAdminController extends Controller
{
    use ApiResponse;

    public function index()
    {
        try {
            $servicios = Servicio::orderBy('tipo')->orderBy('nombre')->get();

            return $this->success(
                'Servicios del catálogo consultados correctamente.',
                ServicioResource::collection($servicios)->resolve()
            );
        } catch (Throwable $e) {
            return $this->serverError($e, 'admin.servicios.index');
        }
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nombre' => 'required|string|max:120',
            'descripcion' => 'nullable|string|max:5000',
            'tipo' => 'required|string|max:80',
            'costo' => 'required|numeric|min:0|max:99999999.99',
            'estado' => 'required|boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        try {
            $servicio = Servicio::create($validator->validated());

            return $this->success(
                'Servicio agregado al catálogo correctamente.',
                (new ServicioResource($servicio))->resolve(),
                201
            );
        } catch (Throwable $e) {
            return $this->serverError($e, 'admin.servicios.store');
        }
    }

    public function update(Request $request, $id)
    {
        if ($invalido = $this->idInvalido($id)) {
            return $invalido;
        }

        $servicio = Servicio::find($id);
        if (! $servicio) {
            return $this->notFound('El servicio solicitado no existe.');
        }

        $validator = Validator::make($request->all(), [
            'nombre' => 'sometimes|required|string|max:120',
            'descripcion' => 'sometimes|nullable|string|max:5000',
            'tipo' => 'sometimes|required|string|max:80',
            'costo' => 'sometimes|required|numeric|min:0|max:99999999.99',
            'estado' => 'sometimes|required|boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        try {
            $servicio->update($validator->validated());

            return $this->success(
                'Servicio actualizado correctamente.',
                (new ServicioResource($servicio->fresh()))->resolve()
            );
        } catch (Throwable $e) {
            return $this->serverError($e, 'admin.servicios.update');
        }
    }

    // POST /api/v1/admin/servicios/{id}/imagen  (multipart/form-data: imagen)
    public function imagen(Request $request, CloudinaryService $cloudinary, $id)
    {
        if ($invalido = $this->idInvalido($id)) {
            return $invalido;
        }

        $servicio = Servicio::find($id);
        if (! $servicio) {
            return $this->notFound('El servicio solicitado no existe.');
        }

        $validator = Validator::make($request->all(), [
            'imagen' => 'required|file|image|mimes:jpg,jpeg,png,webp|max:4096',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        if (! CloudinaryService::configured()) {
            return $this->error('El almacenamiento de imágenes (Cloudinary) no está configurado.', 503);
        }

        try {
            $subida = $cloudinary->upload($request->file('imagen'), 'civicamap/servicios');
            $servicio->update(['imagen_principal' => $subida['url']]);

            return $this->success(
                'Imagen del servicio actualizada correctamente.',
                (new ServicioResource($servicio->fresh()))->resolve()
            );
        } catch (Throwable $e) {
            return $this->serverError($e, 'admin.servicios.imagen');
        }
    }
}
