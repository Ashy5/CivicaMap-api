# CivicaMap – API REST (Laravel 12)

API RESTful de CivicaMap. Este proyecto es **solo backend**: no contiene vistas, rutas web ni assets de front-end.
El front-end vive en un proyecto separado y consume esta API mediante HTTP/JSON.

Recursos implementados: la API administrativa (categorias, reportes, evidencias) vive bajo `/api/v1/admin` y desde la **Actividad 5.2 está protegida con `auth:sanctum`**; el área del cliente (`/client`) también usa Sanctum.

| Recurso    | Descripción                                        |
|------------|----------------------------------------------------|
| categorias | Categorías de reportes                             |
| reportes   | Reportes ciudadanos (con usuario, categoría y evidencias) |
| evidencias | Imágenes asociadas a un reporte (carga y consulta) |

## Instalación

```bash
composer install
cp .env.example .env          # en Windows: copy .env.example .env
php artisan key:generate
# Crear la base de datos "civicamap" en MySQL y ajustar DB_* en .env
php artisan migrate
php artisan db:seed           # datos de ejemplo (usuario, categorías, un reporte)
php artisan storage:link      # IMPORTANTE: habilita las URLs públicas de las imágenes
php artisan serve             # http://localhost:8000
```

Para permitir que el frontend Vite consuma la API desde otro origen, configura
`FRONTEND_URL` en el `.env` del backend (por defecto permite
`http://localhost:5173` y `http://127.0.0.1:5173`). Puede ser una lista de
orígenes separados por comas. En producción, indica el origen público del
frontend. La autenticación usa tokens Bearer, por lo que CORS no requiere
cookies ni credenciales compartidas.

Si la API devuelve 500 al consultar datos con MySQL, verifica que `pdo_mysql`
esté habilitado en el PHP que ejecuta Artisan, que el servicio MySQL esté activo
y que exista la base configurada en `DB_DATABASE` antes de ejecutar `php artisan migrate`.

Verificación: `GET http://localhost:8000/api/v1/prueba`

## Configuración de imágenes

- Las imágenes se guardan en `storage/app/public/evidencias` (disco `public`) con un nombre aleatorio.
- En la base de datos se guarda la **ruta** (`ruta_archivo`, ej. `evidencias/abc123.jpg`).
- La API devuelve además la **URL pública** (`url`, ej. `http://localhost:8000/storage/evidencias/abc123.jpg`), que solo funciona si ejecutó `php artisan storage:link`.
- Formatos permitidos: jpg, jpeg, png, webp. Tamaño máximo: 2 MB.
- Verifique que `upload_max_filesize` y `post_max_size` de `php.ini` sean ≥ 2 MB. Si una solicitud excede `post_max_size`, la API responde 413 en JSON.
- La carga se hace con `multipart/form-data`.

## Área administrativa (Sanctum) – `/api/v1/admin`  *(Actividad 5.2)*

Todas las rutas, salvo el login, están dentro del grupo `auth:sanctum` + `abilities:admin` (ver `routes/api.php`).
Sin token válido responden **401**; con un token válido que no es de administrador (p. ej. uno de cliente) responden **403**.

| Método | Endpoint                         | Acceso | Descripción |
|--------|----------------------------------|--------|-------------|
| POST   | /admin/login                     | Público (throttle 10/min) | Credenciales `correo` + `password`; devuelve `token`, `token_type` y `usuario` (con `roles`). Solo cuentas activas con rol *Administrador* |
| POST   | /admin/logout                    | Token admin | Revoca (borra de `personal_access_tokens`) el token usado en la petición |
| GET    | /admin/perfil                    | Token admin | Perfil del administrador autenticado |
| GET/POST | /admin/categorias, /admin/reportes, /admin/evidencias | Token admin | Consultar colección / crear (evidencias: multipart con `archivo`) |
| GET/PUT/PATCH/DELETE | /admin/{recurso}/{id} | Token admin | Consultar / reemplazar / actualizar parcialmente / eliminar |
| POST   | /admin/evidencias/{id}/imagen    | Token admin | Reemplazar la imagen (multipart, campo `archivo`) |
| GET/POST | /admin/servicios | Token admin | Consultar todos los servicios / agregar uno al catálogo |
| PATCH | /admin/servicios/{id} | Token admin | Editar nombre, descripción, tipo/sección, precio (`costo`) o disponibilidad (`estado`) |

Encabezado requerido en las rutas protegidas: `Authorization: Bearer <token>` (más `Accept: application/json`).
Administrador de prueba del seeder: `admin@civicamap.test` / `password123`.

### Roles de personal y acceso limitado por categoría

Después de actualizar el código, aplica la migración y agrega las categorías sin volver a sembrar reportes de ejemplo:

```bash
php artisan migrate
php artisan db:seed --class=CategoriaReporteSeeder
```

La migración crea `rol_categoria`. El seeder es idempotente y agrega las categorías `Pelea vecinal` y `Jardinería` (además de asegurar las categorías base); no crea usuarios ni reportes.

| Método | Endpoint | Acceso | Descripción |
|--------|----------|--------|-------------|
| GET | `/admin/roles` | Token admin | Lista los roles de personal, sus categorías e integrantes |
| POST | `/admin/roles` | Token admin | Crea un rol con `nombre`, `descripcion` y al menos una categoría (`categorias: [id, ...]`) |
| PATCH / DELETE | `/admin/roles/{id}` | Token admin | Actualiza o elimina un rol de personal; roles `Administrador` y `Cliente` están reservados |
| GET | `/admin/usuarios` | Token admin | Lista cuentas existentes que pueden agregarse (excluye administradores) |
| POST | `/admin/roles/{id}/usuarios` | Token admin | Agrega un usuario existente usando `id_usuario` |
| DELETE | `/admin/roles/{id}/usuarios/{idUsuario}` | Token admin | Quita a un usuario del rol |
| POST | `/staff/login` | Público, throttle 10/min | Inicia sesión de personal; emite token Sanctum con habilidad `staff` |
| GET | `/staff/perfil` | Token staff | Devuelve roles y categorías vigentes |
| GET | `/staff/reportes`, `/staff/reportes/{id}` | Token staff | Solo lectura; lista y detalle se filtran en servidor por las categorías del personal |
| POST | `/staff/logout` | Token staff | Revoca el token actual |

El personal inicia sesión desde `#/personal/login`; sus reportes aparecen en `#/personal/reportes`. No se exponen rutas de escritura para el personal. Sus tokens no tienen la habilidad `admin`, y los roles de sistema no se pueden administrar desde el panel de roles.

El catálogo público de servicios en `/client/catalogo` solo incluye servicios con `estado=true`. Los apartados públicos se derivan de los valores `tipo` de los servicios activos; desactivar un servicio lo oculta sin eliminar el historial de solicitudes.

> **PUT/PATCH con archivos:** PHP no procesa `multipart/form-data` en PUT/PATCH. Para cambiar la imagen use
> `POST /admin/evidencias/{id}/imagen`.

### Rutas históricas (sin prefijo `admin`) que se conservan para el sitio público

| Método | Endpoint                        | Acceso  | Motivo |
|--------|---------------------------------|---------|--------|
| GET    | /categorias, /reportes, /{recurso}/{id} | Público | Mapa/listado ciudadano (**solo lectura**) |
| POST   | /reportes, /evidencias          | Token (cualquier usuario autenticado) | Un ciudadano registra su reporte y evidencia |

Cualquier otra operación de escritura en esas rutas (PUT/PATCH/DELETE) ya no existe: responde 405.

### Ejemplos de campos

- **categorias:** `nombre` (obligatorio, máx. 80), `descripcion` (opcional, máx. 255), `estado` (boolean).
- **reportes:** `id_usuario`, `id_categoria`, `descripcion`, `latitud_aprox` y `longitud_aprox` (opcionales), `fecha_reporte`, `estado`, `anonimizado`.
- **evidencias:** `id_reporte`, `archivo` (imagen).

### Pruebas rápidas con curl

```bash
# 1) Sin token -> 401
curl -i -H "Accept: application/json" http://localhost:8000/api/v1/admin/reportes

# 2) Login -> token
curl -s -X POST http://localhost:8000/api/v1/admin/login -H "Accept: application/json" \
     -H "Content-Type: application/json" -d '{"correo":"admin@civicamap.test","password":"password123"}'

# 3) Con token -> 200
curl -s -H "Accept: application/json" -H "Authorization: Bearer <TOKEN>" http://localhost:8000/api/v1/admin/reportes

# 4) Logout (revoca el token) y reintento -> 401
curl -s -X POST -H "Accept: application/json" -H "Authorization: Bearer <TOKEN>" http://localhost:8000/api/v1/admin/logout
```

## Área del cliente (Sanctum) – `/api/v1/client`

Autenticación por Bearer token (Laravel Sanctum). Cada cliente solo accede a sus propios datos (Policy/Gate + Eloquent Scope).
Catálogo = `servicios`; "mis-registros" = `solicitudes` del cliente.

| Método    | Endpoint                          | Acceso   | Descripción |
|-----------|-----------------------------------|----------|-------------|
| POST      | /client/register                  | Público  | Registra un cliente (rol Cliente automático) |
| POST      | /client/login                     | Público  | Devuelve el token Bearer |
| POST      | /client/logout                    | Token    | Revoca el token actual |
| GET       | /client/catalogo, /catalogo/{id}  | Público  | Catálogo de servicios activos y detalle |
| GET       | /client/secciones                 | Público  | Contadores, categorías destacadas y aviso dinámico |
| GET/PUT/PATCH | /client/perfil                | Token    | Perfil del cliente autenticado |
| GET/POST  | /client/mis-registros             | Token    | Listar propios / crear (el dueño sale del token) |
| GET/PUT/PATCH/DELETE | /client/mis-registros/{id} | Token | Ver / modificar / cancelar solo si es propio (403 si no) |
| POST | /client/sync-guest-data | Token | Sincronizar favoritos y apartados de invitado; no modifica el carrito del frontend |
| POST | /pedidos | Token | Crear pedido usando `productos: [{catalogo_id, cantidad}]` |
| GET | /pedidos/usuario/{id} | Token | Listar pedidos propios (otro usuario: 403) |
| POST | /pagos/procesar | Token | Procesar un pago del pedido; monto y usuario se calculan desde el servidor |
| GET | /pagos/usuario/{id} | Token | Historial de pagos propios (otro usuario: 403) |
| GET/POST | /apartados/usuario/{id} | Token | Listar/crear apartados del usuario autenticado |
| POST | /apartados | Token | Crear apartado |
| PATCH | /apartados/{id}/cancelar | Token | Cancelar apartado propio |
| GET/POST | /reservaciones/usuario/{id} | Token | Listar/crear reservaciones del usuario autenticado |
| POST | /reservaciones | Token | Crear reservación; horario ocupado devuelve 409 |
| GET/POST/DELETE | /client/favoritos[/{id}] | Token | Listar, agregar idempotentemente y quitar favoritos propios |

Ejemplo de creación: `POST /client/mis-registros` con `{"observaciones":"...","servicios":[{"id_servicio":1,"cantidad":2}]}`.
Los pedidos reciben `productos: [{catalogo_id, cantidad}]` y opcionalmente `observaciones`/`payment_method` (`tarjeta`, `paypal` o `transferencia`); `pedido_detalles` contiene los precios fijados por el servidor. Los pagos se envían a `POST /pagos/procesar` con `pedido_id`, `metodo_pago` y, para el sandbox, `datos_pago.token` (`test_success`, `test_insufficient_funds`, `test_declined` o `test_gateway_error`). El monto, propietario y folio de transacción los determina Laravel. `GET /pagos/usuario/{id}` devuelve el historial propio. El sandbox local se configura con `PAYMENT_GATEWAY_PROVIDER=stripe_sandbox` sin `STRIPE_SECRET_KEY`; al configurar la clave secreta, Laravel llama a Stripe PaymentIntents y acepta un `payment_method_id` de Stripe (nunca datos crudos de tarjeta). Apartados reciben `catalogo_id`, `cantidad`, `fecha_limite` y `observaciones`; reservaciones reciben `catalogo_id`, `fecha` (YYYY-MM-DD), `hora` (HH:mm) y `observaciones`. Pedidos, apartados y reservaciones comparten `payment_method`, `payment_status`, `paid_at`, `bank_reference` y `transaction_confirmation`; pagos nuevos empiezan con `payment_status: "pendiente_pago"`, sin fecha, referencia ni confirmación. El endpoint `/client/sync-guest-data` recibe `favoritos: [{id, ...}]` y/o `apartados: [{id, cantidad, ...}]`; es idempotente y no sincroniza ni modifica el carrito del frontend.
Clientes de prueba del seeder: `clienteA@civicamap.test` y `clienteB@civicamap.test` (contraseña `password123`).
La colección de Postman está en `postman/CivicaMap_ClientAPI.postman_collection.json`.
Descripción del mecanismo y cuestionario: `docs/MECANISMO_Y_CUESTIONARIO.md`.

El cliente público independiente está en la carpeta hermana `public-client`
en el puerto `5173`. Las rutas de catálogo y secciones son públicas; CORS permite
por defecto los orígenes localhost `5173` y `5174`, sin cookies ni credenciales.
Los servicios admiten `imagen_principal`, `galeria` y `especificaciones`
(migración `2026_11_21_000001`); almacena los archivos en `storage/app/public` y
ejecuta `php artisan storage:link` para publicar las rutas generadas por la API.

## Formato de respuesta

Todas las respuestas (éxito y error) usan la misma estructura:

```json
{ "success": true, "message": "…", "data": {}, "errors": null }
```

| Código | Uso |
|--------|-----|
| 200 / 201 | Éxito / creado |
| 400 | Identificador inválido o solicitud incorrecta |
| 401 | Sin token, token inválido, revocado o expirado, o credenciales incorrectas |
| 403 | Registro de otro usuario (Policy/Gate), cuenta sin rol/desactivada o token sin la habilidad requerida (`admin`) |
| 404 | Registro o ruta inexistente |
| 405 | Método HTTP no permitido |
| 413 | Archivo o solicitud demasiado grande |
| 415 | Tipo de contenido no admitido |
| 422 | Errores de validación (`errors` contiene el detalle por campo) |
| 409 | Conflicto de disponibilidad para una reservación |
| 500 | Error interno (detalle solo en `storage/logs/laravel.log`) |

Los errores que ocurren antes de llegar al controlador (ruta inexistente, método no permitido, solicitud demasiado grande) también se devuelven en JSON, configurado en `bootstrap/app.php`.

## Pruebas

```bash
php artisan test
```

Para Postman: envíe siempre el encabezado `Accept: application/json`. Las rutas `/admin/*` (salvo login) y `/client/*` privadas requieren `Authorization: Bearer <token>`.
