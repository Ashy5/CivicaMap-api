<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Models\Pago;
use App\Models\Pedido;
use App\Services\PaymentGatewayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class ClientPagoController extends Controller
{
    use ApiResponse;

    public function procesar(Request $request, PaymentGatewayService $gateway)
    {
        $paymentMethodIdRules = config('services.payments.stripe_secret')
            ? ['nullable', 'string', 'regex:/^pm_[A-Za-z0-9]+$/']
            : ['nullable', 'string', 'max:120'];

        $validator = Validator::make($request->all(), [
            'pedido_id' => ['required', 'integer', 'min:1'],
            'metodo_pago' => ['required', 'string', 'in:tarjeta,paypal,transferencia'],
            'datos_pago' => ['sometimes', 'array:token,last4,payment_method_id'],
            'datos_pago.token' => ['nullable', 'string', 'max:50'],
            'datos_pago.last4' => ['nullable', 'string', 'regex:/^\d{4}$/'],
            'datos_pago.payment_method_id' => $paymentMethodIdRules,
        ], [
            'datos_pago.payment_method_id.regex' => 'El identificador de Stripe debe comenzar con pm_ y continuar con letras o números.',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $data = $validator->validated();
        $pedido = Pedido::find($data['pedido_id']);
        if (! $pedido) {
            return $this->notFound('El pedido solicitado no existe.');
        }

        Gate::authorize('view', $pedido);

        try {
            $result = DB::transaction(function () use ($data, $gateway) {
                $pedido = Pedido::whereKey($data['pedido_id'])->lockForUpdate()->firstOrFail();

                $pagoExistente = Pago::where('pedido_id', $pedido->id_pedido)
                    ->whereIn('estado', [Pago::ESTADO_PROCESANDO, Pago::ESTADO_APROBADO])
                    ->lockForUpdate()
                    ->first();

                if ($pagoExistente) {
                    return [
                        'http_status' => 409,
                        'message' => 'Ya existe una transacción en curso o aprobada para este pedido',
                    ];
                }

                if (strtolower((string) $pedido->payment_status) === 'procesando') {
                    return [
                        'http_status' => 409,
                        'message' => 'Ya existe una transacción en curso o aprobada para este pedido',
                    ];
                }

                if (in_array(strtolower((string) $pedido->estado), ['cancelado', 'cancelada'], true)) {
                    return ['http_status' => 422, 'message' => 'No se puede pagar un pedido cancelado.'];
                }

                if (
                    strtoupper((string) $pedido->estado) === Pedido::ESTADO_PAGADO
                    || in_array(strtolower((string) $pedido->payment_status), ['pagado', 'aprobado'], true)
                ) {
                    return ['http_status' => 422, 'message' => 'Este pedido ya fue pagado previamente'];
                }

                if (! in_array(strtolower((string) $pedido->estado), ['pendiente', 'pendiente_pago'], true)) {
                    return ['http_status' => 422, 'message' => 'El pedido no está pendiente de pago.'];
                }

                $numeroTransaccion = $this->newTransactionNumber();
                $pago = Pago::create([
                    'numero_transaccion' => $numeroTransaccion,
                    'pedido_id' => $pedido->id_pedido,
                    'user_id' => auth()->id(),
                    'pasarela' => 'Stripe Sandbox',
                    'metodo_pago' => $data['metodo_pago'],
                    'monto' => $pedido->total,
                    'estado' => Pago::ESTADO_PROCESANDO,
                    'mensaje_pasarela' => 'Solicitud enviada a la pasarela.',
                ]);

                $gatewayResult = $gateway->process(
                    $pedido,
                    $data['metodo_pago'],
                    $data['datos_pago'] ?? [],
                    $numeroTransaccion
                );

                $pago->update([
                    'pasarela' => $gatewayResult['gateway'],
                    'estado' => $gatewayResult['status'],
                    'mensaje_pasarela' => $gatewayResult['gateway_message'],
                    'referencia_externa' => $gatewayResult['gateway_reference'],
                    'pagado_en' => $gatewayResult['status'] === Pago::ESTADO_APROBADO ? now() : null,
                ]);

                if ($gatewayResult['status'] === Pago::ESTADO_APROBADO) {
                    $pedido->update([
                        'estado' => Pedido::ESTADO_PAGADO,
                        'payment_status' => Pedido::PAGO_APROBADO,
                        'payment_method' => $data['metodo_pago'],
                        'paid_at' => now(),
                        'bank_reference' => $gatewayResult['gateway_reference'],
                        'transaction_confirmation' => $numeroTransaccion,
                    ]);
                } elseif ($gatewayResult['status'] === Pago::ESTADO_RECHAZADO) {
                    $pedido->update(['payment_status' => Pedido::PAGO_RECHAZADO]);
                } elseif ($gatewayResult['status'] === Pago::ESTADO_PROCESANDO) {
                    $pedido->update(['payment_status' => Pedido::PAGO_PROCESANDO]);
                }

                return [
                    'http_status' => $gatewayResult['http_status'],
                    'message' => $gatewayResult['gateway_message'],
                    'pago' => $pago->fresh(),
                    'pedido' => $pedido->fresh(),
                ];
            });

            if ($result['http_status'] === 409 || $result['http_status'] === 422) {
                return $this->error($result['message'], $result['http_status']);
            }

            if ($result['http_status'] === 503) {
                return $this->error($result['message'], 503, [
                    'numero_transaccion' => $result['pago']->numero_transaccion,
                    'estado' => $result['pago']->estado,
                ]);
            }

            $status = $result['http_status'];

            return $this->success(
                $result['message'],
                ['pago' => $result['pago'], 'pedido' => $result['pedido']],
                $status
            );
        } catch (Throwable $e) {
            return $this->serverError($e, 'pagos.procesar');
        }
    }

    public function historial($id)
    {
        if ((int) $id !== (int) auth()->id()) {
            return $this->error('No tienes permiso para consultar pagos de este usuario.', 403);
        }

        return $this->success(
            'Historial de pagos consultado correctamente.',
            Pago::where('user_id', auth()->id())
                ->with('pedido')
                ->orderByDesc('created_at')
                ->get()
        );
    }

    private function newTransactionNumber(): string
    {
        do {
            $number = 'TXN-'.now()->format('Y').'-'.Str::upper(Str::random(8));
        } while (Pago::where('numero_transaccion', $number)->exists());

        return $number;
    }
}
