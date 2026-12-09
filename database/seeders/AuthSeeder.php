<?php

namespace Database\Seeders;

use App\Models\OidcClient;
use App\Models\Usuario;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/** SOLO desarrollo: `php artisan db:seed --class=AuthSeeder`. Ajustar 'codigo' si B definió otro formato. */
class AuthSeeder extends Seeder
{
    public function run(): void
    {
        abort_if(app()->environment('production'), 403);

        $admin = Usuario::updateOrCreate(['correo' => 'admin@campus.test'], [
            'codigo' => 'ADMIN-0001', 'nombres' => 'Admin', 'apellidos' => 'Prueba',
            'password' => Hash::make('Cambiar-Esto-123!'), 'estado' => 'ACTIVO',
            'activado_en' => now(),
        ]);
        $admin->roles()->syncWithoutDetaching(['ADMIN']); // Roles N:M (tabla usuario_rol)

        OidcClient::updateOrCreate(['client_id' => 'app-demo'], [
            'nombre' => 'App demo',
            'secret_hash' => null,   // público + PKCE
            'redirect_uris' => ['http://localhost:5174/callback'],
            'post_logout_redirect_uris' => ['http://localhost:5174/'],
        ]);
    }
}
