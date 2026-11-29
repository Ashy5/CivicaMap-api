<?php

namespace Tests\Feature;

use App\Models\Apartado;
use App\Models\Favorito;
use App\Models\Pedido;
use App\Models\Reservacion;
use App\Models\Servicio;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ClientCommerceTest extends TestCase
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

    private function userId(string $email): int
    {
        return (int) Usuario::where('correo', $email)->value('id_usuario');
    }

    private function servicio(string $costo = '12.50'): Servicio
    {
        return Servicio::create([
            'nombre' => 'Servicio',
            'descripcion' => null,
            'tipo' => 'Mantenimiento',
            'costo' => $costo,
            'estado' => true,
        ]);
    }

    public function test_pedido_usa_catalogo_precio_y_detalles_con_campos_de_contrato(): void
    {
        $servicio = $this->servicio();
        $tokenA = $this->loginAs('commerce-a@test.com');
        $tokenB = $this->loginAs('commerce-b@test.com');
        $userA = $this->userId('commerce-a@test.com');

        $pedidoId = $this->asToken($tokenA)->postJson('/api/v1/pedidos', [
            'user_id' => 999,
            'total' => 0.01,
            'payment_status' => 'pagado',
            'productos' => [[
                'catalogo_id' => $servicio->id_servicio,
                'cantidad' => 2,
                'precio' => 0.01,
            ]],
        ])->assertCreated()
            ->assertJsonPath('data.user_id', $userA)
            ->assertJsonPath('data.total', '25.00')
            ->assertJsonPath('data.payment_status', 'pendiente_pago')
            ->assertJsonPath('data.paid_at', null)
            ->assertJsonPath('data.bank_reference', null)
            ->assertJsonPath('data.transaction_confirmation', null)
            ->assertJsonPath('data.pedido_detalles.0.catalogo_id', $servicio->id_servicio)
            ->assertJsonPath('data.pedido_detalles.0.nombre_producto', 'Servicio')
            ->assertJsonPath('data.pedido_detalles.0.precio', '12.50')
            ->assertJsonPath('data.pedido_detalles.0.importe', '25.00')
            ->json('data.id_pedido');

        $this->assertSame('12.50', Pedido::findOrFail($pedidoId)
            ->pedidoDetalles()->firstOrFail()->precio);
        $this->asToken($tokenA)->getJson("/api/v1/pedidos/usuario/$userA")->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonStructure(['data' => [['pedido_detalles' => [['servicio']]]]]);
        $this->asToken($tokenB)->getJson("/api/v1/pedidos/usuario/$userA")->assertForbidden();
    }

    public function test_apartados_routes_validate_owner_and_use_requested_fields(): void
    {
        $servicio = $this->servicio();
        $tokenA = $this->loginAs('apartado-a@test.com');
        $tokenB = $this->loginAs('apartado-b@test.com');
        $userA = $this->userId('apartado-a@test.com');
        $payload = [
            'catalogo_id' => $servicio->id_servicio,
            'cantidad' => 2,
            'fecha_limite' => now()->addDays(2)->format('Y-m-d H:i:s'),
            'observaciones' => 'Retirar en oficina',
        ];

        $response = $this->asToken($tokenA)->postJson('/api/v1/apartados', $payload)
            ->assertCreated()
            ->assertJsonPath('data.user_id', $userA)
            ->assertJsonPath('data.catalogo_id', $servicio->id_servicio)
            ->assertJsonPath('data.observaciones', 'Retirar en oficina')
            ->assertJsonPath('data.payment_status', 'pendiente_pago')
            ->assertJsonStructure(['data' => ['fecha_limite']]);
        $this->assertSame(
            strtotime($payload['fecha_limite']),
            strtotime($response->json('data.fecha_limite'))
        );
        $id = $response->json('data.id_apartado');

        $this->asToken($tokenA)->getJson("/api/v1/apartados/usuario/$userA")->assertOk()
            ->assertJsonCount(1, 'data');
        $this->asToken($tokenB)->getJson("/api/v1/apartados/usuario/$userA")->assertForbidden();
        $this->asToken($tokenB)->postJson("/api/v1/apartados/usuario/$userA", $payload)->assertForbidden();
        $this->asToken($tokenA)->postJson("/api/v1/apartados/usuario/$userA", $payload)
            ->assertCreated()->assertJsonPath('data.user_id', $userA);
        $this->asToken($tokenA)->patchJson("/api/v1/apartados/$id/cancelar")
            ->assertOk()->assertJsonPath('data.estado', 'cancelado');

        $this->assertSame($userA, (int) Apartado::findOrFail($id)->user_id);
    }

    public function test_reservaciones_conflict_key_is_catalogo_fecha_hora_and_owner_is_checked(): void
    {
        $servicio = $this->servicio();
        $tokenA = $this->loginAs('reservation-a@test.com');
        $tokenB = $this->loginAs('reservation-b@test.com');
        $userA = $this->userId('reservation-a@test.com');
        $payload = [
            'catalogo_id' => $servicio->id_servicio,
            'fecha' => now()->addDays(2)->format('Y-m-d'),
            'hora' => '14:30',
            'observaciones' => 'Primera visita',
        ];

        $response = $this->asToken($tokenA)->postJson('/api/v1/reservaciones', $payload)
            ->assertCreated()
            ->assertJsonPath('data.user_id', $userA)
            ->assertJsonPath('data.catalogo_id', $servicio->id_servicio)
            ->assertJsonPath('data.hora', '14:30:00')
            ->assertJsonPath('data.payment_status', 'pendiente_pago')
            ->assertJsonStructure(['data' => ['fecha']]);
        $this->assertSame($payload['fecha'], substr($response->json('data.fecha'), 0, 10));
        $id = $response->json('data.id_reservacion');

        $this->asToken($tokenB)->postJson('/api/v1/reservaciones', $payload)->assertStatus(409);
        $this->asToken($tokenA)->getJson("/api/v1/reservaciones/usuario/$userA")
            ->assertOk()->assertJsonCount(1, 'data');
        $this->asToken($tokenB)->getJson("/api/v1/reservaciones/usuario/$userA")->assertForbidden();
        $this->asToken($tokenB)->postJson("/api/v1/reservaciones/usuario/$userA", $payload)->assertForbidden();
        $this->asToken($tokenA)->postJson("/api/v1/reservaciones/usuario/$userA", [
            ...$payload,
            'hora' => '15:30',
        ])->assertCreated();

        $this->assertSame($userA, (int) Reservacion::findOrFail($id)->user_id);
    }

    public function test_guest_package_sync_deduplicates_favorites_and_apartados_without_changing_cart(): void
    {
        $servicio = $this->servicio();
        $token = $this->loginAs('sync@test.com');
        $payload = [
            'favoritos' => [['id' => $servicio->id_servicio, 'nombre' => 'Servicio']],
            'apartados' => [[
                'id' => $servicio->id_servicio,
                'cantidad' => 3,
                'observaciones' => 'Guest note',
            ]],
        ];

        $this->asToken($token)->postJson('/api/v1/client/sync-guest-data', $payload)
            ->assertOk()->assertJsonCount(1, 'data.favoritos')
            ->assertJsonCount(1, 'data.apartados');
        $this->asToken($token)->postJson('/api/v1/client/sync-guest-data', $payload)
            ->assertOk()->assertJsonCount(1, 'data.favoritos')
            ->assertJsonCount(1, 'data.apartados');

        $this->assertDatabaseCount('favoritos', 1);
        $this->assertDatabaseCount('apartados', 1);
        $this->assertDatabaseCount('carritos', 0);
        $this->assertSame(3, (int) Apartado::firstOrFail()->cantidad);
        $this->assertNotNull(Favorito::firstOrFail()->created_at);
        $this->assertNotNull(Favorito::firstOrFail()->updated_at);
    }

    public function test_commerce_schema_has_exactly_named_contract_columns(): void
    {
        foreach ([
            'pedidos' => ['user_id', 'fecha', 'estado', 'total', 'observaciones', 'payment_method', 'payment_status', 'paid_at', 'bank_reference', 'transaction_confirmation'],
            'pedido_detalles' => ['pedido_id', 'catalogo_id', 'nombre_producto', 'cantidad', 'precio', 'importe'],
            'apartados' => ['user_id', 'catalogo_id', 'cantidad', 'fecha_apartado', 'fecha_limite', 'estado', 'observaciones', 'payment_method', 'payment_status', 'paid_at', 'bank_reference', 'transaction_confirmation'],
            'reservaciones' => ['user_id', 'catalogo_id', 'fecha', 'hora', 'estado', 'observaciones', 'payment_method', 'payment_status', 'paid_at', 'bank_reference', 'transaction_confirmation'],
            'favoritos' => ['user_id', 'catalogo_id', 'created_at', 'updated_at'],
        ] as $table => $columns) {
            foreach ($columns as $column) {
                $this->assertTrue(Schema::hasColumn($table, $column), "$table.$column is missing");
            }
        }
    }

    public function test_favoritos_add_is_idempotent_and_owner_checked(): void
    {
        $servicio = $this->servicio();
        $tokenA = $this->loginAs('favorite-a@test.com');
        $tokenB = $this->loginAs('favorite-b@test.com');
        $payload = ['catalogo_id' => $servicio->id_servicio];

        $id = $this->asToken($tokenA)->postJson('/api/v1/client/favoritos', $payload)
            ->assertCreated()->json('data.id_favorito');
        $this->asToken($tokenA)->postJson('/api/v1/client/favoritos', $payload)->assertOk();
        $this->assertDatabaseCount('favoritos', 1);
        $this->asToken($tokenB)->deleteJson("/api/v1/client/favoritos/$id")->assertForbidden();
    }
}
