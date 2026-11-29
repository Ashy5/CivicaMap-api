<?php

namespace App\Providers;

use App\Models\Apartado;
use App\Models\Favorito;
use App\Models\Pedido;
use App\Models\Reservacion;
use App\Models\Solicitud;
use App\Models\Usuario;
use App\Policies\ApartadoPolicy;
use App\Policies\OwnedResourcePolicy;
use App\Policies\PedidoPolicy;
use App\Policies\ReservacionPolicy;
use App\Policies\SolicitudPolicy;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Policy de propiedad de datos para las solicitudes del cliente
        Gate::policy(Solicitud::class, SolicitudPolicy::class);
        Gate::policy(Pedido::class, PedidoPolicy::class);
        Gate::policy(Apartado::class, ApartadoPolicy::class);
        Gate::policy(Reservacion::class, ReservacionPolicy::class);
        Gate::policy(Favorito::class, OwnedResourcePolicy::class);

        // Gate global: sirve para cualquier modelo que tenga la columna id_usuario
        Gate::define('manage-own-resource', function (Usuario $user, $recurso): Response {
            return (int) $user->id_usuario === (int) $recurso->id_usuario
                ? Response::allow()
                : Response::deny('No tienes permiso para acceder a este registro.');
        });
    }
}
