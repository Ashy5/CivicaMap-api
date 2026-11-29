<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Client\CreateApartadoRequest;
use App\Http\Traits\ApiResponse;
use App\Models\Apartado;
use App\Models\Servicio;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

class ClientApartadoController extends Controller
{
    use ApiResponse;

    public function indexForUser($id)
    {
        Gate::authorize('viewAny', [Apartado::class, (int) $id]);

        return $this->success(
            'Apartados consultados correctamente.',
            Apartado::delUsuario($id)->with('servicio')->orderByDesc('fecha_apartado')->get()
        );
    }

    public function storeForUser(CreateApartadoRequest $request, $id)
    {
        Gate::authorize('createForUser', [Apartado::class, (int) $id]);

        return $this->store($request);
    }

    public function store(CreateApartadoRequest $request)
    {
        $data = $request->validated();

        try {
            $apartado = DB::transaction(function () use ($data) {
                $servicio = Servicio::where('id_servicio', $data['catalogo_id'])
                    ->where('estado', true)->lockForUpdate()->first();
                if (! $servicio) {
                    throw ValidationException::withMessages([
                        'catalogo_id' => 'El servicio ya no está disponible.',
                    ]);
                }

                return Apartado::create([
                    'user_id' => auth()->id(),
                    'catalogo_id' => $servicio->id_servicio,
                    'cantidad' => $data['cantidad'],
                    'fecha_apartado' => now(),
                    'fecha_limite' => $data['fecha_limite'] ?? null,
                    'observaciones' => $data['observaciones'] ?? null,
                    'estado' => 'pendiente',
                    'payment_status' => 'pendiente_pago',
                ]);
            });

            return $this->success('Apartado creado correctamente.', $apartado->load('servicio'), 201);
        } catch (Throwable $e) {
            if ($e instanceof ValidationException) {
                throw $e;
            }

            return $this->serverError($e, 'apartados.store');
        }
    }

    public function cancel($id)
    {
        if ($invalido = $this->idInvalido($id)) {
            return $invalido;
        }

        $apartado = Apartado::find($id);
        if (! $apartado) {
            return $this->notFound('El apartado solicitado no existe.');
        }
        Gate::authorize('delete', $apartado);

        if ($apartado->estado !== 'pendiente') {
            return $this->error('Solo se pueden cancelar apartados pendientes.', 422);
        }

        $apartado->update(['estado' => 'cancelado']);

        return $this->success('Apartado cancelado correctamente.', $apartado->fresh('servicio'));
    }
}
