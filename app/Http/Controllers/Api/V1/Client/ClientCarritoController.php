<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Models\Carrito;
use App\Models\CarritoDetalle;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Throwable;

class ClientCarritoController extends Controller
{
    use ApiResponse;

    private function carritoActual()
    {
        return Carrito::where('id_usuario', auth()->id())
            ->where('estado', 'activo')
            ->with(['detalles.servicio'])
            ->first();
    }

    private function datosCarrito($carrito): array
    {
        if (!$carrito) {
            return [
                'id_carrito' => null,
                'detalles' => [],
                'total' => 0,
            ];
        }

        $detalles = $carrito->detalles->map(function ($detalle) {
            $precio = (float) $detalle->servicio->costo;

            return [
                'id_detalle' => $detalle->id_detalle,
                'id_servicio' => $detalle->id_servicio,
                'nombre' => $detalle->servicio->nombre,
                'cantidad' => $detalle->cantidad,
                'precio' => $precio,
                'importe' => round($precio * $detalle->cantidad, 2),
            ];
        });

        return [
            'id_carrito' => $carrito->id_carrito,
            'estado' => $carrito->estado,
            'fecha_creacion' => $carrito->fecha_creacion,
            'detalles' => $detalles,
            'total' => round($detalles->sum('importe'), 2),
        ];
    }

    // GET /api/v1/client/carrito
    public function index()
    {
        try {
            $carrito = $this->carritoActual();

            return $this->success(
                'Carrito consultado correctamente.',
                $this->datosCarrito($carrito)
            );
        } catch (Throwable $e) {
            return $this->serverError($e, 'carrito.index');
        }
    }

    // POST /api/v1/client/carrito/detalles
    public function store(Request $request)
    {
        $data = $request->validate([
            'id_servicio' => [
                'required',
                'integer',
                Rule::exists('servicios', 'id_servicio')->where('estado', 1),
            ],
            'cantidad' => 'required|integer|min:1|max:100',
        ]);

        try {
            DB::transaction(function () use ($data) {
                $carrito = Carrito::firstOrCreate(
                    [
                        'id_usuario' => auth()->id(),
                        'estado' => 'activo',
                    ],
                    ['fecha_creacion' => now()]
                );

                $detalle = $carrito->detalles()
                    ->where('id_servicio', $data['id_servicio'])
                    ->first();

                if ($detalle) {
                    $detalle->update(['cantidad' => $data['cantidad']]);
                } else {
                    $carrito->detalles()->create([
                        'id_servicio' => $data['id_servicio'],
                        'cantidad' => $data['cantidad'],
                    ]);
                }
            });

            return $this->success(
                'Servicio agregado al carrito correctamente.',
                $this->datosCarrito($this->carritoActual()),
                201
            );
        } catch (Throwable $e) {
            return $this->serverError($e, 'carrito.store');
        }
    }

    private function detallePropio($id)
    {
        return CarritoDetalle::whereHas('carrito', function ($query) {
            $query->where('id_usuario', auth()->id())
                ->where('estado', 'activo');
        })->find($id);
    }

    // PATCH /api/v1/client/carrito/detalles/{id}
    public function update(Request $request, $id)
    {
        if ($invalido = $this->idInvalido($id)) {
            return $invalido;
        }

        $data = $request->validate([
            'cantidad' => 'required|integer|min:1|max:100',
        ]);

        $detalle = $this->detallePropio($id);
        if (!$detalle) {
            return $this->notFound('El servicio no existe en tu carrito.');
        }

        try {
            $detalle->update(['cantidad' => $data['cantidad']]);

            return $this->success(
                'Cantidad actualizada correctamente.',
                $this->datosCarrito($this->carritoActual())
            );
        } catch (Throwable $e) {
            return $this->serverError($e, 'carrito.update');
        }
    }

    // DELETE /api/v1/client/carrito/detalles/{id}
    public function destroy($id)
    {
        if ($invalido = $this->idInvalido($id)) {
            return $invalido;
        }

        $detalle = $this->detallePropio($id);
        if (!$detalle) {
            return $this->notFound('El servicio no existe en tu carrito.');
        }

        try {
            $detalle->delete();

            return $this->success(
                'Servicio eliminado correctamente.',
                $this->datosCarrito($this->carritoActual())
            );
        } catch (Throwable $e) {
            return $this->serverError($e, 'carrito.destroy');
        }
    }

    // DELETE /api/v1/client/carrito
    public function clear()
    {
        try {
            $carrito = $this->carritoActual();
            if ($carrito) {
                $carrito->detalles()->delete();
            }

            return $this->success(
                'Carrito vaciado correctamente.',
                $this->datosCarrito(null)
            );
        } catch (Throwable $e) {
            return $this->serverError($e, 'carrito.clear');
        }
    }
}
