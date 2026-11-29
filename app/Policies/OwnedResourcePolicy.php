<?php

namespace App\Policies;

use App\Models\Usuario;
use Illuminate\Auth\Access\Response;

class OwnedResourcePolicy
{
    public function view(Usuario $user, $resource): Response
    {
        return $this->owns($user, $resource)
            ? Response::allow()
            : Response::deny('No tienes permiso para acceder a este registro.');
    }

    public function update(Usuario $user, $resource): Response
    {
        return $this->owns($user, $resource)
            ? Response::allow()
            : Response::deny('No tienes permiso para modificar este registro.');
    }

    public function delete(Usuario $user, $resource): Response
    {
        return $this->owns($user, $resource)
            ? Response::allow()
            : Response::deny('No tienes permiso para eliminar este registro.');
    }

    private function owns(Usuario $user, $resource): bool
    {
        $ownerId = $resource->user_id ?? $resource->id_usuario ?? null;

        return $ownerId !== null && (int) $user->id_usuario === (int) $ownerId;
    }
}
