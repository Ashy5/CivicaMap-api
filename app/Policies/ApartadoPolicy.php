<?php

namespace App\Policies;

use App\Models\Apartado;
use App\Models\Usuario;
use Illuminate\Auth\Access\Response;

class ApartadoPolicy
{
    public function viewAny(Usuario $user, int $userId): Response
    {
        return (int) $user->id_usuario === $userId
            ? Response::allow()
            : Response::deny('No tienes permiso para consultar los apartados de este usuario.');
    }

    public function createForUser(Usuario $user, int $userId): Response
    {
        return (int) $user->id_usuario === $userId
            ? Response::allow()
            : Response::deny('No puedes crear apartados para otro usuario.');
    }

    public function delete(Usuario $user, Apartado $apartado): Response
    {
        if ((int) $user->id_usuario !== (int) $apartado->user_id) {
            return Response::deny('No tienes permiso para cancelar este apartado.');
        }

        return $apartado->estado === 'pendiente'
            ? Response::allow()
            : Response::deny('Solo se pueden cancelar apartados pendientes.');
    }
}
