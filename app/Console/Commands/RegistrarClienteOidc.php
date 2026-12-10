<?php

namespace App\Console\Commands;

use App\Models\OidcClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class RegistrarClienteOidc extends Command
{
    protected $signature = 'oidc:registrar {client_id} {nombre} {callback} {--confidencial : Solicita el secreto sin mostrarlo}';

    protected $description = 'Registra un cliente OIDC con un callback HTTPS exacto';

    public function handle(): int
    {
        $id = $this->argument('client_id');
        $name = $this->argument('nombre');
        $uri = $this->argument('callback');
        $parts = parse_url($uri);
        parse_str($parts['query'] ?? '', $query);
        if (! preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{1,79}$/D', $id) || $name === '' || mb_strlen($name) > 255
            || strlen($uri) > 2048 || ! filter_var($uri, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? '') !== 'https'
            || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])
            || array_intersect(['code', 'error', 'state'], array_keys($query))) {
            $this->error('Usa un identificador válido y una URL HTTPS absoluta sin fragmento, credenciales ni parámetros OIDC.');

            return self::INVALID;
        }
        if (OidcClient::where('client_id', $id)->exists()) {
            $this->error('Ese cliente ya está registrado; no se modificó.');

            return self::FAILURE;
        }

        $hash = null;
        if ($this->option('confidencial')) {
            $secret = $this->secret('Secreto aleatorio acordado con la aplicación');
            if (! is_string($secret) || strlen($secret) < 32 || strlen($secret) > 72) {
                $this->error('El secreto debe tener entre 32 y 72 bytes.');

                return self::INVALID;
            }
            $hash = Hash::make($secret);
        }
        OidcClient::create(['client_id' => $id, 'nombre' => $name, 'redirect_uris' => [$uri], 'secret_hash' => $hash]);
        $this->info("Cliente {$id} registrado.");

        return self::SUCCESS;
    }
}
