<?php

namespace App\Http\Controllers\Api\V1\Client;

use App\Http\Controllers\Controller;
use App\Http\Requests\ClientLoginRequest;
use App\Http\Requests\ClientRegisterRequest;
use App\Http\Resources\UsuarioResource;
use App\Http\Traits\ApiResponse;
use App\Models\Autenticacion;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class ClientAuthController extends Controller
{
    use ApiResponse;

    // POST /api/v1/client/register
    public function register(ClientRegisterRequest $request)
    {
        try {
            $data = $request->validated();

            $usuario = DB::transaction(function () use ($data) {
                $usuario = Usuario::create([
                    'nombre'         => $data['nombre'],
                    'correo'         => $data['correo'],
                    'password'       => $data['password'], // el cast "hashed" lo cifra
                    'fecha_registro' => now(),
                    'estado'         => true,
                ]);

                // El rol Cliente se asigna automáticamente (el cliente no puede elegirlo)
                $rol = Rol::firstOrCreate(
                    ['nombre' => 'Cliente'],
                    ['descripcion' => 'Usuario final del sistema']
                );
                $usuario->roles()->attach($rol->id_rol);

                return $usuario;
            });

            return $this->success(
                'Cliente registrado correctamente.',
                (new UsuarioResource($usuario->load('roles')))->resolve(),
                201
            );
        } catch (Throwable $e) {
            return $this->serverError($e, 'client.register');
        }
    }

    // POST /api/v1/client/login
    public function login(ClientLoginRequest $request)
    {
        try {
            $usuario = Usuario::where('correo', $request->input('correo'))->first();

            if (!$usuario || !Hash::check($request->input('password'), $usuario->password ?? '')) {
                return $this->error('Las credenciales son incorrectas.', 401);
            }

            if (!$usuario->estado) {
                return $this->error('La cuenta está desactivada.', 403);
            }

            if (!$usuario->esCliente()) {
                return $this->error('Esta cuenta no tiene acceso al área de clientes.', 403);
            }

            $token = $usuario->createToken('client-token', ['client'])->plainTextToken;

            return $this->success('Inicio de sesión correcto.', [
                'token'      => $token,
                'token_type' => 'Bearer',
                'usuario'    => (new UsuarioResource($usuario->load('roles')))->resolve(),
            ]);
        } catch (Throwable $e) {
            return $this->serverError($e, 'client.login');
        }
    }

    // POST /api/v1/client/auth/google   { credential: <ID token de Google Identity Services> }
    // Verifica el ID token con Google, crea/vincula la cuenta local y emite un token Sanctum.
    public function google(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'credential' => 'required|string|max:4096',
        ]);

        if ($validator->fails()) {
            return $this->validationError($validator);
        }

        $clientId = (string) config('services.google.client_id');
        if ($clientId === '') {
            return $this->error('El inicio de sesión con Google no está configurado en el servidor.', 503);
        }

        try {
            $response = Http::timeout(10)->get('https://oauth2.googleapis.com/tokeninfo', [
                'id_token' => $request->input('credential'),
            ]);
        } catch (ConnectionException) {
            return $this->error('No fue posible comunicarse con Google. Intenta de nuevo.', 503);
        }

        if (! $response->successful()) {
            return $this->error('La credencial de Google no es válida o expiró.', 401);
        }

        $perfil = $response->json() ?? [];
        $emisorValido = in_array($perfil['iss'] ?? null, ['accounts.google.com', 'https://accounts.google.com'], true);
        $audienciaValida = hash_equals($clientId, (string) ($perfil['aud'] ?? ''));
        $correoVerificado = filter_var($perfil['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $vigente = (int) ($perfil['exp'] ?? 0) > time();

        if (! $emisorValido || ! $audienciaValida || ! $correoVerificado || ! $vigente || empty($perfil['sub']) || empty($perfil['email'])) {
            return $this->error('La credencial de Google no es válida para esta aplicación.', 401);
        }

        try {
            $usuario = DB::transaction(function () use ($perfil) {
                $usuario = Usuario::where('google_id', $perfil['sub'])->first()
                    ?? Usuario::where('correo', $perfil['email'])->first();

                if (! $usuario) {
                    $usuario = Usuario::create([
                        'nombre'         => Str::limit($perfil['name'] ?? Str::before($perfil['email'], '@'), 100, ''),
                        'correo'         => $perfil['email'],
                        'password'       => null, // cuenta social: sin contraseña local
                        'fecha_registro' => now(),
                        'estado'         => true,
                    ]);

                    $rol = Rol::firstOrCreate(
                        ['nombre' => 'Cliente'],
                        ['descripcion' => 'Usuario final del sistema']
                    );
                    $usuario->roles()->attach($rol->id_rol);
                }

                $cambios = [];
                if (! $usuario->google_id) {
                    $cambios['google_id'] = $perfil['sub'];
                }
                if (! $usuario->avatar_url && ! empty($perfil['picture'])) {
                    $cambios['avatar_url'] = $perfil['picture'];
                }
                if ($cambios) {
                    $usuario->forceFill($cambios)->save();
                }

                Autenticacion::firstOrCreate(
                    ['id_usuario' => $usuario->id_usuario, 'proveedor' => 'google'],
                    ['identificador_externo' => $perfil['sub']]
                );

                return $usuario;
            });

            if (! $usuario->estado) {
                return $this->error('La cuenta está desactivada.', 403);
            }

            if (! $usuario->esCliente()) {
                return $this->error('Esta cuenta no tiene acceso al área de clientes.', 403);
            }

            $token = $usuario->createToken('client-google-token', ['client'])->plainTextToken;

            return $this->success('Inicio de sesión con Google correcto.', [
                'token'      => $token,
                'token_type' => 'Bearer',
                'usuario'    => (new UsuarioResource($usuario->load('roles')))->resolve(),
            ]);
        } catch (Throwable $e) {
            return $this->serverError($e, 'client.google');
        }
    }

    // POST /api/v1/client/logout  (auth:sanctum)
    public function logout(Request $request)
    {
        try {
            // Revoca únicamente el token con el que se hizo la petición
            $request->user()->currentAccessToken()->delete();

            return $this->success('Sesión cerrada correctamente.');
        } catch (Throwable $e) {
            return $this->serverError($e, 'client.logout');
        }
    }
}
