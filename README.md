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

Primero instala PHP y agrégalo al PATH. Luego instala Composer y selecciona ese mismo `php.exe` si lo solicita. Abre una terminal nueva después de instalar. Si Docker Desktop pide actualizar WSL, ejecuta `wsl --update` y vuelve a abrir Docker Desktop.

Desde PowerShell comprueba el entorno.

```powershell
git --version
php -v
php --ini
php -m
composer --version
node -v
npm.cmd -v
docker compose version
docker info
```

En `php -m` debe aparecer `pdo_pgsql`. Si falta, abre el archivo indicado como `Loaded Configuration File` al ejecutar `php --ini` y habilita `extension=pdo_pgsql`. Si PHP muestra que no hay un `php.ini` cargado, con una instalación ZIP oficial crea uno a partir de `php.ini-development` en la carpeta de PHP y verifica que `extension_dir` apunte a su carpeta `ext`. También es útil habilitar `zip` para que Composer pueda descomprimir paquetes. Composer verifica las demás extensiones exigidas por las dependencias y señala cuáles faltan.

## Primera ejecución

Descomprime el proyecto o clona el repositorio del equipo cuando esté disponible. Abre la carpeta que contiene `artisan` y `compose.yaml` en VS Code. Abre Docker Desktop y ejecuta estos comandos en la terminal PowerShell de esa carpeta. Si un comando falla, corrige el error antes de pasar al siguiente.

```powershell
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
docker compose up -d --wait
composer install
if (Select-String -Quiet -Path .env -Pattern '^APP_KEY=\s*$') { php artisan key:generate }
php artisan migrate
npm.cmd ci
npm.cmd run build
php artisan serve --host=127.0.0.1 --port=8010
```

Genera la clave una sola vez por entorno, al crear el archivo `.env`. El ejemplo usa una contraseña de desarrollo para la base local. Nunca subas tu `.env` a GitHub. Ejecuta las migraciones sobre la base de desarrollo de este proyecto.

Abre [la aplicación local](http://127.0.0.1:8010) en el navegador. `/up` comprueba que Laravel responde. En otra terminal puedes verificar por separado que Laravel se conecta a PostgreSQL y que responde Redis.

```powershell
docker compose ps
php artisan migrate:status
php artisan tinker --execute="dump((string) Illuminate\Support\Facades\Redis::connection()->ping());"
```

Se esperan las migraciones de Laravel en estado `Ran` y la respuesta `PONG`. Puedes ejecutar `php artisan test` para verificar las pruebas iniciales del framework.

| Componente | Dirección local |
|---|---|
| Laravel | 127.0.0.1:8010 |
| PostgreSQL | 127.0.0.1:55432 |
| Redis | 127.0.0.1:56379 |

Si PostgreSQL o Redis ya ocupan uno de esos puertos, cambia `DB_PORT` o `REDIS_PORT` en tu `.env`. Compose comparte ese valor con Laravel. Si el puerto ocupado es el de Laravel, cambia el comando `serve` y `APP_URL`. Para apagar los contenedores preservando la base ejecuta `docker compose stop`.

En sesiones posteriores, inicia Docker Desktop, vuelve a ejecutar `docker compose up -d --wait` y luego `php artisan serve --host=127.0.0.1 --port=8010`. Instala de nuevo las dependencias con `composer install` y `npm.cmd ci` cuando cambien los archivos de bloqueo.

## Trabajo con GitHub

Sube la base una vez a `main`. Los archivos `composer.lock` y `package-lock.json` mantienen las mismas versiones de dependencias para todos. `.env.example` comparte la configuración, mientras que `.env`, `vendor` y `node_modules` se generan en cada computadora.

Si la primera copia se obtuvo del ZIP, crea un repositorio vacío en GitHub y ejecuta estos comandos dentro de la carpeta del proyecto. Sustituye `TU-USUARIO` o copia la URL HTTPS que te dé GitHub.

```powershell
git init -b main
git add .
git status --short
git commit -m "Prepara la base Laravel para el equipo"
git remote add origin https://github.com/TU-USUARIO/campus-idp-catalogos.git
git push -u origin main
```

Cada tarea parte de `main` actualizada. Por ejemplo, una persona puede trabajar en la consulta de facultades.

```powershell
git switch main
git pull --ff-only origin main
git switch -c feature/catalogo-facultades
# Aqui se hacen y prueban los cambios.
git add -- archivos-cambiados
git commit -m "Agrega consulta del catálogo de facultades"
git push -u origin feature/catalogo-facultades
```

Reemplaza `archivos-cambiados` por los archivos que modificaste. Abre el pull request con base `main` y solicita la revisión de Rodrigo. El equipo puede verificar el flujo con un primer PR pequeño. La protección obligatoria de `main` depende del plan y de la visibilidad del repositorio.

La base incluye las migraciones estándar de Laravel. El catálogo de facultades se implementa en el primer PR del módulo, usando el modelo de datos y el contrato que el equipo acuerde. Las pruebas del despliegue con tres instancias Apache y Nginx corresponden al entorno de integración.

La estructura inicial parte del proyecto [laravel/laravel](https://github.com/laravel/laravel/tree/f32d7019cbd0ab0c378b3154c551d0c60c553ebc), con licencia MIT.
