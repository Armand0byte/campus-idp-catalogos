<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** La PWA consulta catálogos con la sesión de la persona (CU-09); las otras apps siguen usando su llave. */
class CatalogosConSesionTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'Clave-Valida-123!';
    private const LLAVE = 'llave-de-prueba-catalogos';

    protected function setUp(): void
    {
        parent::setUp();
        $dir = sys_get_temp_dir().'/oidc-cat-'.uniqid();
        mkdir($dir);
        $k = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($k, $priv);
        file_put_contents("$dir/private.pem", $priv);
        file_put_contents("$dir/public.pem", openssl_pkey_get_details($k)['key']);
        config([
            'oidc.private_key_path' => "$dir/private.pem", 'oidc.public_key_path' => "$dir/public.pem",
            'oidc.issuer' => 'http://localhost', 'oidc.audience' => 'campus-api',
            'catalogos.llaves_sha256' => [hash('sha256', self::LLAVE)],
        ]);
    }

    private function sesion(string $rol = 'ESTUDIANTE'): string
    {
        $u = Usuario::create(['codigo' => 'C-001', 'correo' => 'c@campus.test', 'nombres' => 'C', 'apellidos' => 'D',
            'password' => Hash::make(self::CLAVE), 'estado' => 'ACTIVO']);
        $u->roles()->attach($rol);

        return $this->postJson('/api/v1/auth/login', ['correo' => 'c@campus.test', 'password' => self::CLAVE])->assertOk()->json('access_token');
    }

    public function test_cualquier_persona_autenticada_consulta_catalogos_con_su_sesion(): void
    {
        foreach (['/facultades', '/escuelas', '/unidades', '/carreras'] as $ruta) {
            $this->withToken($this->sesion())->getJson('/api/v1/catalogos'.$ruta)->assertOk()->assertJsonStructure(['data', 'meta' => ['pagina', 'total']]);
            Usuario::query()->delete();
        }
    }

    public function test_la_llave_de_otras_apps_sigue_funcionando(): void
    {
        $this->withHeader('X-API-Key', self::LLAVE)->getJson('/api/v1/catalogos/facultades')->assertOk();
    }

    public function test_sin_llave_ni_sesion_responde_401(): void
    {
        $this->getJson('/api/v1/catalogos/facultades')->assertStatus(401)->assertJsonPath('error_code', 'ERR_CREDENCIAL');
    }

    public function test_una_llave_invalida_no_se_rescata_con_una_sesion_valida(): void
    {
        $this->withToken($this->sesion())->withHeader('X-API-Key', 'otra-llave')
            ->getJson('/api/v1/catalogos/facultades')->assertStatus(401)->assertJsonPath('error_code', 'ERR_CREDENCIAL');
    }

    public function test_un_token_basura_o_revocado_no_entra(): void
    {
        // Formato de JWT con firma falsa (los Bearer que ni siquiera son JSON son el defecto D-07, en TokenMalformadoTest).
        $b64 = fn (string $t) => rtrim(strtr(base64_encode($t), '+/', '-_'), '=');
        $falso = $b64('{"alg":"RS256","typ":"JWT"}').'.'.$b64('{"sub":"x"}').'.firmafalsa';
        $this->withToken($falso)->getJson('/api/v1/catalogos/facultades')->assertStatus(401)->assertJsonPath('error_code', 'ERR_TOKEN_INVALIDO');

        $token = $this->sesion();
        $this->withToken($token)->postJson('/api/v1/auth/logout-all')->assertNoContent();
        $this->withToken($token)->getJson('/api/v1/catalogos/facultades')->assertStatus(401)->assertJsonPath('error_code', 'ERR_TOKEN_REVOCADO');
    }

    public function test_una_cuenta_dada_de_baja_pierde_el_acceso_de_inmediato(): void
    {
        $token = $this->sesion();
        Usuario::query()->update(['estado' => 'INACTIVO']);

        $this->withToken($token)->getJson('/api/v1/catalogos/facultades')->assertStatus(401)->assertJsonPath('error_code', 'ERR_CUENTA_NO_ACTIVA');
    }
}
