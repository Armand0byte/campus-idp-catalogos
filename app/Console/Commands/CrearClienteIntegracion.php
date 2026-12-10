<?php

namespace App\Console\Commands;

use App\Models\ClienteIntegracion;
use Illuminate\Console\Command;

class CrearClienteIntegracion extends Command
{
    protected $signature = 'integraciones:crear-cliente
        {codigo : Código del sistema, p. ej. G04}
        {nombre : Nombre del sistema, p. ej. "Biblioteca"}
        {--alta : También puede dar de alta estudiantes y docentes (solo Registro Académico)}';

    protected $description = 'Registra un sistema del campus y genera su llave X-API-Key (se muestra una sola vez)';

    public function handle(): int
    {
        $codigo = strtoupper(trim((string) $this->argument('codigo')));
        $nombre = trim((string) $this->argument('nombre'));

        if (! preg_match('/^[A-Z0-9_-]{2,20}$/', $codigo)) {
            $this->error('El código debe tener de 2 a 20 letras, números, guiones o guiones bajos (p. ej. G04).');

            return self::FAILURE;
        }
        if ($nombre === '' || mb_strlen($nombre) > 120) {
            $this->error('El nombre es obligatorio y admite hasta 120 caracteres.');

            return self::FAILURE;
        }
        if (ClienteIntegracion::where('codigo', $codigo)->exists()) {
            $this->error("Ya existe el sistema {$codigo}. Para darle una llave nueva usa integraciones:rotar {$codigo}.");

            return self::FAILURE;
        }

        $permisos = [ClienteIntegracion::PERMISO_DIRECTORIO];
        if ($this->option('alta')) {
            $permisos[] = ClienteIntegracion::PERMISO_ALTA;
        }

        $llave = ClienteIntegracion::generarLlave();
        ClienteIntegracion::create([
            'codigo' => $codigo,
            'nombre' => $nombre,
            'llave_sha256' => ClienteIntegracion::hashLlave($llave),
            'permisos' => $permisos,
        ]);

        MostrarLlave::en($this, $codigo, $nombre, $permisos, $llave);

        return self::SUCCESS;
    }
}
