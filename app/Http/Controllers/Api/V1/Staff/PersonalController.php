<?php

namespace App\Http\Controllers\Api\V1\Staff;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Models\Reporte;
use App\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Throwable;

class PersonalController extends Controller
{
    use ApiResponse;

    private const RELACIONES_REPORTE = ['usuario:id_usuario,nombre', 'categoria', 'evidencias'];

    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'correo' => 'required|email',
            'password' => 'required|string',
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        try {
            $usuario = Usuario::where('correo', $request->input('correo'))->first();

            if (! $usuario || ! Hash::check($request->input('password'), $usuario->password ?? '')) {
                return $this->error('Las credenciales son incorrectas.', 401);
            }
            if (! $usuario->estado) {
                return $this->error('La cuenta está desactivada.', 403);
            }
            if ($usuario->esAdministrador()) {
                return $this->error('El acceso de personal es independiente del acceso administrativo.', 403);
            }

            $roles = $this->rolesPersonal($usuario);
            if ($roles->isEmpty()) {
                return $this->error('Esta cuenta no tiene un rol de personal con categorías asignadas.', 403);
            }

            $token = $usuario->createToken('staff-token', ['staff'])->plainTextToken;

            return $this->success('Inicio de sesión de personal correcto.', [
                'token' => $token,
                'token_type' => 'Bearer',
                'usuario' => $this->perfilPersonal($usuario, $roles),
            ]);
        } catch (Throwable $e) {
            return $this->serverError($e, 'staff.login');
        }
    }

    public function perfil(Request $request)
    {
        try {
            $usuario = $request->user();
            $roles = $this->rolesPersonal($usuario);

            if ($roles->isEmpty()) {
                return $this->error('Esta cuenta ya no tiene categorías asignadas para consultar.', 403);
            }

            return $this->success(
                'Perfil de personal consultado correctamente.',
                $this->perfilPersonal($usuario, $roles)
            );
        } catch (Throwable $e) {
            return $this->serverError($e, 'staff.perfil');
        }
    }

    public function logout(Request $request)
    {
        try {
            $request->user()->currentAccessToken()->delete();

            return $this->success('Sesión de personal cerrada correctamente.');
        } catch (Throwable $e) {
            return $this->serverError($e, 'staff.logout');
        }
    }

    public function reportes(Request $request)
    {
        try {
            $categoryIds = $this->categoryIds($request->user());
            $reportes = Reporte::with(self::RELACIONES_REPORTE)
                ->whereIn('id_categoria', $categoryIds)
                ->orderByDesc('fecha_reporte')
                ->get();

            return $this->success('Reportes de las categorías asignadas consultados correctamente.', $reportes);
        } catch (Throwable $e) {
            return $this->serverError($e, 'staff.reportes.index');
        }
    }

    public function reporte(Request $request, $id)
    {
        if ($invalido = $this->idInvalido($id)) {
            return $invalido;
        }

        try {
            $categoryIds = $this->categoryIds($request->user());
            $reporte = Reporte::with(self::RELACIONES_REPORTE)
                ->whereIn('id_categoria', $categoryIds)
                ->find($id);

            if (! $reporte) {
                return $this->notFound('El reporte solicitado no existe o no pertenece a tus categorías asignadas.');
            }

            return $this->success('Reporte consultado correctamente.', $reporte);
        } catch (Throwable $e) {
            return $this->serverError($e, 'staff.reportes.show');
        }
    }

    private function rolesPersonal(Usuario $usuario)
    {
        return $usuario->rolesPersonal()
            ->with('categorias:id_categoria,nombre')
            ->orderBy('roles.nombre')
            ->get();
    }

    private function categoryIds(Usuario $usuario): array
    {
        return $this->rolesPersonal($usuario)
            ->flatMap(function ($role) {
                return $role->categorias->pluck('id_categoria');
            })
            ->unique()
            ->values()
            ->all();
    }

    private function perfilPersonal(Usuario $usuario, $roles): array
    {
        $categorias = $roles
            ->flatMap(function ($role) {
                return $role->categorias;
            })
            ->unique('id_categoria')
            ->values()
            ->map(function ($categoria) {
                return [
                    'id_categoria' => $categoria->id_categoria,
                    'nombre' => $categoria->nombre,
                ];
            });

        return [
            'id' => $usuario->id_usuario,
            'id_usuario' => $usuario->id_usuario,
            'nombre' => $usuario->nombre,
            'correo' => $usuario->correo,
            'roles' => $roles->pluck('nombre')->values(),
            'categorias' => $categorias,
            'area' => 'personal',
        ];
    }
}
