<?php

/**
 * Prepara lo que necesita scripts/demo-punta-a-punta.mjs: el cliente de integración de "Registro Académico"
 * (llave X-API-Key con permiso de alta y de directorio) y una app de otro grupo registrada en OIDC.
 * Solo para una BD de DESARROLLO. Imprime JSON, incluida la llave en claro (no se guarda en ningún otro sitio).
 *
 *   php tests/Support/preparar-demo.php > /tmp/demo.json
 */

use App\Models\ClienteIntegracion;
use App\Models\OidcClient;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$sufijo = substr(bin2hex(random_bytes(4)), 0, 6);
$llave = ClienteIntegracion::generarLlave();

ClienteIntegracion::create([
    'codigo' => "registro-demo-$sufijo",
    'nombre' => 'Registro Académico (demo)',
    'llave_sha256' => ClienteIntegracion::hashLlave($llave),
    'permisos' => [ClienteIntegracion::PERMISO_ALTA, ClienteIntegracion::PERMISO_DIRECTORIO],
    'activo' => true,
]);

$clientId = "grupo-05-demo-$sufijo";
$callback = 'https://grupo05.campus.test/callback';
OidcClient::create([
    'client_id' => $clientId,
    'nombre' => 'App del grupo 05 (demo)',
    'redirect_uris' => [$callback],
]);

echo json_encode(['sufijo' => $sufijo, 'api_key' => $llave, 'oidc' => ['client_id' => $clientId, 'callback' => $callback]], JSON_PRETTY_PRINT), PHP_EOL;
