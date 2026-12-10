# Estudiante A — Autenticación, OIDC y sesiones

Para el proveedor OIDC integrado y su despliegue actual, usa la [guía de Campus](OIDC-CAMPUS.md).
Los pasos de copia del documento histórico no se aplican sobre esa implementación.

## 1. Dependencias y llaves
```bash
composer install          # firebase/php-jwt ya está en composer.json
mkdir -p storage/oidc && cd storage/oidc
openssl genrsa -out private.pem 3072
openssl rsa -in private.pem -pubout -out public.pem && chmod 600 private.pem
# /storage/oidc/ ya está en .gitignore (NUNCA subir private.pem)
```
En Windows, si `openssl_pkey_new()` falla con «Cannot get key», define `OPENSSL_CONF` con la ruta de
`extras\ssl\openssl.cnf` de tu PHP (por ejemplo `C:\php\extras\ssl\openssl.cnf`). Lo usan las pruebas.

## 2. Archivos
- Copiar el contenido del zip respetando rutas. **Reemplazan** archivos existentes:
  `routes/api.php`, `bootstrap/app.php`, `frontend/src/router/index.js`, `frontend/src/services/httpClient.js`.
  Revisa el diff con `git diff` antes de commitear (solo añaden lo de A).
- Pegar `routes/web.oidc.snippet.php` al final de `routes/web.php` y borrar el snippet.

## 3. Configuración
**app/Providers/AppServiceProvider.php → boot()**
```php
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

RateLimiter::for('login', fn (Request $r) => [
    Limit::perMinute(20)->by($r->ip()),
    Limit::perMinute(5)->by(strtolower((string) $r->input('correo')) . '|' . $r->ip()),
]);
```
**config/cors.php** (imprescindible para la cookie)
```php
'paths' => ['api/*'],
'allowed_origins' => [env('PWA_URL', 'http://localhost:5173')],
'allowed_headers' => ['*'],
'supports_credentials' => true,
```
**config/app.php** → `'pwa_url' => env('PWA_URL', 'http://localhost:5173'),`

**.env / .env.example**
```
OIDC_ISSUER=http://localhost:8010
OIDC_AUDIENCE=campus-api
OIDC_KID=campus-2026-01
PWA_URL=http://localhost:5173
SESSION_DRIVER=redis      # en local puede quedarse en database
CACHE_STORE=redis         # idem
REDIS_HOST=redis
REDIS_PASSWORD=cambia-esto
```
**frontend `.env` / config.json**: `apiBaseUrl` = `http://localhost:8010/api/v1`

> ⚠️ En desarrollo abre la PWA y la API con **el mismo host** (`localhost` en ambos, no `127.0.0.1`
> en uno y `localhost` en otro): son "sitios" distintos y el navegador no envía la cookie SameSite=Lax.
> Los puertos distintos no importan. En producción usar subdominios del mismo dominio.

## 4. Base de datos y pruebas
```bash
php artisan migrate
php artisan db:seed --class=AuthSeeder      # admin@campus.test / Cambiar-Esto-123!
php artisan test --filter=AuthTest
```

## 5. Para el equipo
- **B** (integrado): `/api/v1/usuarios` usa `['jwt', 'rol:ADMIN']`. Al dar de baja (CU-06) o cambiar roles (CU-07),
  B despacha `UsuarioDadoDeBaja` / `RolesUsuarioActualizados`, y los listeners `RevocarSesionesAlDarDeBaja` y
  `RevocarSesionesAlCambiarRoles` llaman a `TokenService::revocarTodosDeUsuario()`.
- **Roles N:M** (CU-07): un usuario puede tener varios roles (tabla `usuario_rol`; ya no existe `usuarios.rol`).
  El JWT y `/auth/me` llevan `roles` (todos) y `rol` (el de menor `roles.prioridad`; ADMIN primero). El catálogo
  (institucionales y roles de cada grupo con prefijo `Gnn_`) está en la migración `2026_12_09_000001` y en
  `GET /usuarios/roles`; SOPORTE ya no existe. `rol:X` acepta si X está entre sus roles. Se usa `ADMIN`; el alias
  `ADMIN_IDP` se eliminó.
- **C**: `CuentaCicloVidaService::restablecerClave()` ya despacha `ContrasenaRestablecida`; el listener
  `RevocarSesionesAlRestablecerClave` (A) hace la revocación. No hay que tocar su servicio.
  Verifiquen el nombre de la propiedad pública del evento (el listener es tolerante).
- **C**: `httpClient.js` ahora envía `withCredentials`, renueva el token ante un 401 y reintenta una vez;
  un 401 en `/auth/login` ya no purga IndexedDB.

## 6. OpenAPI (cambios menores en docs/openapi.yaml)
- `/auth/refresh`: documentar header `X-Requested-With: XMLHttpRequest` (400 `ERR_SOLICITUD_INVALIDA` si falta).
- `/auth/logout`: no exige Bearer (basta la cookie); responde 204 siempre.
- `/auth/cambiar-clave` 200: devuelve `AuthResponse` (+ `mensaje`) con sesión nueva; 422 `ERR_CLAVE_ACTUAL_INCORRECTA`.
- Añadir `GET /auth/me` → `{ usuario: UsuarioResumen }`.
- `AuthResponse.usuario` incluye además `rol` (string) y `codigo`.

## 7. Registrar una app de otro grupo (INT-02 / INT-03)
```php
OidcClient::create([
  'client_id' => 'grupo-04-app', 'nombre' => 'Grupo 04',
  'secret_hash' => Hash::make($secret),            // null si es SPA pública
  'redirect_uris' => ['https://g04.campus.example/callback'],
  'post_logout_redirect_uris' => ['https://g04.campus.example/'],
]);
```
Discovery: `/.well-known/openid-configuration` · JWKS: `/.well-known/jwks.json` · PKCE S256 obligatorio.
