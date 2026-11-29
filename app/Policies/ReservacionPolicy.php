<?php

namespace App\Policies;

use App\Models\Usuario;
use Illuminate\Auth\Access\Response;

class ReservacionPolicy
{
    public function viewAny(Usuario $user, int $userId): Response
    {
        return (int) $user->id_usuario === $userId
            ? Response::allow()
            : Response::deny('No tienes permiso para consultar las reservaciones de este usuario.');
    }

    public function createForUser(Usuario $user, int $userId): Response
    {
        return (int) $user->id_usuario === $userId
            ? Response::allow()
            : Response::deny('No puedes crear reservaciones para otro usuario.');
    }
}
