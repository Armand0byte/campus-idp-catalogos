# Etapa 3 · Cuenta y PWA (compañero C): ajustes frente al diseño y defectos

Material para el informe. Todo lo de esta página se comprobó ejecutando el código (pruebas ST-03 y ST-05 en `tests/Feature/`).

## 1. Bitácora de ajustes (diseño de la Etapa 2 → implementación)

| # | Elemento | Diseño (Etapa 2) | Implementado | Justificación sugerida |
|---|---|---|---|---|
| A-01 | Rutas de CU-03 y CU-05 | `POST /api/v1/auth/activar`, `/auth/recuperar`, `/auth/restablecer` | `POST /api/v1/cuenta/activar`, `/cuenta/recuperar`, `/cuenta/restablecer` | Separar el ciclo de vida de la cuenta (sin sesión) de la autenticación (`/auth/*`) permite aplicar límites de peticiones distintos |
| A-02 | Ruta de CU-02 | `POST /auth/cambiar-contrasena` | `POST /auth/cambiar-clave` | Nombre más corto; mismo contrato (clave actual, nueva y confirmación) |
| A-03 | Validación previa del enlace | No existe | `GET /api/v1/cuenta/validar-token` | La PWA comprueba el enlace antes de mostrar el formulario, para no hacer escribir una clave con un enlace ya vencido |
| A-04 | Token vencido, usado o inexistente | Un solo código: `401 ERR_TOKEN_UNICO_INVALIDO` | `410 ERR_TOKEN_EXPIRADO`, `409 ERR_TOKEN_USADO`, `400 ERR_TOKEN_INVALIDO` | La PWA distingue "pide otro enlace" (vencido) de "ya lo usaste" (usado). Un 401 además dispara el cierre de sesión del interceptor de la PWA |
| A-05 | Cuenta que ya no puede activarse o restablecer | No definido | `409 ERR_CUENTA_NO_PENDIENTE` (activar) y `403 ERR_CUENTA_INACTIVA` (restablecer) | Una baja (CU-06) posterior a la emisión del enlace no se revierte con él |
| A-06 | Clave débil | `422 ERR_VALIDACION_DOMINIO` | `422 ERR_POLITICA_CLAVE` | Código específico para que la PWA muestre los requisitos de la política |
| A-07 | Política de clave | 10 caracteres mínimo con símbolo (DS-02.1: 10 exactos válidos; DS-02.2: 9 inválidos) | 12 caracteres mínimo con mayúscula, minúscula, número y símbolo | Política más estricta; las pruebas usan la frontera 11 (rechaza) / 12 (acepta) |
| A-08 | Clave actual incorrecta en CU-02 | No definido | `422 ERR_CLAVE_ACTUAL_INCORRECTA` | Un 401 cerraría la sesión desde el interceptor de la PWA |
| A-09 | Envío de correo | Cola con worker y corte a 5 s (EF-07) | Cola Redis (`QUEUE_CONNECTION=redis`), colas `correos-prioritarios` y `correos-activacion`; `NOTIFICADOR_API_TIMEOUT` y `MAIL_TIMEOUT` = 5 s | Cumple EF-07; el cambio de 10 s a 5 s estaba pendiente |
| A-10 | Entrada tras iniciar sesión | `/app` fijo hacia usuarios | `/app` lleva a usuarios si el rol es ADMIN y a `/app/perfil` en otro caso (también tras recargar la página) | Los usuarios sin rol ADMIN no tenían pantalla a la que entrar |

Si el equipo prefiere **ajustar el código** en lugar de registrar A-04: habría que cambiar `mapearErrorToken()` en `CuentaCicloVidaController`, tres pruebas existentes (`CuentaCicloVidaTest`, y las de `St03`/`St05` que esperan 409/410) y la lista de códigos en `RestablecerClaveView.vue` y `ActivarCuentaView.vue`. Se pierde la distinción útil de mensajes, por eso se sugiere registrarlo.

## 2. Defectos encontrados (para la sección de defectos del informe)

| ID | Dónde | Qué pasa | Cómo se comprobó | Estado |
|---|---|---|---|---|
| D-01 | `CuentaCicloVidaService::solicitarRecuperacion` | Con `QUEUE_CONNECTION=sync` y el correo caído, `POST /cuenta/recuperar` respondía **500**, solo para cuentas activas, así que además delataba qué correos existen. Con cola Redis no ocurre porque el envío corre en el worker | `St03…::test_ds_03_x_…` | **Corregido**: `try/catch` con log alrededor de `programarRecuperacion` |
| D-02 | `CuentaCicloVidaController::activar` y `restablecer` | Si faltaba el `token` o era corto, el 422 salía como `ERR_POLITICA_CLAVE` con un mensaje sobre la contraseña, aunque la clave fuera buena | Pruebas `test_payload_sin_token_o_con_token_corto_…` (en ST-03 y ST-05); sin la corrección fallan | **Corregido**: un fallo del token responde `ERR_VALIDACION` con `detalle.token` y tiene prioridad; la política de clave solo sale si falla la contraseña |
| D-03 | `TokenService::estaRevocado` (módulo de A) | Compara `iat < valido_desde` en segundos. Un token emitido en el mismo segundo en que se revoca **sigue siendo válido** | La primera versión de `test_ds_03_3b` falló por esto; ahora espera 1 s real | Abierto (baja gravedad: ventana de un segundo) |
| D-04 | `routes/api.php` (A y C) | Los `throttle:N,1` sin nombre **comparten un solo contador por IP**: `activar`, `recuperar`, `restablecer`, `cambiar-clave`, `refresh` y `logout` se gastan el cupo entre sí. Tras 3 llamadas a `activar`, `recuperar` (límite 5) ya mostraba 1 restante. Detrás de una IP compartida (red del campus) los usuarios se bloquean mutuamente | Con `curl` y la cabecera `X-RateLimit-Remaining`; prueba `test_d_04_…` (hoy omitida) | **Abierto.** Parche opcional `opcional-fix-limites-compartidos.patch` (un nombre por ruta, como ya hizo B con `importaciones`): con él la prueba pasa; sin él responde 429 |
| D-05 | Límite de peticiones (A) | El 429 responde `{"message":"Too Many Attempts."}`, sin `error_code` ni `detalle`: no respeta el formato estándar de error | Respuesta real de la API en la prueba de integración | Abierto. La PWA ya lo muestra bien (`utils/errores.js`) |
| D-06 | `authStore.logout` y `offline/cacheDb` | (a) Existe un segundo almacén IndexedDB (`campus_idp_offline`, `services/offlineDb.js`) que el cierre de sesión no vaciaba. (b) Si limpiar IndexedDB fallaba, `logout()` lanzaba error **antes** de avisar al servidor y la sesión no se revocaba | `authStore.logout.spec.js` (con las correcciones quitadas fallan 3 de las 4 pruebas) | **Corregido** en este lote (dos cambios pequeños) |

## 3. Qué se cambió en este lote (puntos 2 y 3 a 9)

- Punto 2 (mocks): `frontend/.env.example` con `VITE_USE_MOCKS=false`. Nuevo `apiReal.spec.js` (8 pruebas): usa los servicios reales de la PWA contra una API en marcha, sin mocks (login, perfil, usuarios, roles, alta, activar, recuperar, restablecer, cambiar contraseña y errores 401/403/422). Pasa 8 de 8; se ejecuta con `npm run test:api` (ver instrucciones al inicio del archivo) y `tests/Support/fixtures-api-real.php` crea los datos.
- Punto 9 (offline mínimo): `npm run verify:pwa` comprueba manifest, service worker y que la API no se guarda en caché; corrige D-06 y agrega pruebas del cierre de sesión. **Pendiente (punto 1):** los íconos `icons/icon-192.png`, `icon-512.png` y `favicon.ico` que el manifest declara no existen en `frontend/public`; es lo único que hace fallar el verificador y lo que impide instalar la PWA. El offline completo (consultar catálogos sin red, PNF-05) queda declarado como diferido.
- Frontend: vistas `PerfilView` y `CambiarClaveView`, `utils/errores.js` (mensajes seguros por estado HTTP), aviso específico para 503 en el interceptor, menú "Mi cuenta", redirección por rol tras entrar, `package.json` con `vitest` y script `test`.
- Defectos corregidos en este lote: D-01 y D-02 (backend). Frontend: `mensajeDeError` en las 7 vistas que ya existían (login, activar, recuperar, restablecer, lista y formulario de usuarios, importación CSV), con pruebas de componente; la entrada a `/app` decide el destino con `beforeEnter` y ya no depende de que la sesión esté restaurada antes.
- Backend: cola Redis por defecto, timeout de 5 s, documentación del worker (README, unidad systemd, servicio comentado en compose).
- Pruebas: `St03RecuperarContrasenaTest` (17, una omitida por el defecto abierto D-04) y `St05ActivarCuentaTest` (12) en PHP; `errores.spec.js` (8), `authStore.logout.spec.js` (4), `erroresVistas.spec.js` (7), `inicio.spec.js` (3) y `apiReal.spec.js` (8, solo con API en marcha) en el frontend.
