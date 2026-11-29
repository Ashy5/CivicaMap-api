<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCatalogoTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        $admin = Usuario::create([
            'nombre' => 'Admin',
            'correo' => 'admin-catalogo@test.com',
            'password' => 'password123',
            'fecha_registro' => now(),
            'estado' => true,
        ]);
        $admin->roles()->attach(
            Rol::firstOrCreate(['nombre' => 'Administrador'])->id_rol
        );

        return $this->postJson('/api/v1/admin/login', [
            'correo' => 'admin-catalogo@test.com',
            'password' => 'password123',
        ])->assertOk()->json('data.token');
    }

    private function como(string $token): static
    {
        app('auth')->forgetGuards();

        return $this->withToken($token);
    }

    public function test_admin_agrega_edita_y_desactiva_servicios_reflejandolos_en_catalogo_publico(): void
    {
        $token = $this->adminToken();

        $serviceId = $this->como($token)->postJson('/api/v1/admin/servicios', [
            'nombre' => 'Revisión de luminarias',
            'descripcion' => 'Inspección de alumbrado público.',
            'tipo' => 'Alumbrado',
            'costo' => 125.50,
            'estado' => true,
        ])->assertCreated()
            ->assertJsonPath('data.costo', 125.5)
            ->json('data.id');

        $this->getJson('/api/v1/client/catalogo')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $serviceId);
        $this->getJson('/api/v1/client/secciones')
            ->assertOk()
            ->assertJsonPath('data.categorias_destacadas.0.nombre', 'Alumbrado');

        $this->como($token)->patchJson("/api/v1/admin/servicios/{$serviceId}", [
            'tipo' => 'Mantenimiento',
            'costo' => 225,
        ])->assertOk()
            ->assertJsonPath('data.tipo', 'Mantenimiento')
            ->assertJsonPath('data.costo', 225);

        $this->getJson('/api/v1/client/catalogo')
            ->assertOk()
            ->assertJsonPath('data.0.tipo', 'Mantenimiento')
            ->assertJsonPath('data.0.costo', 225);
        $this->getJson('/api/v1/client/secciones')
            ->assertOk()
            ->assertJsonPath('data.categorias_destacadas.0.nombre', 'Mantenimiento');

        $this->como($token)->patchJson("/api/v1/admin/servicios/{$serviceId}", [
            'estado' => false,
        ])->assertOk()
            ->assertJsonPath('data.estado', false);

        $this->getJson('/api/v1/client/catalogo')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/client/secciones')
            ->assertOk()
            ->assertJsonPath('data.total_servicios', 0)
            ->assertJsonPath('data.categorias_destacadas', []);

        $this->assertDatabaseHas('servicios', [
            'id_servicio' => $serviceId,
            'costo' => 225,
            'estado' => false,
        ]);
    }

    public function test_solo_tokens_admin_pueden_gestionar_el_catalogo(): void
    {
        $this->getJson('/api/v1/admin/servicios')->assertUnauthorized();

        $this->postJson('/api/v1/client/register', [
            'nombre' => 'Cliente',
            'correo' => 'cliente-catalogo@test.com',
            'password' => 'password123',
        ])->assertCreated();
        $clientToken = $this->postJson('/api/v1/client/login', [
            'correo' => 'cliente-catalogo@test.com',
            'password' => 'password123',
        ])->assertOk()->json('data.token');

        $this->como($clientToken)->getJson('/api/v1/admin/servicios')->assertForbidden();
        $this->como($clientToken)->postJson('/api/v1/admin/servicios', [])->assertForbidden();
    }

    public function test_rechaza_precios_invalidos(): void
    {
        $token = $this->adminToken();

        $this->como($token)->postJson('/api/v1/admin/servicios', [
            'nombre' => 'Servicio inválido',
            'tipo' => 'Pruebas',
            'costo' => -5,
            'estado' => true,
        ])->assertStatus(422)
            ->assertJsonStructure(['errors' => ['costo']]);
    }
}
