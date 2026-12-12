<?php

/**
 * Router del servidor integrado de PHP, usado por scripts/test-todo.mjs para levantar la API en la suite
 * `npm run test:api` sin depender de `php artisan serve` (que descarta variables de entorno y deja procesos hijos).
 *
 *   php -S 127.0.0.1:8010 -t public tests/Support/servidor-api.php
 */

$publico = realpath(__DIR__.'/../../public');
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '');

// Archivos estáticos reales (favicon, build, etc.): los sirve PHP directamente.
if ($uri !== '/' && is_file($publico.$uri)) {
    return false;
}

// Todo lo demás pasa por Laravel, igual que haría el mod_rewrite de Apache/Nginx.
$_SERVER['SCRIPT_FILENAME'] = $publico.'/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';

require_once $publico.'/index.php';
