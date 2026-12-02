<?php

use App\Http\Controllers\Api\V1\Admin\AdminAuthController;
use App\Http\Controllers\Api\V1\Admin\RolController;
use App\Http\Controllers\Api\V1\Admin\ServicioAdminController;
use App\Http\Controllers\Api\V1\CategoriaReporteController;
use App\Http\Controllers\Api\V1\Client\ClientApartadoController;
use App\Http\Controllers\Api\V1\Client\ClientAuthController;
use App\Http\Controllers\Api\V1\Client\ClientCatalogoController;
use App\Http\Controllers\Api\V1\Client\ClientFavoritoController;
use App\Http\Controllers\Api\V1\Client\ClientGuestDataSyncController;
use App\Http\Controllers\Api\V1\Client\ClientPagoController;
use App\Http\Controllers\Api\V1\Client\ClientPedidoController;
use App\Http\Controllers\Api\V1\Client\ClientPerfilController;
use App\Http\Controllers\Api\V1\Client\ClientReservacionController;
use App\Http\Controllers\Api\V1\Client\ClientSolicitudController;
use App\Http\Controllers\Api\V1\EvidenciaController;
use App\Http\Controllers\Api\V1\ReporteController;
use App\Http\Middleware\VerifyRecaptcha;
use App\Http\Controllers\Api\V1\Staff\PersonalController;
use Illuminate\Support\Facades\Route;

// Laravel agrega automáticamente el prefijo /api, por lo que las rutas quedan en /api/v1/...
Route::prefix('v1')->group(function () {

    // Prueba de funcionamiento
    Route::get('/prueba', function () {
        return response()->json([
            'success' => true,
            'message' => 'La API de CivicaMap está funcionando.',
            'data' => null,
            'errors' => null,
        ]);
    });

    // ------------------------------------------------------------------
    // Lectura pública para el mapa ciudadano (solo GET; nunca escritura)
    // ------------------------------------------------------------------
    Route::apiResource('categorias', CategoriaReporteController::class)
        ->parameters(['categorias' => 'id'])
        ->only(['index', 'show']);
    Route::apiResource('reportes', ReporteController::class)
        ->parameters(['reportes' => 'id'])
        ->only(['index', 'show']);

    // Un usuario autenticado (cliente) puede registrar un reporte y su evidencia
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('reportes', [ReporteController::class, 'store']);
        Route::post('evidencias', [EvidenciaController::class, 'store']);
    });

    // ------------------------------------------------------------------
    // Área administrativa: /api/v1/admin/...
    // Protección auth:sanctum REACTIVADA (Actividad 5.2): sin un token Bearer
    // válido la API responde 401; con un token sin la habilidad "admin" responde 403.
    // ------------------------------------------------------------------
    Route::prefix('admin')->group(function () {

        // Pública: aquí se obtiene el token
        Route::post('login', [AdminAuthController::class, 'login'])->middleware('throttle:10,1');

        // Privadas: requieren Bearer token de Sanctum con habilidad "admin"
        Route::middleware(['auth:sanctum', 'abilities:admin'])->group(function () {
            Route::post('logout', [AdminAuthController::class, 'logout']);
            Route::get('perfil', [AdminAuthController::class, 'perfil']);

            Route::apiResource('categorias', CategoriaReporteController::class)->parameters(['categorias' => 'id']);
            Route::apiResource('reportes', ReporteController::class)->parameters(['reportes' => 'id']);
            Route::apiResource('evidencias', EvidenciaController::class)->parameters(['evidencias' => 'id']);
            Route::apiResource('servicios', ServicioAdminController::class)
                ->parameters(['servicios' => 'id'])
                ->only(['index', 'store', 'update']);

            // Imagen del servicio en Cloudinary (multipart/form-data)
            Route::post('servicios/{id}/imagen', [ServicioAdminController::class, 'imagen']);

            // Reemplazar la imagen de una evidencia (multipart/form-data)
            Route::post('evidencias/{id}/imagen', [EvidenciaController::class, 'reemplazarImagen']);
        });
    });

    // Transacciones y consultas por usuario: siempre se valida la propiedad del token.
    Route::middleware('auth:sanctum')->group(function () {
        Route::post('pagos/procesar', [ClientPagoController::class, 'procesar'])->middleware(VerifyRecaptcha::class);
        Route::get('pagos/usuario/{id}', [ClientPagoController::class, 'historial']);
        Route::post('pedidos', [ClientPedidoController::class, 'store']);
        Route::get('pedidos/usuario/{id}', [ClientPedidoController::class, 'indexForUser']);

        Route::get('apartados/usuario/{id}', [ClientApartadoController::class, 'indexForUser']);
        Route::post('apartados/usuario/{id}', [ClientApartadoController::class, 'storeForUser']);
        Route::post('apartados', [ClientApartadoController::class, 'store']);
        Route::patch('apartados/{id}/cancelar', [ClientApartadoController::class, 'cancel']);

        Route::get('reservaciones/usuario/{id}', [ClientReservacionController::class, 'indexForUser']);
        Route::post('reservaciones/usuario/{id}', [ClientReservacionController::class, 'storeForUser']);
        Route::post('reservaciones', [ClientReservacionController::class, 'store']);
    });

    // ------------------------------------------------------------------
    // Área del cliente: /api/v1/client/...
    // ------------------------------------------------------------------
    Route::prefix('client')->group(function () {

        // Públicas
        Route::post('register', [ClientAuthController::class, 'register'])->middleware(VerifyRecaptcha::class);
        Route::post('auth/google', [ClientAuthController::class, 'google'])->middleware('throttle:20,1');
        Route::post('login', [ClientAuthController::class, 'login'])->middleware('throttle:10,1');
        Route::get('catalogo', [ClientCatalogoController::class, 'index']);
        Route::get('catalogo/{id}', [ClientCatalogoController::class, 'show']);
        Route::get('secciones', [ClientCatalogoController::class, 'secciones']);

        // Privadas: requieren Bearer token de Sanctum
        Route::middleware('auth:sanctum')->group(function () {
            Route::post('logout', [ClientAuthController::class, 'logout']);

            Route::post('sync-guest-data', [ClientGuestDataSyncController::class, 'store']);

            Route::get('favoritos', [ClientFavoritoController::class, 'index']);
            Route::post('favoritos', [ClientFavoritoController::class, 'store']);
            Route::delete('favoritos/{id}', [ClientFavoritoController::class, 'destroy']);

            Route::get('perfil', [ClientPerfilController::class, 'show']);
            Route::match(['put', 'patch'], 'perfil', [ClientPerfilController::class, 'update']);
            Route::post('perfil/avatar', [ClientPerfilController::class, 'avatar']);
            Route::delete('perfil/avatar', [ClientPerfilController::class, 'eliminarAvatar']);

            Route::get('mis-registros', [ClientSolicitudController::class, 'index']);
            Route::post('mis-registros', [ClientSolicitudController::class, 'store']);
            Route::get('mis-registros/{id}', [ClientSolicitudController::class, 'show']);
            Route::match(['put', 'patch'], 'mis-registros/{id}', [ClientSolicitudController::class, 'update']);
            Route::delete('mis-registros/{id}', [ClientSolicitudController::class, 'destroy']);
        });
    });

    // ------------------------------------------------------------------
    // Área de personal: lectura limitada a las categorías de sus roles
    // ------------------------------------------------------------------
    Route::prefix('staff')->group(function () {
        Route::post('login', [PersonalController::class, 'login'])->middleware('throttle:10,1');

        Route::middleware(['auth:sanctum', 'abilities:staff'])->group(function () {
            Route::post('logout', [PersonalController::class, 'logout']);
            Route::get('perfil', [PersonalController::class, 'perfil']);
            Route::get('reportes', [PersonalController::class, 'reportes']);
            Route::get('reportes/{id}', [PersonalController::class, 'reporte']);
        });
    });

    // Gestión de roles y personal, exclusiva para tokens administrativos
    Route::prefix('admin')->middleware(['auth:sanctum', 'abilities:admin'])->group(function () {
        Route::get('roles', [RolController::class, 'index']);
        Route::post('roles', [RolController::class, 'store']);
        Route::patch('roles/{id}', [RolController::class, 'update']);
        Route::delete('roles/{id}', [RolController::class, 'destroy']);
        Route::get('usuarios', [RolController::class, 'usuarios']);
        Route::post('roles/{id}/usuarios', [RolController::class, 'agregarUsuario']);
        Route::delete('roles/{id}/usuarios/{idUsuario}', [RolController::class, 'quitarUsuario']);
    });
});
