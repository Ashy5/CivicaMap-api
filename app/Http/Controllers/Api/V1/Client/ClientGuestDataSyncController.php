<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Client\SyncGuestDataRequest;
use App\Http\Traits\ApiResponse;
use App\Models\Apartado;
use App\Models\Favorito;
use App\Models\Servicio;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class ClientGuestDataSyncController extends Controller
{
    use ApiResponse;

    public function store(SyncGuestDataRequest $request)
    {
        $data = $request->validated();

        try {
            $result = DB::transaction(function () use ($data) {
                $user = Usuario::whereKey(auth()->id())->lockForUpdate()->firstOrFail();

                foreach ($data['favoritos'] ?? [] as $favorite) {
                    $user->favoritos()->firstOrCreate(
                        ['catalogo_id' => $favorite['id']]
                    );
                }

                foreach ($data['apartados'] ?? [] as $item) {
                    $servicio = Servicio::where('id_servicio', $item['id'])
                        ->where('estado', true)->lockForUpdate()->first();
                    if (! $servicio) {
                        throw ValidationException::withMessages([
                            'apartados' => 'Uno o más servicios ya no están disponibles.',
                        ]);
                    }

                    $apartado = Apartado::where('user_id', $user->id_usuario)
                        ->where('catalogo_id', $servicio->id_servicio)
                        ->where('estado', 'pendiente')
                        ->where(function ($query) {
                            $query->whereNull('fecha_limite')
                                ->orWhere('fecha_limite', '>', now());
                        })
                        ->first();

                    if ($apartado) {
                        $apartado->update([
                            'cantidad' => max($apartado->cantidad, $item['cantidad']),
                            'fecha_limite' => $item['fecha_limite'] ?? $apartado->fecha_limite,
                            'observaciones' => $item['observaciones'] ?? $apartado->observaciones,
                        ]);
                    } else {
                        Apartado::create([
                            'user_id' => $user->id_usuario,
                            'catalogo_id' => $servicio->id_servicio,
                            'cantidad' => $item['cantidad'],
                            'fecha_apartado' => now(),
                            'fecha_limite' => $item['fecha_limite'] ?? null,
                            'observaciones' => $item['observaciones'] ?? null,
                            'estado' => 'pendiente',
                            'payment_status' => 'pendiente_pago',
                        ]);
                    }
                }

                return [
                    'favoritos' => Favorito::where('user_id', $user->id_usuario)
                        ->with('servicio')->orderByDesc('created_at')->get(),
                    'apartados' => Apartado::delUsuario($user->id_usuario)
                        ->with('servicio')->orderByDesc('fecha_apartado')->get(),
                ];
            });

            return $this->success('Datos de invitado sincronizados correctamente.', $result);
        } catch (Throwable $e) {
            if ($e instanceof ValidationException) {
                throw $e;
            }

            return $this->serverError($e, 'guest-data.sync');
        }
    }
}
