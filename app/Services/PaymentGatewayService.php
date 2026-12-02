<?php

namespace App\Services;

use App\Models\Pago;
use App\Models\Pedido;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class PaymentGatewayService
{
    public function process(Pedido $pedido, string $metodoPago, array $datosPago, string $numeroTransaccion): array
    {
        $provider = (string) config('services.payments.provider', 'stripe_sandbox');
        $secret = (string) config('services.payments.stripe_secret', '');

        if ($provider === 'stripe_sandbox' && $secret === '') {
            return $this->simulate($datosPago, $numeroTransaccion);
        }

        if ($provider !== 'stripe_sandbox' || $secret === '') {
            return $this->result(
                Pago::ESTADO_PROCESANDO,
                null,
                'Error de comunicación con la pasarela de pago',
                'Stripe',
                503
            );
        }

        if ($metodoPago !== 'tarjeta') {
            return $this->result(
                Pago::ESTADO_RECHAZADO,
                null,
                'Stripe requiere un método de pago de tarjeta.',
                'Stripe',
                422
            );
        }

        $paymentMethodId = $datosPago['payment_method_id'] ?? null;
        if (! is_string($paymentMethodId) || ! preg_match('/^pm_[A-Za-z0-9]+$/', $paymentMethodId)) {
            return $this->result(
                Pago::ESTADO_RECHAZADO,
                null,
                'Stripe requiere un identificador de método de pago válido.',
                'Stripe',
                422
            );
        }

        try {
            $response = Http::asForm()
                ->withToken($secret)
                ->withHeaders(['Idempotency-Key' => $numeroTransaccion])
                ->timeout(15)
                ->post('https://api.stripe.com/v1/payment_intents', [
                    'amount' => (int) round((float) $pedido->total * 100),
                    'currency' => 'mxn',
                    'payment_method' => $paymentMethodId,
                    'payment_method_types' => ['card'],
                    'confirm' => 'true',
                ]);
        } catch (ConnectionException) {
            return $this->result(
                Pago::ESTADO_PROCESANDO,
                null,
                'Error de comunicación con la pasarela de pago',
                'Stripe',
                503
            );
        }

        $body = $response->json() ?? [];
        if ($response->serverError()) {
            return $this->result(
                Pago::ESTADO_PROCESANDO,
                $body['id'] ?? null,
                'Error de comunicación con la pasarela de pago',
                'Stripe',
                503
            );
        }

        if ($response->successful() && ($body['status'] ?? null) === 'succeeded') {
            return $this->result(
                Pago::ESTADO_APROBADO,
                $body['id'] ?? null,
                'Pago aprobado por Stripe.',
                'Stripe',
                200
            );
        }

        if ($response->successful() && ($body['status'] ?? null) === 'processing') {
            return $this->result(
                Pago::ESTADO_PROCESANDO,
                $body['id'] ?? null,
                'Stripe está procesando el pago.',
                'Stripe',
                202
            );
        }

        $stripeError = $body['error'] ?? $body['last_payment_error'] ?? [];
        $code = $stripeError['code'] ?? null;
        $declineCode = $stripeError['decline_code'] ?? null;
        $message = $code === 'insufficient_funds' || $declineCode === 'insufficient_funds'
            ? 'Fondos insuficientes en la tarjeta'
            : ($stripeError['message'] ?? 'Operación declinada por el emisor');

        return $this->result(
            Pago::ESTADO_RECHAZADO,
            $body['id'] ?? null,
            $message,
            'Stripe',
            422
        );
    }

    private function simulate(array $datosPago, string $numeroTransaccion): array
    {
        $scenario = strtolower((string) ($datosPago['token'] ?? ''));
        if ($scenario === '' && isset($datosPago['last4'])) {
            $scenario = match ((string) $datosPago['last4']) {
                '4242' => 'test_success',
                '9995' => 'test_insufficient_funds',
                '0002' => 'test_declined',
                '0019' => 'test_gateway_error',
                default => '',
            };
        }

        $reference = 'SANDBOX-'.substr($numeroTransaccion, -8);

        return match ($scenario) {
            'success', 'test_success', 'aprobado' => $this->result(
                Pago::ESTADO_APROBADO,
                $reference,
                'Pago aprobado por la pasarela de prueba.',
                'Stripe Sandbox',
                200
            ),
            'insufficient_funds', 'test_insufficient_funds' => $this->result(
                Pago::ESTADO_RECHAZADO,
                $reference,
                'Fondos insuficientes en la tarjeta',
                'Stripe Sandbox',
                422
            ),
            'declined', 'test_declined' => $this->result(
                Pago::ESTADO_RECHAZADO,
                $reference,
                'Operación declinada por el emisor',
                'Stripe Sandbox',
                422
            ),
            'gateway_error', 'test_gateway_error' => $this->result(
                Pago::ESTADO_PROCESANDO,
                null,
                'Error de comunicación con la pasarela de pago',
                'Stripe Sandbox',
                503
            ),
            default => $this->result(
                Pago::ESTADO_RECHAZADO,
                $reference,
                'Selecciona un escenario de prueba válido.',
                'Stripe Sandbox',
                422
            ),
        };
    }

    private function result(
        string $status,
        ?string $reference,
        string $message,
        string $gateway,
        int $httpStatus
    ): array {
        return [
            'status' => $status,
            'gateway_reference' => $reference,
            'gateway_message' => $message,
            'gateway' => $gateway,
            'http_status' => $httpStatus,
        ];
    }
}
