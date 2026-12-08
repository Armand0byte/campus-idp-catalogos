<?php

namespace App\Clients\Catalogos;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Catálogos desplegado aparte: consume GET {url}/facultades con la llave de lectura en X-API-Key
 * (contrato en docs/catalogos.md) y recorre todas las páginas.
 */
class ClienteCatalogosHttp implements ClienteCatalogos
{
    private const POR_PAGINA = 100;

    private const PAGINAS_MAXIMAS = 50;

    public function __construct(
        private readonly string $url,
        private readonly string $apiKey,
        private readonly int $timeout = 5,
    ) {}

    public function facultadesActivas(): array
    {
        if ($this->url === '' || $this->apiKey === '') {
            throw new CatalogosNoDisponiblesException('Faltan USUARIOS_CATALOGOS_URL o USUARIOS_CATALOGOS_API_KEY.');
        }

        $facultades = [];
        $pagina = 1;

        do {
            $cuerpo = $this->pedir($pagina);

            foreach ($cuerpo['data'] as $f) {
                if (! is_array($f) || ! isset($f['id'], $f['codigo'], $f['nombre'])) {
                    // Respuesta con otra forma: mejor 503 que rechazar unidades válidas con un 422 engañoso.
                    throw new CatalogosNoDisponiblesException('Catálogos respondió con un formato inesperado.');
                }
                $facultades[(string) $f['id']] = ['codigo' => (string) $f['codigo'], 'nombre' => (string) $f['nombre']];
            }

            $ultima = (int) ($cuerpo['meta']['ultima_pagina'] ?? 1);
        } while (++$pagina <= min($ultima, self::PAGINAS_MAXIMAS));

        return $facultades;
    }

    private function pedir(int $pagina): array
    {
        try {
            $respuesta = Http::baseUrl(rtrim($this->url, '/'))
                ->timeout($this->timeout)
                ->retry(2, 200, throw: false)
                ->acceptJson()
                ->withHeaders(['X-API-Key' => $this->apiKey])
                ->get('/facultades', ['pagina' => $pagina, 'por_pagina' => self::POR_PAGINA]);
        } catch (Throwable $e) {
            throw new CatalogosNoDisponiblesException('Catálogos no respondió.', previous: $e);
        }

        if (! $respuesta->successful() || ! is_array($respuesta->json('data'))) {
            throw new CatalogosNoDisponiblesException("Catálogos respondió HTTP {$respuesta->status()}.");
        }

        return $respuesta->json();
    }
}
