<?php

namespace Tests\Feature;

use App\Models\Pedido;
use App\Models\Servicio;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ClientPaymentTest extends TestCase
{
    use RefreshDatabase;

    private function loginAs(string $email): string
    {
        $this->postJson('/api/v1/client/register', [
            'nombre' => 'Cliente',
            'correo' => $email,
            'password' => 'password123',
        ])->assertCreated();

        return $this->postJson('/api/v1/client/login', [
            'correo' => $email,
            'password' => 'password123',
        ])->assertOk()->json('data.token');
    }

    private function asToken(string $token): static
    {
        app('auth')->forgetGuards();

        return $this->withToken($token);
    }

    private function createPedido(string $email): Pedido
    {
        $usuario = Usuario::where('correo', $email)->firstOrFail();

        return Pedido::create([
            'user_id' => $usuario->id_usuario,
            'fecha' => now(),
            'estado' => Pedido::ESTADO_PENDIENTE_PAGO,
            'total' => '58.00',
            'payment_status' => 'pendiente_pago',
        ]);
    }

    public function test_aprobado_guarda_datos_generados_en_servidor_y_actualiza_pedido(): void
    {
        config(['services.payments.provider' => 'stripe_sandbox', 'services.payments.stripe_secret' => null]);
        $token = $this->loginAs('payment-owner@test.com');
        $usuario = Usuario::where('correo', 'payment-owner@test.com')->firstOrFail();
        $pedido = $this->createPedido('payment-owner@test.com');

        $response = $this->asToken($token)->postJson('/api/v1/pagos/procesar', [
            'pedido_id' => $pedido->id_pedido,
            'metodo_pago' => 'tarjeta',
            'datos_pago' => ['token' => 'test_success', 'payment_method_id' => 'pm_...'],
            'monto' => 0.01,
            'user_id' => 999,
            'estado' => 'Reembolsado',
            'numero_transaccion' => 'TXN-MANIPULADO',
            'payment_status' => 'Rechazado',
        ])->assertOk()
            ->assertJsonPath('data.pago.monto', '58.00')
            ->assertJsonPath('data.pago.user_id', $usuario->id_usuario)
            ->assertJsonPath('data.pago.estado', 'Aprobado')
            ->assertJsonPath('data.pedido.estado', Pedido::ESTADO_PAGADO)
            ->assertJsonPath('data.pedido.payment_status', Pedido::PAGO_APROBADO);

        $numero = $response->json('data.pago.numero_transaccion');
        $this->assertMatchesRegularExpression('/^TXN-\d{4}-[A-Z0-9]{8}$/', $numero);
        $this->assertNotSame('TXN-MANIPULADO', $numero);
        $this->assertDatabaseHas('pagos', [
            'numero_transaccion' => $numero,
            'pedido_id' => $pedido->id_pedido,
            'user_id' => $usuario->id_usuario,
            'monto' => '58.00',
            'estado' => 'Aprobado',
        ]);
        $this->assertNotNull($response->json('data.pago.pagado_en'));
    }

    public function test_rechazo_por_fondos_insuficientes_se_registra_y_no_paga_el_pedido(): void
    {
        config(['services.payments.provider' => 'stripe_sandbox', 'services.payments.stripe_secret' => null]);
        $token = $this->loginAs('payment-decline@test.com');
        $pedido = $this->createPedido('payment-decline@test.com');

        $this->asToken($token)->postJson('/api/v1/pagos/procesar', [
            'pedido_id' => $pedido->id_pedido,
            'metodo_pago' => 'tarjeta',
            'datos_pago' => ['token' => 'test_insufficient_funds'],
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Fondos insuficientes en la tarjeta');

        $this->assertDatabaseHas('pagos', [
            'pedido_id' => $pedido->id_pedido,
            'estado' => 'Rechazado',
            'mensaje_pasarela' => 'Fondos insuficientes en la tarjeta',
        ]);
        $this->assertDatabaseHas('pedidos', [
            'id_pedido' => $pedido->id_pedido,
            'estado' => Pedido::ESTADO_PENDIENTE_PAGO,
            'payment_status' => Pedido::PAGO_RECHAZADO,
        ]);
    }

    public function test_duplicado_no_vuelve_a_procesar_un_pago_aprobado(): void
    {
        config(['services.payments.provider' => 'stripe_sandbox', 'services.payments.stripe_secret' => null]);
        $token = $this->loginAs('payment-duplicate@test.com');
        $pedido = $this->createPedido('payment-duplicate@test.com');
        $payload = [
            'pedido_id' => $pedido->id_pedido,
            'metodo_pago' => 'tarjeta',
            'datos_pago' => ['token' => 'test_success'],
        ];

        $this->asToken($token)->postJson('/api/v1/pagos/procesar', $payload)->assertOk();
        $this->asToken($token)->postJson('/api/v1/pagos/procesar', $payload)
            ->assertStatus(409)
            ->assertJsonPath('message', 'Ya existe una transacción en curso o aprobada para este pedido');

        $this->assertDatabaseCount('pagos', 1);
    }

    public function test_procesamiento_valida_existencia_propiedad_y_acceso_al_historial(): void
    {
        config(['services.payments.provider' => 'stripe_sandbox', 'services.payments.stripe_secret' => null]);
        $tokenA = $this->loginAs('payment-a@test.com');
        $tokenB = $this->loginAs('payment-b@test.com');
        $pedidoA = $this->createPedido('payment-a@test.com');
        $userA = (int) Usuario::where('correo', 'payment-a@test.com')->value('id_usuario');

        $this->postJson('/api/v1/pagos/procesar', [
            'pedido_id' => $pedidoA->id_pedido,
            'metodo_pago' => 'tarjeta',
        ])->assertUnauthorized();

        $this->asToken($tokenA)->postJson('/api/v1/pagos/procesar', [
            'pedido_id' => 999999,
            'metodo_pago' => 'tarjeta',
        ])->assertNotFound();

        $this->asToken($tokenB)->postJson('/api/v1/pagos/procesar', [
            'pedido_id' => $pedidoA->id_pedido,
            'metodo_pago' => 'tarjeta',
        ])->assertForbidden();

        $this->asToken($tokenA)->postJson('/api/v1/pagos/procesar', [
            'pedido_id' => $pedidoA->id_pedido,
            'metodo_pago' => 'tarjeta',
            'datos_pago' => ['token' => 'test_success'],
        ])->assertOk();

        $this->asToken($tokenA)->getJson("/api/v1/pagos/usuario/$userA")->assertOk()->assertJsonCount(1, 'data');
        $this->asToken($tokenB)->getJson("/api/v1/pagos/usuario/$userA")->assertForbidden();
    }

    public function test_metodo_de_pago_no_permitido_es_rechazado(): void
    {
        $token = $this->loginAs('payment-method@test.com');
        $pedido = $this->createPedido('payment-method@test.com');

        $this->asToken($token)->postJson('/api/v1/pagos/procesar', [
            'pedido_id' => $pedido->id_pedido,
            'metodo_pago' => 'crypto',
        ])->assertUnprocessable();
    }

    public function test_creacion_de_pedido_restringe_payment_method_a_la_lista_permitida(): void
    {
        $token = $this->loginAs('payment-order-method@test.com');
        $servicio = Servicio::create([
            'nombre' => 'Servicio',
            'descripcion' => null,
            'tipo' => 'Mantenimiento',
            'costo' => '12.50',
            'estado' => true,
        ]);

        $this->asToken($token)->postJson('/api/v1/pedidos', [
            'productos' => [[
                'catalogo_id' => $servicio->id_servicio,
                'cantidad' => 1,
            ]],
            'payment_method' => 'crypto',
        ])->assertUnprocessable();
    }

    public function test_error_de_comunicacion_conserva_el_intento_como_procesando_y_bloquea_reintento(): void
    {
        config(['services.payments.provider' => 'stripe_sandbox', 'services.payments.stripe_secret' => null]);
        $token = $this->loginAs('payment-processing@test.com');
        $pedido = $this->createPedido('payment-processing@test.com');
        $payload = [
            'pedido_id' => $pedido->id_pedido,
            'metodo_pago' => 'tarjeta',
            'datos_pago' => ['token' => 'test_gateway_error'],
        ];

        $this->asToken($token)->postJson('/api/v1/pagos/procesar', $payload)
            ->assertStatus(503)
            ->assertJsonPath('message', 'Error de comunicación con la pasarela de pago');
        $this->assertDatabaseHas('pagos', [
            'pedido_id' => $pedido->id_pedido,
            'estado' => 'Procesando',
        ]);
        $this->asToken($token)->postJson('/api/v1/pagos/procesar', $payload)->assertStatus(409);
    }

    public function test_stripe_se_llama_desde_backend_con_monto_del_pedido_y_referencia_idempotente(): void
    {
        config(['services.payments.provider' => 'stripe_sandbox', 'services.payments.stripe_secret' => 'sk_test_fake']);
        Http::fake([
            'https://api.stripe.com/v1/payment_intents' => Http::response([
                'id' => 'pi_test_123',
                'status' => 'succeeded',
            ], 200),
        ]);
        $token = $this->loginAs('payment-stripe@test.com');
        $pedido = $this->createPedido('payment-stripe@test.com');

        $response = $this->asToken($token)->postJson('/api/v1/pagos/procesar', [
            'pedido_id' => $pedido->id_pedido,
            'metodo_pago' => 'tarjeta',
            'datos_pago' => ['payment_method_id' => 'pm_test123'],
        ])->assertOk()->assertJsonPath('data.pago.referencia_externa', 'pi_test_123');

        $transactionNumber = $response->json('data.pago.numero_transaccion');
        Http::assertSent(function ($request) use ($transactionNumber) {
            return $request->url() === 'https://api.stripe.com/v1/payment_intents'
                && $request['amount'] === 5800
                && $request['currency'] === 'mxn'
                && $request->hasHeader('Idempotency-Key', $transactionNumber);
        });
    }
}
