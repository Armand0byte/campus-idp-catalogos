# Frontend (PWA) — Campus IdP

App Vue 3 + Vite + Pinia + PWA. Es **independiente** del `package.json` de la raíz (ese compila los recursos de Laravel),
así que sus comandos se ejecutan dentro de `frontend/`.

## Primera ejecución

Con Laravel en `http://127.0.0.1:8010` (ver el README de la raíz):

```powershell
cd frontend
if (-not (Test-Path .env.local)) { Copy-Item .env.example .env.local }
if (-not (Test-Path public\config.json)) { Copy-Item public\config.json.example public\config.json }
npm.cmd ci
npm.cmd run dev
```

Abre <http://localhost:5173>. `FRONTEND_URL` en el `.env` de Laravel debe coincidir con esa dirección:
la usan CORS y los enlaces de los correos.

## Configuración

| Archivo | Para qué sirve | ¿Se versiona? |
|---|---|---|
| `.env.local` | `VITE_USE_MOCKS=true` usa datos ficticios en usuarios; `VITE_USE_CUENTA_MOCKS=false` hace que activar, recuperar y restablecer llamen al API real. | No |
| `public/config.json` | `apiBaseUrl` y nombre de la app, leídos al arrancar sin recompilar. | No (`config.json.example` sí) |

## Probar activación y recuperación de clave

Tras `php artisan migrate`:

```powershell
php artisan dev:activar-demo ana.demo@campus.edu
```

Con `MAIL_MAILER=log` el enlace queda en `storage/logs/laravel.log`. Con Mailpit
(`docker compose --profile mail up -d --wait`) se ve en <http://127.0.0.1:8025>.
