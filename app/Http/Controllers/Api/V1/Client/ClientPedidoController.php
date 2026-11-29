<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\Client\CreatePedidoRequest;
use App\Http\Traits\ApiResponse;
use App\Models\Pedido;
use App\Models\Servicio;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

class ClientPedidoController extends Controller
{
    use ApiResponse;

    public function indexForUser($id)
    {
        Gate::authorize('viewAny', [Pedido::class, (int) $id]);

        return $this->success(
            'Pedidos consultados correctamente.',
            Pedido::delUsuario($id)->with('pedidoDetalles.servicio')->orderByDesc('fecha')->get()
        );
    }

    public function store(CreatePedidoRequest $request)
    {
        $data = $request->validated();

        try {
            $pedido = DB::transaction(function () use ($data) {
                $ids = collect($data['productos'])->pluck('catalogo_id');
                $servicios = Servicio::whereIn('id_servicio', $ids)
                    ->where('estado', true)->lockForUpdate()->get()->keyBy('id_servicio');

                if ($servicios->count() !== $ids->count()) {
                    throw ValidationException::withMessages([
                        'productos' => 'Uno o más servicios ya no están disponibles.',
                    ]);
                }

                $lineas = [];
                $totalCentavos = 0;
                foreach ($data['productos'] as $item) {
                    $servicio = $servicios->get($item['catalogo_id']);
                    $precioCentavos = (int) round((float) $servicio->costo * 100);
                    $importeCentavos = $precioCentavos * $item['cantidad'];
                    $totalCentavos += $importeCentavos;
                    $lineas[] = [
                        'catalogo_id' => $servicio->id_servicio,
                        'nombre_producto' => $servicio->nombre,
                        'cantidad' => $item['cantidad'],
                        'precio' => number_format($precioCentavos / 100, 2, '.', ''),
                        'importe' => number_format($importeCentavos / 100, 2, '.', ''),
                    ];
                }

                $pedido = Pedido::create([
                    'user_id' => auth()->id(),
                    'fecha' => now(),
                    'estado' => Pedido::ESTADO_PENDIENTE,
                    'total' => number_format($totalCentavos / 100, 2, '.', ''),
                    'observaciones' => $data['observaciones'] ?? null,
                    'payment_method' => $data['payment_method'] ?? null,
                    'payment_status' => 'pendiente_pago',
                ]);
                $pedido->pedidoDetalles()->createMany($lineas);

                return $pedido;
            });

            return $this->success(
                'Pedido creado correctamente.',
                $pedido->load('pedidoDetalles.servicio'),
                201
            );
        } catch (Throwable $e) {
            if ($e instanceof ValidationException) {
                throw $e;
            }

            return $this->serverError($e, 'pedidos.store');
        }
    }
}
