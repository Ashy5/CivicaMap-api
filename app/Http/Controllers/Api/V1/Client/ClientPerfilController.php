<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClientProfileRequest;
use App\Http\Resources\UsuarioResource;
use App\Http\Traits\ApiResponse;
use App\Services\CloudinaryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * Perfil del cliente autenticado. No recibe ningún id: siempre es el dueño del token.
 */
class ClientPerfilController extends Controller
{
    use ApiResponse;

    // GET /api/v1/client/perfil
    public function show(Request $request)
    {
        return $this->success(
            'Perfil consultado correctamente.',
            (new UsuarioResource($request->user()->load('roles')))->resolve()
        );
    }

    // PUT / PATCH /api/v1/client/perfil
    public function update(ClientProfileRequest $request)
    {
        try {
            $usuario = $request->user();

            // Solo nombre, correo y password: el cliente no puede tocar estado ni roles
            $usuario->update($request->validated());

            return $this->success(
                'Perfil actualizado correctamente.',
                (new UsuarioResource($usuario->fresh('roles')))->resolve()
            );
        } catch (Throwable $e) {
            return $this->serverError($e, 'perfil.update');
        }
    }

    // POST /api/v1/client/perfil/avatar  (multipart/form-data: avatar)
    // Sube la imagen a Cloudinary y guarda la URL segura en el perfil.
    public function avatar(Request $request, CloudinaryService $cloudinary)
    {
        $validator = Validator::make($request->all(), [
            'avatar' => 'required|file|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        if (! CloudinaryService::configured()) {
            return $this->error('El almacenamiento de imágenes (Cloudinary) no está configurado.', 503);
        }

        try {
            $usuario = $request->user();
            $subida = $cloudinary->upload($request->file('avatar'), 'civicamap/avatars');

            $anterior = $usuario->avatar_public_id;
            $usuario->forceFill([
                'avatar_url' => $subida['url'],
                'avatar_public_id' => $subida['public_id'],
            ])->save();

            $cloudinary->delete($anterior);

            return $this->success(
                'Avatar actualizado correctamente.',
                (new UsuarioResource($usuario->fresh('roles')))->resolve()
            );
        } catch (Throwable $e) {
            return $this->serverError($e, 'perfil.avatar');
        }
    }

    // DELETE /api/v1/client/perfil/avatar
    public function eliminarAvatar(Request $request, CloudinaryService $cloudinary)
    {
        try {
            $usuario = $request->user();
            $cloudinary->delete($usuario->avatar_public_id);
            $usuario->forceFill(['avatar_url' => null, 'avatar_public_id' => null])->save();

            return $this->success(
                'Avatar eliminado correctamente.',
                (new UsuarioResource($usuario->fresh('roles')))->resolve()
            );
        } catch (Throwable $e) {
            return $this->serverError($e, 'perfil.avatar.delete');
        }
    }
}
