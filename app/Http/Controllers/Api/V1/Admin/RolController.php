<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Traits\ApiResponse;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

class RolController extends Controller
{
    use ApiResponse;

    private const ROLES_RESERVADOS = [Rol::ADMINISTRADOR, Rol::CLIENTE];

    public function index()
    {
        try {
            $roles = Rol::whereNotIn('nombre', self::ROLES_RESERVADOS)
                ->with([
                    'categorias:id_categoria,nombre',
                    'usuarios:id_usuario,nombre,correo',
                ])
                ->orderBy('nombre')
                ->get();

            return $this->success('Roles de personal consultados correctamente.', $roles);
        } catch (Throwable $e) {
            return $this->serverError($e, 'admin.roles.index');
        }
    }

    public function usuarios()
    {
        try {
            $usuarios = Usuario::whereDoesntHave('roles', function ($query) {
                $query->where('nombre', Rol::ADMINISTRADOR);
            })
                ->with('roles:id_rol,nombre')
                ->orderBy('nombre')
                ->get(['id_usuario', 'nombre', 'correo']);

            return $this->success('Usuarios disponibles consultados correctamente.', $usuarios);
        } catch (Throwable $e) {
            return $this->serverError($e, 'admin.roles.usuarios');
        }
    }

    public function store(Request $request)
    {
        $validated = $this->validatedRole($request);
        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        try {
            $role = DB::transaction(function () use ($validated) {
                $role = Rol::create([
                    'nombre' => trim($validated['nombre']),
                    'descripcion' => $validated['descripcion'] ?? null,
                ]);
                $role->categorias()->sync($validated['categorias']);

                return $role;
            });

            return $this->success(
                'Rol de personal creado correctamente.',
                $this->loadRole($role->id_rol),
                201
            );
        } catch (Throwable $e) {
            return $this->serverError($e, 'admin.roles.store');
        }
    }

    public function update(Request $request, $id)
    {
        if ($invalido = $this->idInvalido($id)) {
            return $invalido;
        }

        $role = $this->findCustomRole($id);
        if (! $role) {
            return $this->notFound('El rol de personal solicitado no existe.');
        }

        $validated = $this->validatedRole($request, $role);
        if ($validated instanceof JsonResponse) {
            return $validated;
        }

        try {
            DB::transaction(function () use ($role, $validated) {
                $attributes = array_intersect_key($validated, array_flip(['nombre', 'descripcion']));
                if (array_key_exists('nombre', $attributes)) {
                    $attributes['nombre'] = trim($attributes['nombre']);
                }
                $role->update($attributes);

                if (array_key_exists('categorias', $validated)) {
                    $role->categorias()->sync($validated['categorias']);
                }
            });

            return $this->success(
                'Rol de personal actualizado correctamente.',
                $this->loadRole($role->id_rol)
            );
        } catch (Throwable $e) {
            return $this->serverError($e, 'admin.roles.update');
        }
    }

    public function destroy($id)
    {
        if ($invalido = $this->idInvalido($id)) {
            return $invalido;
        }

        $role = $this->findCustomRole($id);
        if (! $role) {
            return $this->notFound('El rol de personal solicitado no existe.');
        }

        try {
            DB::transaction(function () use ($role) {
                $role->usuarios()->detach();
                $role->categorias()->detach();
                $role->delete();
            });

            return $this->success('Rol de personal eliminado correctamente.');
        } catch (Throwable $e) {
            return $this->serverError($e, 'admin.roles.destroy');
        }
    }

    public function agregarUsuario(Request $request, $id)
    {
        if ($invalido = $this->idInvalido($id)) {
            return $invalido;
        }

        $role = $this->findCustomRole($id);
        if (! $role) {
            return $this->notFound('El rol de personal solicitado no existe.');
        }

        $validator = Validator::make($request->all(), [
            'id_usuario' => 'required|integer|exists:usuarios,id_usuario',
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $usuario = Usuario::find($validator->validated()['id_usuario']);
        if ($usuario->esAdministrador()) {
            return $this->error('No se puede asignar un administrador a un rol de personal.', 403);
        }

        try {
            $role->usuarios()->syncWithoutDetaching([$usuario->id_usuario]);

            return $this->success(
                'Usuario agregado al rol correctamente.',
                $this->loadRole($role->id_rol)
            );
        } catch (Throwable $e) {
            return $this->serverError($e, 'admin.roles.agregar-usuario');
        }
    }

    public function quitarUsuario($id, $idUsuario)
    {
        if ($invalido = $this->idInvalido($id)) {
            return $invalido;
        }
        if ($invalido = $this->idInvalido($idUsuario)) {
            return $invalido;
        }

        $role = $this->findCustomRole($id);
        if (! $role) {
            return $this->notFound('El rol de personal solicitado no existe.');
        }

        try {
            $role->usuarios()->detach($idUsuario);

            return $this->success(
                'Usuario retirado del rol correctamente.',
                $this->loadRole($role->id_rol)
            );
        } catch (Throwable $e) {
            return $this->serverError($e, 'admin.roles.quitar-usuario');
        }
    }

    private function validatedRole(Request $request, ?Rol $role = null): array|JsonResponse
    {
        if ($request->has('nombre')) {
            $request->merge(['nombre' => trim((string) $request->input('nombre'))]);
        }

        $uniqueName = Rule::unique('roles', 'nombre');
        if ($role) {
            $uniqueName->ignore($role->id_rol, 'id_rol');
        }

        $validator = Validator::make($request->all(), [
            'nombre' => [$role ? 'sometimes' : 'required', 'string', 'max:50', $uniqueName],
            'descripcion' => [$role ? 'sometimes' : 'nullable', 'nullable', 'string', 'max:255'],
            'categorias' => [$role ? 'sometimes' : 'required', 'array', 'min:1'],
            'categorias.*' => ['integer', 'distinct', 'exists:categorias_reporte,id_categoria'],
        ]);
        $validator->after(function ($validator) use ($request) {
            $nombre = mb_strtolower(trim((string) $request->input('nombre')));
            if (in_array($nombre, ['administrador', 'cliente'], true)) {
                $validator->errors()->add('nombre', 'Este nombre está reservado para un rol del sistema.');
            }
        });

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        return $validator->validated();
    }

    private function findCustomRole($id): ?Rol
    {
        return Rol::whereNotIn('nombre', self::ROLES_RESERVADOS)->find($id);
    }

    private function loadRole(int $id): Rol
    {
        return Rol::whereKey($id)
            ->with(['categorias:id_categoria,nombre', 'usuarios:id_usuario,nombre,correo'])
            ->firstOrFail();
    }
}
