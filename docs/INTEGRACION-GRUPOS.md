# Integrarse con el proveedor de identidad (Grupo 01)

Esta guía es para los grupos cuyos sistemas usan nuestro proveedor de identidad (IdP). El contrato completo está en [openapi.yaml](openapi.yaml). Todas las respuestas son JSON, también los errores.

## 1. Dirección de la API

| Entorno | URL base |
|---|---|
| VPN del laboratorio | `http://IP_VPN_DEL_SERVIDOR:8010/api/v1` (se las confirmamos al publicar) |
| Local (solo para nuestro grupo) | `http://localhost:8010/api/v1` |

Para llegar a la URL de la VPN deben estar conectados al hub SoftEther del laboratorio.

## 2. Qué reciben del Grupo 01

| Qué | Para qué | Cómo se entrega |
|---|---|---|
| **Llave del sistema** (`X-API-Key`, empieza con `idp_`) | Que el **backend** de su sistema consulte el directorio de usuarios. Registro Académico la usa además para dar de alta estudiantes y docentes | Mensaje privado a un responsable del grupo. Hay **una por grupo** |
| **Llave pública** `public.pem` | Solo si validan ustedes mismos la firma del token de login (sección 5, opción B) | Canal del grupo; no es secreta |
| Esta guía y la colección de Postman ([docs/postman/](postman/)) | Probar la API | Canal del grupo |

Reglas de la llave del sistema:

- Va **solo en su backend**, en una variable de entorno (por ejemplo `IDP_API_KEY`). Nunca en un frontend, una app móvil ni un repositorio.
- Si se filtra, avísennos: la revocamos y les damos otra sin afectar a los demás grupos.
- Identifica a su sistema: el IdP registra qué sistema hizo cada alta.

## 3. El `id` del IdP es la llave entre sistemas

Cada usuario tiene un `id` (UUID) que no cambia nunca. Guárdenlo en sus tablas (`idp_id`) para enlazar inscripciones, préstamos, pagos o notas, y úsenlo en las APIs entre sistemas (`/api/estudiantes/{idp_id}/...`). El código o carnet y el correo pueden cambiar; el `id`, no.

## 4. Directorio de usuarios (todos los grupos)

Con su llave, su backend consulta quiénes son los usuarios del campus, por ejemplo para llenar el combo "Elegir docente" o el buzón de mensajería.

```http
GET /integraciones/usuarios?rol=DOCENTE&estado=ACTIVO&buscar=&page=1&per_page=50
X-API-Key: idp_...
```

```json
{
  "data": [
    {
      "id": "01a25d4c-d1cf-7ebc-a54e-c19be3ca1d2f",
      "codigo": "DOC-104", "nombres": "Laura", "apellidos": "Gómez",
      "correo": "laura.gomez@ues.edu.sv", "estado": "ACTIVO",
      "rol": "DOCENTE", "roles": ["DOCENTE", "G04_BIBLIOTECARIO"], "unidad_id": null
    }
  ],
  "meta": { "page": 1, "per_page": 50, "total": 1, "last_page": 1 }
}
```

| Filtro | Ejemplo |
|---|---|
| `rol` | `DOCENTE`, `ESTUDIANTE`, `G04_BIBLIOTECARIO`... |
| `estado` | `ACTIVO`, `PENDIENTE` (aún no activa su cuenta) o `INACTIVO` (dado de baja) |
| `buscar` | Parte del nombre, apellido, correo o código |
| `ids` | Hasta 100 ids separados por comas, para traer varios de una vez |
| `page`, `per_page` | Paginación, máximo 100 por página |

Un usuario por su id: `GET /integraciones/usuarios/{idp_id}` (`404` si no existe).

Antes de permitir una operación, revisen que el usuario esté `ACTIVO`: un usuario dado de baja sigue apareciendo, con estado `INACTIVO`.

## 5. Iniciar sesión con las cuentas del campus

Si su sistema tiene login, sus usuarios entran con su cuenta del IdP:

```http
POST /auth/login
Content-Type: application/json

{ "correo": "usuario@ues.edu.sv", "password": "..." }
```

Respuesta `200`: `access_token` (dura 15 minutos), `token_type: "Bearer"` y `usuario` con su `id`, `rol` y `roles`. Una credencial incorrecta responde `401`.

Su backend valida el token de una de estas dos formas:

- **Opción A (recomendada): `GET /auth/me`** con `Authorization: Bearer <token>`. Si responde `200`, el token es válido y la cuenta está activa. Si responde `401`, el token expiró, fue revocado o la cuenta ya no está activa.
- **Opción B: verificar la firma con `public.pem`.** El algoritmo es `RS256` (rechacen cualquier otro), con `aud` = `campus-api` e `iss` = la URL del IdP que les confirmemos. Así no consultan nuestro servidor, pero un token revocado sigue pareciendo válido hasta que vence.

```js
// Node.js (jsonwebtoken)
const claims = jwt.verify(token, fs.readFileSync("public.pem"), { algorithms: ["RS256"], audience: "campus-api", issuer: ISSUER });
```

```php
// PHP (firebase/php-jwt)
$claims = JWT::decode($token, new Key(file_get_contents('public.pem'), 'RS256'));
```

## 6. Roles

Revisen siempre la lista `roles`, no solo `rol`: un usuario puede ser `DOCENTE` y `G04_BIBLIOTECARIO` a la vez. `rol` es el de mayor privilegio.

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
- Los roles los asigna un administrador del IdP. Si necesitan un rol nuevo, pídanlo al Grupo 01 con el código, el nombre y quién lo tendrá.

## 7. Altas desde Registro Académico (solo ese grupo)

Su llave tiene además el permiso de alta. Las demás llaves reciben `403`.

```http
POST /integraciones/registro/usuarios
X-API-Key: idp_...
Content-Type: application/json

{ "tipo": "DOCENTE", "codigo": "MP2026", "nombres": "Mario", "apellidos": "Pineda", "correo": "mario.pineda@ues.edu.sv", "unidad_id": null }
```

- `tipo`: `ESTUDIANTE` o `DOCENTE`. La cuenta recibe ese rol; los demás roles los asigna un administrador del IdP.
- `201`: la cuenta se creó en estado `PENDIENTE` y la persona recibe el correo para definir su contraseña. La respuesta trae el `id` que deben guardar.
- `200`: esa cuenta ya existía con el mismo código y correo; pueden reintentar sin duplicar.
- `409`: el correo o el código ya pertenecen a otra cuenta.
- `422`: datos inválidos (el `detalle` dice qué campo).

La ruta anterior `POST /integraciones/registro/estudiantes`, sin `tipo`, sigue funcionando y siempre crea estudiantes.

## 8. Errores

```json
{ "error_code": "ERR_CREDENCIAL", "mensaje": "Se requiere una llave de integración válida.", "detalle": {} }
```

| Código | Significado |
|---|---|
| `401 ERR_CREDENCIAL` | Falta la llave, es incorrecta o fue revocada |
| `403 ERR_SIN_PERMISO` | La llave no tiene permiso para esa operación (p. ej. dar de alta sin ser Registro) |
| `404 ERR_USUARIO_NO_ENCONTRADO` | No existe un usuario con ese id |
| `422 ERR_VALIDACION` | Datos o filtros inválidos |
| `429` | Demasiadas peticiones; esperen los segundos de la cabecera `Retry-After` |

Decidan con `error_code`; `mensaje` es texto para mostrar. Si el IdP no responde, su sistema debe seguir funcionando con lo que ya tenga guardado y reintentar después.

## 9. Probar con Postman

1. En Postman, **Import** → seleccionen los tres archivos de [docs/postman/](postman/).
2. Elijan el entorno **Campus IdP - VPN del laboratorio** y llenen `baseUrl` y `api_key` (la llave de su sistema).
3. Ejecuten **3. Integraciones → Directorio: docentes activos**. Debe responder `200` con el JSON de los docentes.
4. Para probar el login, llenen `correo` y `password` con una cuenta del campus y ejecuten **1. Autenticación → Login** y **Mi perfil**.

Cada petición trae pruebas automáticas (pestaña **Test Results**). La carpeta **2. Gestión de usuarios** es solo para el administrador del IdP.

---

## Para el Grupo 01: crear y entregar las llaves

En la PC del servidor de la VPN, en la carpeta del proyecto:

```powershell
php artisan integraciones:crear-cliente G04 "Biblioteca"                  # directorio de usuarios
php artisan integraciones:crear-cliente REGISTRO "Registro Académico" --alta  # además, altas
php artisan integraciones:listar                 # sistemas, permisos y último uso (sin llaves)
php artisan integraciones:revocar G04            # corta a ese sistema (401)
php artisan integraciones:rotar G04              # llave nueva; la anterior deja de servir
```

La llave se muestra **una sola vez** y el servidor guarda solo su hash. Cópiala y mándala por mensaje privado a un responsable del grupo. No la guardes en archivos ni la pegues en el grupo general.
