# Identidad Campus: piloto OIDC y clúster

## Integrar una aplicación

El issuer de la instalación Windows por SoftEther es `https://10.77.1.10:8444`.
Discovery: `/.well-known/openid-configuration`. JWKS público: `/.well-known/jwks.json`.
No se entrega la clave privada de firma ni la clave privada de TLS. Los clientes tienen
que confiar en la CA pública de pruebas y validar TLS, también desde el backend.

Pide al coordinador el identificador y la URL HTTPS completa del callback. La comparación
es literal: cuentan el puerto, el path, la barra final y la query registrada. No hay comodines.
Para el Grupo 8, **solo cuando confirme su URL**:

```powershell
$env:APP_ENV = 'identidad'
$env:APP_CONFIG_CACHE = Join-Path $PWD 'deploy/identidad-vpn/laravel-config.php'
php artisan oidc:registrar grupo-08-app "Grupo 8" "<CALLBACK_HTTPS_CONFIRMADO>" --env=identidad
```

Para una aplicación con backend que deba autenticarse ante el token endpoint, agrega
`--confidencial`. Introduce en el prompt oculto un secreto aleatorio de 32 a 72 bytes
acordado por canal privado; se guarda solo su hash. No se cambia un registro existente.
Para el primer piloto, haz el canje y UserInfo desde el backend; no depende de CORS
para llamadas de navegador de otro origen.

Entrega al coordinador: **issuer**, URL de discovery, `client_id`, callback exacto, CA
pública, y secreto solo si el cliente es confidencial (por separado y en privado).

1. La app genera y conserva por solicitud `state`, `nonce` y `code_verifier` aleatorios.
   Envía al navegador a `GET /oidc/authorize` con `response_type=code`,
   `scope=openid profile email`, `client_id`, `redirect_uri`, `state`, `nonce`,
   `code_challenge_method=S256` y `code_challenge=base64url(SHA256(code_verifier))`.
2. El navegador inicia sesión en Campus. En el callback verifica `state` **antes** de
   canjear el código. Un callback no registrado recibe error local, nunca redirección.
3. Haz `POST /oidc/token` con formulario `application/x-www-form-urlencoded`:
   `grant_type=authorization_code`, `code`, `redirect_uri` y `code_verifier`.
   Un cliente público también manda `client_id`; uno confidencial usa
   `client_secret_basic` en lugar de `client_id` en el cuerpo.
4. Verifica firma RS256 mediante JWKS, `kid`, `iss`, `aud` (tu `client_id`),
   expiración y `nonce` del ID token. Consulta `GET /oidc/userinfo` con
   `Authorization: Bearer <access_token>` y verifica que coincida `sub`.
   No uses el ID token como Bearer ni uses el access token OIDC en la API de la PWA.

El código vive 60 s por defecto, se guarda como hash en PostgreSQL y se consume
con bloqueo transaccional. El piloto admite `code` y respuesta `query`; usa SSO de
Campus para apps institucionales registradas, sin pantalla de consentimiento por app.
No anuncia implicit/hybrid, refresh token OIDC, registro dinámico ni logout OIDC
estandarizado con redirección o notificación a terceros. Usa el verificador S256
y errores de League OAuth2 Server y la firma/verificación de Firebase PHP-JWT;
la integración de sesión, autorización y persistencia es propia de Campus.
Referencias: [OIDC Core](https://openid.net/specs/openid-connect-core-1_0.html)
y [RFC 7636](https://www.rfc-editor.org/rfc/rfc7636).

## Cierre y errores

- Login exitoso de PWA u OIDC: bitácora `INICIO_SESION`; registra canal y, en OIDC,
  `client_id`, sin tokens, códigos ni contraseñas.
- Cierre de dispositivo: `POST /api/v1/auth/logout`. Cierre global de PWA:
  `POST /api/v1/auth/logout-all` con un Bearer de la PWA. Desde una sesión de
  navegador OIDC, `GET /oidc/logout` muestra confirmación y su POST protege con CSRF.
- Cierre global, cambio de clave y eventos de baja o roles incrementan una generación
  en PostgreSQL y revocan refresh tokens. Los access anteriores quedan inválidos
  aunque tengan el mismo `iat` que los nuevos. Los códigos y SSO de la generación
  anterior tampoco permiten abrir sesión. Redis comparte revocaciones individuales,
  sesiones y limitadores.
- Una app externa conserva **su propia cookie** hasta que ella la invalide. Un JWT
  que solo se valida offline puede parecer válido hasta expirar. Para detectar el
  cierre global en el IdP, consulta UserInfo y cierra la sesión local si da 401.
  No hay notificación back-channel a apps en este piloto.
- API: errores de dependencias en operaciones protegidas dan `503 ERR_SERVICIO_NO_DISPONIBLE`;
  el limitador devuelve `429 ERR_LIMITE_PETICIONES` y conserva `Retry-After`.
  OIDC conserva el formato `error` / `error_description`, sin traza.
  Las páginas de error del proxy no sustituyen las respuestas de la aplicación.

## Entornos y variables

| Variable | Uso |
|---|---|
| `OIDC_ISSUER` | URL HTTPS canónica sin barra final; por defecto `APP_URL`. |
| `OIDC_AUDIENCE` | Audiencia de los access tokens internos de la PWA (por defecto `campus-api`). El access OIDC apunta a UserInfo y el ID token al cliente. |
| `OIDC_KID` | Identificador de la clave de firma. |
| `OIDC_PRIVATE_KEY_PATH`, `OIDC_PUBLIC_KEY_PATH` | Par RSA persistente, idéntico en todos los nodos del mismo issuer. |
| `OIDC_ACCESS_TTL`, `OIDC_REFRESH_TTL`, `OIDC_CODE_TTL` | Vigencias en segundos. Refresh solo PWA; código 15–120 s, por defecto 60. |
| `FRONTEND_URL` | URL de la PWA usada para recuperar contraseña y enlaces de cuentas. |
| `APP_KEY`, `SESSION_DRIVER=redis`, `SESSION_SECURE_COOKIE=true`, `CACHE_STORE=redis` | Misma clave de aplicación, sesión segura compartida y caché compartida. |
| `REDIS_CLIENT`, `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD`, `REDIS_TIMEOUT` | Redis de ese entorno, no un Redis por nodo. En Compose el host es `redis`. |
| `DB_CONNECT_TIMEOUT` | Límite de conexión de PDO a PostgreSQL (3 s por defecto). |

## Ensayo de clúster en una PC

[Compose](../deploy/cluster/compose.yaml) ejecuta tres PHP-FPM, Nginx con TLS, un
PostgreSQL y un Redis compartidos, migración única y planificador para purgar códigos.
Nginx sirve la PWA; `/up` es liveness y `/ready` prueba PostgreSQL y Redis.
No usa los contenedores, puertos ni volúmenes de Identidad 8444 ni Catálogos.
Para aceptar el ensayo reproduce con un proyecto **separado**, no contra servicios en uso.

```powershell
Copy-Item deploy/cluster/.env.example .env.cluster
# Completa APP_KEY, DB_PASSWORD, REDIS_PASSWORD y rutas absolutas de TLS y claves OIDC.
# Para este ensayo usa claves de firma nuevas y OIDC_ISSUER/APP_URL https://10.77.1.10:8445.
$env:CAMPUS_CLUSTER_ENV_FILE = (Resolve-Path .env.cluster).Path.Replace('\','/')
docker compose --env-file .env.cluster -p campus-oidc-prueba -f deploy/cluster/compose.yaml up -d --build --wait
node scripts/probar-oidc.mjs --cluster
# Para apagar conservando volúmenes:
docker compose --env-file .env.cluster -p campus-oidc-prueba -f deploy/cluster/compose.yaml down
```

Para el portal Windows en 8444, ejecuta `node scripts/probar-oidc.mjs` desde la
raíz. El script usa un callback HTTPS efímero y una cuenta y cliente ficticios que
elimina al final. Necesita la CA y llave TLS en el directorio local de pruebas;
no imprime llaves, credenciales ni tokens. En modo clúster para temporalmente
solo los contenedores del proyecto de prueba y comprueba recuperación.

Pruebas de aplicación: `php vendor/bin/phpunit`. En Windows, para las pruebas de
llaves RSA puede hacer falta `OPENSSL_CONF`, como explica [AUTH-A](AUTH-A.md).

## Despliegue final y criterio de aceptación

El ensayo en una PC no demuestra tolerancia a la pérdida de un servidor. En el
despliegue final instala **tres nodos en servidores independientes** con la misma
imagen y secretos administrados. Configura el upstream de Nginx con sus IP/DNS
privados en vez de los nombres y resolver de Docker, restringe FastCGI a la red
privada del gateway, y comparte PostgreSQL y Redis con persistencia y redundancia
según el entorno. Publica un issuer TLS único y CA confiable por todos los consumidores.
No montes todo el directorio de una CA: al gateway se entregan solo su certificado
y su clave TLS; los nodos solo reciben su par de firma OIDC.

Quedan por validar en el entorno de entrega: el callback real del Grupo 8, el umbral
de RNF-02 en servidores independientes y la correspondencia con los enunciados
de D-03/D-04/D-05, INT-08, ST-01, PNF-02 y PNF-06 si su documento de aceptación no
está disponible en el repositorio. Las pruebas reproducibles no sustituyen esa
aceptación formal.
