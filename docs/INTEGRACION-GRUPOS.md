# Integrarse con el proveedor de identidad (Grupo 01)

Esta guía es para los grupos que usan nuestro proveedor de identidad (IdP). El contrato completo está en [openapi.yaml](openapi.yaml). Todas las respuestas son JSON, también los errores.

## 1. Dirección de la API

| Entorno | URL base |
|---|---|
| VPN del laboratorio | `http://IP_VPN_DEL_SERVIDOR/grupo01/api/v1` (se las confirmamos al publicar) |
| Local (solo para nuestro grupo) | `http://localhost:8010/api/v1` |

Para llegar a la URL de la VPN deben estar conectados al hub SoftEther del laboratorio.

## 2. Qué credencial necesita cada grupo

| Si su sistema... | Necesita | Cómo la obtiene |
|---|---|---|
| Inicia sesión con las cuentas del campus y necesita saber quién es el usuario y qué roles tiene | El **token del usuario** (JWT) y, si lo validan ustedes mismos, nuestra **llave pública** `public.pem` | El token lo obtiene el usuario al iniciar sesión. La llave pública se la pasamos por el canal del grupo: no es secreta |
| Es **Registro Académico** y da de alta estudiantes (INT-01) | Una **llave de integración** (`X-API-Key`) | Se la entregamos por mensaje privado a un responsable de su grupo. Nunca la suban a git ni la pongan en un frontend |

No hay llaves de API para consultar usuarios: cada petición va con el token del usuario que inició sesión.

## 3. Iniciar sesión y obtener el token

```http
POST /auth/login
Content-Type: application/json

{ "correo": "usuario@ues.edu.sv", "password": "..." }
```

Respuesta `200`:

```json
{
  "access_token": "eyJhbGciOiJSUzI1NiIsImtpZCI6ImNhbXB1cy0yMDI2LTAxIn0...",
  "token_type": "Bearer",
  "expires_in": 900,
  "usuario": {
    "id": "9f1c...", "codigo": "CL23010", "correo": "usuario@ues.edu.sv",
    "nombres": "Ana", "apellidos": "López", "estado": "ACTIVO",
    "rol": "DOCENTE", "roles": ["DOCENTE", "ESTUDIANTE"],
    "unidad_id": null, "creado_en": "2026-12-08T15:20:00+00:00"
  }
}
```

El token dura 15 minutos. `roles` es la lista completa de roles del usuario y `rol` es el de mayor privilegio. Una credencial incorrecta responde `401`.

### Roles

Revisen siempre la lista `roles`, no solo `rol`: un usuario puede ser `DOCENTE` y `G04_BIBLIOTECARIO` a la vez.

| Tipo | Roles |
|---|---|
| **Institucionales** (los usa cualquier grupo) | `VICEDECANO`, `DIRECTOR_ESCUELA`, `JEFE_DEPARTAMENTO`, `DOCENTE`, `EMPLEADO`, `EGRESADO`, `ESTUDIANTE` |
| Grupo 2 | `G02_ADMIN`, `G02_ENCARGADO` |
| Grupo 4 | `G04_DIRECTOR_BIBLIOTECA`, `G04_BIBLIOTECARIO` |
| Grupo 5 | `G05_COLECTOR_GENERAL`, `G05_COLECTOR` |
| Grupo 6 | `G06_ADMIN`, `G06_COORDINADOR_TG` |
| Grupo 7 | `G07_ADMIN_MENSAJERIA` |
| Grupo 8 | `G08_ADMIN_SISTEMA` |

- `ADMIN` es exclusivo del IdP: administra las cuentas. El administrador de su aplicación es su rol con prefijo (`G06_ADMIN`, `G08_ADMIN_SISTEMA`...).
- Las asignaciones que dependen de un caso concreto se manejan en su sistema. Por ejemplo, qué docente asesora qué trabajo de grado (Grupo 6): el IdP le da `DOCENTE` y su sistema guarda la asignación.
- Si necesitan un rol nuevo, pídanlo al Grupo 01 con el código, el nombre y quién lo tendrá.

## 4. Validar el token en su backend

Su frontend manda el token a su backend en `Authorization: Bearer <token>`. Su backend tiene dos formas de validarlo.

### Opción A (recomendada): preguntarnos con `/auth/me`

```http
GET /auth/me
Authorization: Bearer <token>
```

- `200` → `{ "usuario": { ... } }`: el token es válido y la cuenta está activa.
- `401` → el token expiró, fue revocado (logout, baja o cambio de roles) o la cuenta ya no está activa.

Es la opción más simple y la única que detecta al instante una revocación.

### Opción B: verificar la firma con la llave pública

El token es un JWT firmado con **RS256**. Verifiquen:

| Claim | Valor esperado |
|---|---|
| firma | válida con `public.pem` y algoritmo `RS256` (rechacen cualquier otro algoritmo) |
| `iss` | la URL del IdP que les confirmemos |
| `aud` | `campus-api` |
| `exp` / `nbf` | vigentes |

Claims útiles: `sub` (id del usuario), `correo`, `rol`, `roles`, `jti`.

Node.js (`jsonwebtoken`):

```js
const jwt = require("jsonwebtoken");
const publica = fs.readFileSync("public.pem");
const claims = jwt.verify(token, publica, { algorithms: ["RS256"], audience: "campus-api", issuer: ISSUER });
```

PHP (`firebase/php-jwt`):

```php
$claims = JWT::decode($token, new Key(file_get_contents('public.pem'), 'RS256'));
if ($claims->aud !== 'campus-api' || $claims->iss !== $issuer) { /* rechazar */ }
```

Esta opción no consulta nuestro servidor, así que un token revocado sigue pareciendo válido hasta que vence (máximo 15 minutos).

## 5. Alta de estudiantes desde Registro Académico (INT-01)

```http
POST /integraciones/registro/estudiantes
X-API-Key: <llave entregada por privado>
Content-Type: application/json

{ "codigo": "LP24001", "nombres": "Luis", "apellidos": "Pérez", "correo": "lp24001@ues.edu.sv", "unidad_id": null }
```

- `201`: la cuenta se creó con rol ESTUDIANTE en estado PENDIENTE y le llegó el correo de activación.
- `200`: esa cuenta ya existía con el mismo código y correo (pueden reintentar sin duplicar).
- `401 ERR_CREDENCIAL`: falta la llave o es incorrecta.
- `409`: el correo o el código ya pertenece a otra cuenta.
- `422`: datos inválidos (el detalle dice qué campo).

## 6. Formato de los errores

```json
{ "error_code": "ERR_TOKEN_INVALIDO", "mensaje": "Token expirado o no válido.", "detalle": {} }
```

Decidan con `error_code`; `mensaje` es texto para mostrar al usuario.

## 7. Probar con Postman

1. En Postman, **Import** → seleccionen los tres archivos de [docs/postman/](postman/).
2. Arriba a la derecha elijan el entorno **Campus IdP - VPN del laboratorio** y llenen `baseUrl`, `correo`, `password` y, solo Registro, `registro_api_key`.
3. Ejecuten **1. Autenticación → Login**. El token se guarda solo en `access_token`.
4. Ejecuten **Mi perfil (validar token)**. Debe responder `200` con el JSON del usuario.

Cada petición trae pruebas automáticas (pestaña **Test Results**). Con **Run collection** se ejecuta todo de una vez.
