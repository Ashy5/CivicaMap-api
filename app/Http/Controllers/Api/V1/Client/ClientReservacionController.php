<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Client\CreateReservacionRequest;
use App\Http\Traits\ApiResponse;
use App\Models\Reservacion;
use App\Models\Servicio;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

class ClientReservacionController extends Controller
{
    use ApiResponse;

    public function indexForUser($id)
    {
        Gate::authorize('viewAny', [Reservacion::class, (int) $id]);

        return $this->success(
            'Reservaciones consultadas correctamente.',
            Reservacion::delUsuario($id)->with('servicio')->orderByDesc('fecha')->orderBy('hora')->get()
        );
    }

    public function storeForUser(CreateReservacionRequest $request, $id)
    {
        Gate::authorize('createForUser', [Reservacion::class, (int) $id]);

        return $this->store($request);
    }

    public function store(CreateReservacionRequest $request)
    {
        $data = $request->validated();

        try {
            $reservacion = DB::transaction(function () use ($data) {
                $servicio = Servicio::where('id_servicio', $data['catalogo_id'])
                    ->where('estado', true)->lockForUpdate()->first();
                if (! $servicio) {
                    throw ValidationException::withMessages([
                        'catalogo_id' => 'El servicio ya no está disponible.',
                    ]);
                }

                $ocupada = Reservacion::where('catalogo_id', $servicio->id_servicio)
                    ->whereDate('fecha', $data['fecha'])
                    ->whereIn('estado', ['pendiente', 'confirmada'])
                    ->get(['hora'])
                    ->contains(fn (Reservacion $reservacion) => substr((string) $reservacion->hora, 0, 5) === $data['hora']);

                if ($ocupada) {
                    return null;
                }

                return Reservacion::create([
                    'user_id' => auth()->id(),
                    'catalogo_id' => $servicio->id_servicio,
                    'fecha' => $data['fecha'],
                    'hora' => $data['hora'].':00',
                    'estado' => 'pendiente',
                    'observaciones' => $data['observaciones'] ?? null,
                    'payment_status' => 'pendiente_pago',
                ]);
            });

            if (! $reservacion) {
                return $this->error('El horario solicitado ya está reservado.', 409);
            }

            return $this->success(
                'Reservación creada correctamente.',
                $reservacion->load('servicio'),
                201
            );
        } catch (Throwable $e) {
            if ($e instanceof ValidationException) {
                throw $e;
            }

            return $this->serverError($e, 'reservaciones.store');
        }
    }
}
