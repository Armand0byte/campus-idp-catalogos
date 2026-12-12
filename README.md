# Campus IdP y Catálogos

Base local para los servicios de identidad y catálogos de TPI115. La aplicación se ejecuta en Windows con PHP y Laravel 13. Docker Compose levanta PostgreSQL y Redis en la misma computadora. Las configuraciones del proyecto se comparten en GitHub y cada integrante trabaja con su propio entorno.

## Instalación en Windows

| Herramienta | Versión para esta base | Descarga |
|---|---|---|
| Git | Git para Windows | [Git para Windows](https://git-scm.com/install/windows) |
| Editor | Visual Studio Code | [VS Code](https://code.visualstudio.com/download) |
| PHP | 8.5 recomendado o 8.4, build x64 NTS para ejecutar en la terminal | [PHP para Windows](https://windows.php.net/download/) |
| Composer | Composer 2 | [Composer para Windows](https://getcomposer.org/doc/00-intro.md#installation-windows) |
| Node.js y npm | Node 22.12 o posterior de la serie 22, o Node 24. npm viene con Node | [Node.js](https://nodejs.org/en/download) |
| Docker Desktop | Docker Desktop con WSL 2 y contenedores Linux. Incluye Docker Compose | [Docker Desktop](https://docs.docker.com/desktop/setup/install/windows-install/) |

Primero instala PHP y agrega su carpeta al `PATH`. Luego instala Composer y selecciona ese mismo `php.exe` si lo solicita. Abre VS Code de nuevo después de cambiar el `PATH` para que su terminal use la configuración actualizada.

### Habilitar PostgreSQL en PHP

1. En PowerShell, ejecuta `php --ini`. Abre en VS Code el archivo que aparece en **Loaded Configuration File**. La ruta depende de dónde instalaste PHP. Por ejemplo, puede ser `C:\php85\php.ini`. Si aparece `(none)` y usaste el ZIP oficial de PHP, copia `php.ini-development` a `php.ini` en la carpeta que contiene `php.exe` y vuelve a ejecutar `php --ini`.
2. Busca `;extension=pdo_pgsql`, quita el `;` del inicio de esa línea y guarda el archivo. La línea debe quedar así.

   ```ini
   extension=pdo_pgsql
   ```

3. En la terminal, ejecuta `php --ri pdo_pgsql`. Debe aparecer `PDO Driver for PostgreSQL => enabled`. Si PHP indica `Unable to load dynamic library`, comprueba que `extension_dir` en `php.ini` apunte a la carpeta `ext` de esa instalación y que allí exista `php_pdo_pgsql.dll`. Si `composer install` indica que falta `ext-pdo_pgsql`, completa esta verificación antes de repetir el comando. [Manual de extensiones de PHP para Windows](https://www.php.net/manual/en/install.pecl.windows.php)

También puedes habilitar `extension=zip` del mismo modo para que Composer pueda descomprimir paquetes.

### Iniciar Docker Desktop

Abre **Docker Desktop** desde el menú Inicio y espera a que el motor esté en ejecución. Puedes minimizar la ventana mientras trabajas. Si el menú del icono de Docker muestra **Switch to Linux containers**, selecciona esa opción. Si Docker Desktop pide actualizar WSL, ejecuta `wsl --update` y vuelve a abrirlo. [Instalación de Docker Desktop en Windows](https://docs.docker.com/desktop/setup/install/windows-install/)

En PowerShell, ejecuta `docker info` y verifica que aparezca la sección **Server** con **Server Version**. Si `docker compose` muestra un error con `dockerDesktopLinuxEngine` o `npipe`, espera a que Docker Desktop esté listo. Si sigue sin responder, usa **Troubleshoot → Restart Docker Desktop** y repite `docker info`. [Diagnóstico de Docker Desktop](https://docs.docker.com/desktop/troubleshoot-and-support/troubleshoot/)

### Comprobar las herramientas

```powershell
git --version
php -v
composer --version
node -v
npm.cmd -v
docker compose version
```

## Clonar el repositorio

En VS Code, abre la paleta con `Ctrl + Shift + P`, ejecuta **Git: Clone** y pega `https://github.com/Armand0byte/campus-idp-catalogos.git`. Selecciona dónde guardar el repositorio y abre la carpeta clonada. Allí deben aparecer `artisan`, `compose.yaml` y `.env.example`.

## Primera ejecución

Con Docker Desktop en ejecución, abre **Terminal → Nueva terminal** en VS Code y usa PowerShell en la carpeta del proyecto. Ejecuta los comandos en orden. Si uno falla, corrige ese paso antes de continuar.

1. **Crear la configuración local.** Copia `.env.example` a `.env` si aún no existe. Mantén tu `.env` fuera de Git.

   ```powershell
   if (-not (Test-Path .env)) { Copy-Item .env.example .env }
   ```

2. **Levantar PostgreSQL y Redis.** Docker Compose inicia los contenedores y espera a que estén saludables. La primera vez puede tardar mientras descarga las imágenes.

   ```powershell
   docker compose up -d --wait
   ```

3. **Instalar las dependencias de PHP.** Composer usa las versiones de `composer.lock`.

   ```powershell
   composer install
   ```

4. **Generar la clave de Laravel.** El comando genera la clave de cifrado si `APP_KEY` está vacía y conserva una clave existente.

   ```powershell
   if (Select-String -Quiet -Path .env -Pattern '^APP_KEY=\s*$') { php artisan key:generate }
   ```

5. **Crear las tablas.** Laravel aplica las migraciones pendientes en el PostgreSQL de desarrollo.

   ```powershell
   php artisan migrate
   ```

6. **Instalar las dependencias del frontend.** npm usa las versiones de `package-lock.json`.

   ```powershell
   npm.cmd ci
   ```

7. **Compilar el frontend.** Genera el CSS y JavaScript que usará el navegador.

   ```powershell
   npm.cmd run build
   ```

8. **Iniciar Laravel.** Deja esta terminal abierta mientras usas la aplicación.

   ```powershell
   php artisan serve --host=127.0.0.1 --port=8010
   ```

9. **Iniciar el worker de correos.** Los correos de activación y recuperación salen por una cola Redis (`QUEUE_CONNECTION=redis`). Deja esta segunda terminal abierta; sin ella los correos no salen.

   ```powershell
   php artisan queue:work redis --queue=correos-prioritarios,correos-activacion
   ```

   El orden de `--queue` importa: primero se atienden las recuperaciones de contraseña. Si omites `--queue`, el worker mira solo la cola `default` y no envía nada. Cada envío espera como máximo 5 s (`NOTIFICADOR_API_TIMEOUT` y `MAIL_TIMEOUT`); si falla, el job se reintenta con espera creciente (3 intentos para recuperación; hasta 3 fallos en 12 h para activación). Los correos se ven en `storage/logs/laravel.log` (con `MAIL_MAILER=log`) o en Mailpit. Para trabajar sin worker pon `QUEUE_CONNECTION=sync` en tu `.env`: el envío ocurre dentro de la petición y no hay reintentos. Ejecuta `php artisan queue:failed` para ver los envíos que agotaron sus intentos.

Abre [la pantalla inicial](http://127.0.0.1:8010) en el navegador. La [página de estado de Laravel](http://127.0.0.1:8010/up) debe mostrar **Application up**.

En otra terminal comprueba que PostgreSQL y Redis estén saludables y que Laravel pueda conectarse a ambos.

```powershell
docker compose ps
php artisan migrate:status
php artisan tinker --execute="dump((string) Illuminate\Support\Facades\Redis::connection()->ping());"
```

Los dos contenedores deben aparecer como `healthy`, las migraciones como `Ran` y Redis debe responder `PONG`. Puedes ejecutar `php artisan test` para verificar las pruebas iniciales del framework.

| Componente | Dirección local |
|---|---|
| Laravel | 127.0.0.1:8010 |
| PostgreSQL | 127.0.0.1:55432 |
| Redis | 127.0.0.1:56379 |

Si PostgreSQL o Redis ya ocupan uno de esos puertos, cambia `DB_PORT` o `REDIS_PORT` en tu `.env`. Compose comparte ese valor con Laravel. Si el puerto ocupado es el de Laravel, cambia el comando `serve` y `APP_URL`. Para apagar los contenedores preservando la base ejecuta `docker compose stop`.

## Iniciar el proyecto otro día

Abre Docker Desktop, espera a que arranque el motor y abre el repositorio en VS Code. En la terminal PowerShell del proyecto, repite el comando **2** (`docker compose up -d --wait`) y luego el **8** (`php artisan serve --host=127.0.0.1 --port=8010`) y el **9** (el worker de correos). Abre [la aplicación local](http://127.0.0.1:8010).

La configuración y la clave se conservan en `.env`. Después de actualizar el código, repite `composer install` o `npm.cmd ci` si cambian sus archivos de bloqueo, `php artisan migrate` si hay migraciones nuevas y `npm.cmd run build` si cambian los recursos del frontend.

## Pruebas

Un solo comando corre todas las suites del proyecto (API, frontend, PWA y frontend contra la API real) y al final muestra un resumen. Termina con código distinto de 0 si alguna falla.

```powershell
npm.cmd run test:all
```

| Suite | Comando que ejecuta |
| --- | --- |
| API Laravel | `composer test` |
| Frontend (Vitest) | `npm test` en `frontend/` |
| PWA (build + offline mínimo) | `npm run verify:pwa` en `frontend/` |
| Frontend ↔ API real | `npm run test:api` en `frontend/` |

La última suite necesita una API en marcha; el script la levanta solo con una base SQLite temporal, llaves OIDC temporales, `CACHE_STORE=array` y correo por log, sin tocar tu base de datos ni Redis, y la apaga al terminar. Requisitos: `composer install`, `npm --prefix frontend ci` y un `.env` con `APP_KEY`.

Opciones: `npm run test:all -- --detener` (se detiene en la primera suite que falle), `-- --sin-api` (omite la suite contra la API real) y `-- --solo=php,pwa` (solo las suites indicadas: `php`, `front`, `pwa`, `api`).

## Trabajo con GitHub

Trabaja en la rama que te asignaron. Antes de empezar una tarea, con tus cambios locales guardados en un commit, actualiza tu rama con lo que ya se integró a `main`. Reemplaza `nombre-de-tu-rama` por tu rama.

```powershell
git fetch origin
git switch nombre-de-tu-rama
git merge origin/main
```

Haz tus commits y el `push` en tu rama. En GitHub, abre un pull request con base `main` y solicita la revisión de Rodrigo (`@Armand0byte`), quien integra los cambios. Comparte los cambios de configuración en `.env.example` y los archivos de bloqueo de dependencias. Mantén `.env`, `vendor` y `node_modules` en tu computadora.

La base incluye las migraciones estándar de Laravel. El catálogo de facultades se implementa en el primer PR del módulo, usando el modelo de datos y el contrato que el equipo acuerde. Las pruebas del despliegue con tres instancias Apache y Nginx corresponden al entorno de integración.

La estructura inicial parte del proyecto [laravel/laravel](https://github.com/laravel/laravel/tree/f32d7019cbd0ab0c378b3154c551d0c60c553ebc), con licencia MIT.
