<?php

namespace App\Policies;

use App\Models\Pedido;
use App\Models\Usuario;
use Illuminate\Auth\Access\Response;

class PedidoPolicy
{
    public function viewAny(Usuario $user, int $userId): Response
    {
        return (int) $user->id_usuario === $userId
            ? Response::allow()
            : Response::deny('No tienes permiso para consultar los pedidos de este usuario.');
    }

    public function view(Usuario $user, Pedido $pedido): Response
    {
        return (int) $user->id_usuario === (int) $pedido->user_id
            ? Response::allow()
            : Response::deny('No tienes permiso para acceder a este pedido.');
    }
}
