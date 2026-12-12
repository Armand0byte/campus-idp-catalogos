<?php

namespace Tests\Feature;

use App\Http\Middleware\AutorizarConsultaCatalogos;
use App\Models\Usuario;
use App\Services\TokenService;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\AutenticaConJwt;
use Tests\TestCase;

/**
 * Seguridad de las rutas protegidas de /api/v1 frente a las tres fallas de credencial que pide la rúbrica,
 * cada una en su propia prueba y sobre TODAS las rutas protegidas:
 *
 *   1. sin token        → 401 (ERR_NO_AUTENTICADO; en catálogos ERR_CREDENCIAL)
 *   2. token expirado   → 401 ERR_TOKEN_INVALIDO
 *   3. token manipulado → 401 ERR_TOKEN_INVALIDO (payload alterado o corrupto, firma alterada, alg none,
 *                         confusión HS256 con la llave pública y firma con otra llave)
 *
 * Los tokens defectuosos se construyen a partir de uno VÁLIDO de una cuenta ACTIVA, de modo que lo único que
 * falla es la credencial: si el 401 viniera de otra causa, la prueba de control lo delataría.
 */
class RutasProtegidasTokenTest extends TestCase
{
    use RefreshDatabase, AutenticaConJwt;

    private const ID = '00000000-0000-4000-8000-000000000001';
    private const CODIGO = 'ESC-001';

    private const SIN_TOKEN = 'ERR_NO_AUTENTICADO';
    private const SIN_CREDENCIAL_CATALOGOS = 'ERR_CREDENCIAL';
    private const TOKEN_INVALIDO = 'ERR_TOKEN_INVALIDO';

    /** @var array{privada: string, publica: string}|null */
    private static ?array $otraLlave = null;

    private Usuario $estudiante;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarJwt();

        // Estudiante activo: sin privilegios, así un token con el rol alterado a ADMIN sería una escalada real.
        $this->estudiante = Usuario::create([
            'codigo' => 'T-TOKEN-001', 'correo' => 'estudiante.token@campus.test', 'nombres' => 'Eva',
            'apellidos' => 'Token', 'password' => Hash::make('Clave-Valida-123!'), 'estado' => 'ACTIVO',
        ]);
        $this->estudiante->roles()->attach('ESTUDIANTE');
    }

    /* ------------------------------------------------------------------ rutas protegidas */

    /**
     * Rutas de /api/v1 que exigen una sesión (middleware `jwt` o consulta de catálogos con Bearer).
     * Cada elemento: [método, uri tal como está en routes/api.php, error_code cuando NO hay credencial].
     * La prueba `test_la_lista_cubre_todas_las_rutas_protegidas` falla si se agrega una ruta protegida
     * y no se incluye aquí.
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    private static function rutasProtegidas(): array
    {
        $sin = self::SIN_TOKEN;
        $cat = self::SIN_CREDENCIAL_CATALOGOS;

        return [
            ['GET', 'api/v1/auth/me', $sin],
            ['GET', 'api/v1/auth/sesiones', $sin],
            ['POST', 'api/v1/auth/logout-all', $sin],
            ['POST', 'api/v1/auth/cambiar-clave', $sin],

            ['GET', 'api/v1/usuarios', $sin],
            ['POST', 'api/v1/usuarios', $sin],
            ['GET', 'api/v1/usuarios/roles', $sin],
            ['GET', 'api/v1/usuarios/unidades', $sin],
            ['POST', 'api/v1/usuarios/importaciones', $sin],
            ['GET', 'api/v1/usuarios/{id}', $sin],
            ['PATCH', 'api/v1/usuarios/{id}/roles', $sin],
            ['POST', 'api/v1/usuarios/{id}/baja', $sin],
            ['POST', 'api/v1/usuarios/{id}/activacion', $sin],

            ['GET', 'api/v1/catalogos/unidades', $cat],
            ['GET', 'api/v1/catalogos/carreras', $cat],
            ['GET', 'api/v1/catalogos/carreras/{id}/planes', $cat],
            ['GET', 'api/v1/catalogos/facultades', $cat],
            ['GET', 'api/v1/catalogos/escuelas', $cat],
            ['GET', 'api/v1/catalogos/escuelas/{codigo}/plan', $cat],
            ['GET', 'api/v1/catalogos/escuelas/{codigo}/materias', $cat],
        ];
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string}> */
    public static function rutas(): iterable
    {
        foreach (self::rutasProtegidas() as [$metodo, $uri, $codigo]) {
            yield "$metodo /$uri" => [$metodo, $uri, $codigo];
        }
    }

    /** Un subconjunto representativo (sesión, administración y catálogos) para las manipulaciones menos frecuentes. */
    private const REPRESENTATIVAS = ['api/v1/auth/me', 'api/v1/usuarios', 'api/v1/catalogos/facultades'];

    /** @return iterable<string, array{0: string, 1: string, 2: string}> */
    public static function manipulacionesEnRutasRepresentativas(): iterable
    {
        $variantes = [
            'firma_alterada', 'payload_con_un_caracter_cambiado', 'payload_no_es_json',
            'alg_none_sin_firma', 'alg_hs256_con_llave_publica', 'firmado_con_otra_llave',
        ];
        foreach ($variantes as $variante) {
            foreach (self::rutasProtegidas() as [$metodo, $uri]) {
                if (in_array($uri, self::REPRESENTATIVAS, true)) {
                    yield "$variante · $metodo /$uri" => [$variante, $metodo, $uri];
                }
            }
        }
    }

    /* ------------------------------------------------------------------ 1. sin token */

    #[DataProvider('rutas')]
    public function test_sin_token_responde_401(string $metodo, string $uri, string $codigoEsperado): void
    {
        $this->peticion($metodo, $uri)
            ->assertStatus(401)
            ->assertJsonPath('error_code', $codigoEsperado);
    }

    /* ------------------------------------------------------------------ 2. token expirado */

    #[DataProvider('rutas')]
    public function test_token_expirado_responde_401(string $metodo, string $uri, string $codigoSinToken): void
    {
        $this->peticion($metodo, $uri, $this->tokenExpirado())
            ->assertStatus(401)
            ->assertJsonPath('error_code', self::TOKEN_INVALIDO);
    }

    /* ------------------------------------------------------------------ 3. token manipulado */

    /** El caso clásico: un estudiante edita su propio payload para volverse ADMIN y conserva la firma original. */
    #[DataProvider('rutas')]
    public function test_token_manipulado_con_payload_alterado_responde_401(string $metodo, string $uri, string $codigoSinToken): void
    {
        $this->peticion($metodo, $uri, $this->tokenConPayloadAlterado())
            ->assertStatus(401)
            ->assertJsonPath('error_code', self::TOKEN_INVALIDO);
    }

    #[DataProvider('manipulacionesEnRutasRepresentativas')]
    public function test_otras_manipulaciones_del_token_responden_401(string $variante, string $metodo, string $uri): void
    {
        $this->peticion($metodo, $uri, $this->tokenManipulado($variante))
            ->assertStatus(401)
            ->assertJsonPath('error_code', self::TOKEN_INVALIDO);
    }

    /* ------------------------------------------------------------------ control y cobertura */

    /**
     * Control: el mismo usuario con un token vigente SÍ entra. Así se demuestra que los 401 de arriba se deben
     * a la credencial defectuosa y no a que la cuenta, la clave o la configuración de la prueba estén mal.
     */
    public function test_control_el_token_vigente_del_mismo_usuario_es_aceptado(): void
    {
        $this->withToken($this->tokenVigente())
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('usuario.correo', $this->estudiante->correo);
    }

    public function test_la_lista_cubre_todas_las_rutas_protegidas_de_api_v1(): void
    {
        $reales = [];
        foreach (Route::getRoutes()->getRoutes() as $ruta) {
            if (! str_starts_with($ruta->uri(), 'api/v1/')) {
                continue;
            }
            $middleware = $ruta->gatherMiddleware();
            if (! in_array('jwt', $middleware, true) && ! in_array(AutorizarConsultaCatalogos::class, $middleware, true)) {
                continue;
            }
            foreach (array_diff($ruta->methods(), ['HEAD']) as $metodo) {
                $reales[] = $metodo.' '.$ruta->uri();
            }
        }

        $cubiertas = array_map(fn (array $r) => $r[0].' '.$r[1], self::rutasProtegidas());

        $this->assertEqualsCanonicalizing(
            $reales,
            $cubiertas,
            'La lista de rutas protegidas de esta prueba no coincide con routes/api.php: agrega o quita la ruta en rutasProtegidas().'
        );
    }

    /* ------------------------------------------------------------------ construcción de peticiones y tokens */

    private function peticion(string $metodo, string $uri, ?string $token = null): \Illuminate\Testing\TestResponse
    {
        $ruta = '/'.str_replace(['{id}', '{codigo}'], [self::ID, self::CODIGO], $uri);
        $cliente = $token === null ? $this : $this->withToken($token);

        return $cliente->json($metodo, $ruta);
    }

    /** JWT real y vigente emitido por la aplicación para el estudiante. */
    private function tokenVigente(): string
    {
        [$jwt] = app(TokenService::class)->emitirAccessToken($this->estudiante->load('roles'));

        return $jwt;
    }

    /** Claims del token vigente (sin verificar), para reutilizarlos en los tokens defectuosos. */
    private function claims(): array
    {
        return json_decode(self::desdeBase64Url(explode('.', $this->tokenVigente())[1]), true, 512, JSON_THROW_ON_ERROR);
    }

    /** Mismos claims, firma RS256 correcta, pero vencido hace 2 minutos (el margen de reloj del servidor es de 5 s). */
    private function tokenExpirado(): string
    {
        $ahora = time();
        $claims = array_merge($this->claims(), ['iat' => $ahora - 1020, 'nbf' => $ahora - 1020, 'exp' => $ahora - 120]);

        return JWT::encode($claims, file_get_contents(config('oidc.private_key_path')), 'RS256', config('oidc.kid'));
    }

    private function tokenConPayloadAlterado(): string
    {
        [$cabecera, , $firma] = explode('.', $this->tokenVigente());
        $claims = array_merge($this->claims(), ['rol' => 'ADMIN', 'roles' => ['ADMIN']]);

        return $cabecera.'.'.self::aBase64Url(json_encode($claims)).'.'.$firma;
    }

    private function tokenManipulado(string $variante): string
    {
        $vigente = $this->tokenVigente();
        [$cabecera, $payload, $firma] = explode('.', $vigente);
        $claims = $this->claims();

        return match ($variante) {
            // Se cambia el primer carácter de la firma (aporta 6 bits útiles; el último carácter podría no alterar los bytes).
            'firma_alterada' => $cabecera.'.'.$payload.'.'.(($firma[0] === 'A' ? 'B' : 'A').substr($firma, 1)),

            // Edición «a mano» del payload: un solo carácter distinto. Según dónde caiga, el JSON queda inválido
            // (antes de D-07 eso era un 500) o válido con otro valor; en ambos casos la firma ya no coincide.
            'payload_con_un_caracter_cambiado' => $cabecera.'.'.substr($payload, 0, 20).($payload[20] === 'A' ? 'B' : 'A').substr($payload, 21).'.'.$firma,

            // Payload que no es JSON (D-07: php-jwt lanza DomainException, que antes escapaba como 500).
            'payload_no_es_json' => $cabecera.'.'.self::aBase64Url('esto no es json').'.'.$firma,

            // Ataque «alg: none»: cabecera sin algoritmo y firma vacía.
            'alg_none_sin_firma' => self::aBase64Url(json_encode(['alg' => 'none', 'typ' => 'JWT'])).'.'.$payload.'.',

            // Confusión de algoritmo: HS256 usando la llave PÚBLICA (conocida) como secreto compartido.
            'alg_hs256_con_llave_publica' => $this->firmarHs256($claims, file_get_contents(config('oidc.public_key_path'))),

            // Token bien formado y vigente, pero firmado con una llave RSA que no es la del servidor.
            'firmado_con_otra_llave' => JWT::encode($claims, $this->otraLlavePrivada(), 'RS256', config('oidc.kid')),
        };
    }

    private function firmarHs256(array $claims, string $secreto): string
    {
        $cuerpo = self::aBase64Url(json_encode(['alg' => 'HS256', 'typ' => 'JWT'])).'.'.self::aBase64Url(json_encode($claims));

        return $cuerpo.'.'.self::aBase64Url(hash_hmac('sha256', $cuerpo, $secreto, true));
    }

    private function otraLlavePrivada(): string
    {
        if (self::$otraLlave === null) {
            $llave = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
            openssl_pkey_export($llave, $privada);
            self::$otraLlave = ['privada' => $privada, 'publica' => openssl_pkey_get_details($llave)['key']];
        }

        return self::$otraLlave['privada'];
    }

    private static function aBase64Url(string $datos): string
    {
        return rtrim(strtr(base64_encode($datos), '+/', '-_'), '=');
    }

    private static function desdeBase64Url(string $datos): string
    {
        return base64_decode(strtr($datos, '-_', '+/'));
    }
}
