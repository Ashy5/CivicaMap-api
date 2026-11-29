<?php

namespace Tests\Feature;

use App\Models\CategoriaReporte;
use App\Models\Reporte;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffRolesTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(string $correo, array $roles = []): Usuario
    {
        $usuario = Usuario::create([
            'nombre' => 'Usuario de prueba',
            'correo' => $correo,
            'password' => 'password123',
            'fecha_registro' => now(),
            'estado' => true,
        ]);

        foreach ($roles as $nombre) {
            $usuario->roles()->attach(Rol::firstOrCreate(['nombre' => $nombre])->id_rol);
        }

        return $usuario;
    }

    private function categoria(string $nombre): CategoriaReporte
    {
        return CategoriaReporte::create([
            'nombre' => $nombre,
            'descripcion' => null,
            'estado' => true,
        ]);
    }

    private function token(string $correo, string $password = 'password123', string $area = 'admin'): string
    {
        return $this->postJson("/api/v1/{$area}/login", [
            'correo' => $correo,
            'password' => $password,
        ])->assertOk()->json('data.token');
    }

    private function como(string $token): static
    {
        app('auth')->forgetGuards();

        return $this->withToken($token);
    }

    private function reporte(Usuario $usuario, CategoriaReporte $categoria): Reporte
    {
        return Reporte::create([
            'id_usuario' => $usuario->id_usuario,
            'id_categoria' => $categoria->id_categoria,
            'descripcion' => 'Reporte de prueba para validar permisos.',
            'latitud_aprox' => null,
            'longitud_aprox' => null,
            'fecha_reporte' => now(),
            'estado' => 'Recibido',
            'anonimizado' => true,
        ]);
    }

    public function test_admin_crea_rol_asigna_categoria_y_agrega_usuario_existente(): void
    {
        $admin = $this->usuario('admin@test.com', [Rol::ADMINISTRADOR]);
        $usuario = $this->usuario('personal@test.com', [Rol::CLIENTE]);
        $categoria = $this->categoria('Jardinería');
        $adminToken = $this->postJson('/api/v1/admin/login', [
            'correo' => 'admin@test.com',
            'password' => 'password123',
        ])->assertOk()->json('data.token');

        $roleId = $this->como($adminToken)->postJson('/api/v1/admin/roles', [
            'nombre' => 'Jardinería',
            'descripcion' => 'Personal de jardinería',
            'categorias' => [$categoria->id_categoria],
        ])->assertCreated()
            ->assertJsonPath('data.nombre', 'Jardinería')
            ->json('data.id_rol');

        $this->como($adminToken)->postJson("/api/v1/admin/roles/{$roleId}/usuarios", [
            'id_usuario' => $usuario->id_usuario,
        ])->assertOk()
            ->assertJsonPath('data.usuarios.0.id_usuario', $usuario->id_usuario)
            ->assertJsonPath('data.categorias.0.id_categoria', $categoria->id_categoria);

        $this->assertDatabaseHas('usuario_rol', [
            'id_usuario' => $usuario->id_usuario,
            'id_rol' => $roleId,
        ]);
    }

    public function test_roles_reservados_y_administradores_no_se_asignan_como_personal(): void
    {
        $admin = $this->usuario('admin@test.com', [Rol::ADMINISTRADOR]);
        $categoria = $this->categoria('Pelea vecinal');
        $token = $this->postJson('/api/v1/admin/login', [
            'correo' => 'admin@test.com',
            'password' => 'password123',
        ])->assertOk()->json('data.token');

        $this->como($token)->postJson('/api/v1/admin/roles', [
            'nombre' => 'Administrador',
            'categorias' => [$categoria->id_categoria],
        ])->assertStatus(422);

        $role = Rol::create(['nombre' => 'Seguridad', 'descripcion' => null]);
        $role->categorias()->attach($categoria->id_categoria);

        $this->como($token)->postJson("/api/v1/admin/roles/{$role->id_rol}/usuarios", [
            'id_usuario' => $admin->id_usuario,
        ])->assertStatus(403);
    }

    public function test_personal_solo_lee_detalle_y_listado_de_sus_categorias_sin_permiso_admin(): void
    {
        $usuario = $this->usuario('seguridad@test.com');
        $permitida = $this->categoria('Pelea vecinal');
        $noPermitida = $this->categoria('Jardinería');
        $role = Rol::create(['nombre' => 'Seguridad', 'descripcion' => null]);
        $role->categorias()->attach($permitida->id_categoria);
        $role->usuarios()->attach($usuario->id_usuario);
        $reportePermitido = $this->reporte($usuario, $permitida);
        $reporteNoPermitido = $this->reporte($usuario, $noPermitida);

        $login = $this->postJson('/api/v1/staff/login', [
            'correo' => 'seguridad@test.com',
            'password' => 'password123',
        ])->assertOk()
            ->assertJsonPath('data.usuario.area', 'personal')
            ->assertJsonPath('data.usuario.roles.0', 'Seguridad')
            ->assertJsonPath('data.usuario.categorias.0.nombre', 'Pelea vecinal');
        $staffToken = $login->json('data.token');

        $this->como($staffToken)->getJson('/api/v1/staff/reportes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id_reporte', $reportePermitido->id_reporte);

        $this->como($staffToken)->getJson("/api/v1/staff/reportes/{$reportePermitido->id_reporte}")
            ->assertOk();
        $this->como($staffToken)->getJson("/api/v1/staff/reportes/{$reporteNoPermitido->id_reporte}")
            ->assertNotFound();
        $this->como($staffToken)->getJson('/api/v1/admin/reportes')->assertStatus(403);
        $this->como($staffToken)->patchJson("/api/v1/staff/reportes/{$reportePermitido->id_reporte}", [
            'estado' => 'Atendido',
        ])->assertStatus(405);
    }
}
