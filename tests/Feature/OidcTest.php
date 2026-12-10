<?php

namespace Tests\Feature;

use App\Models\OidcClient;
use App\Models\Usuario;
use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\AutenticaConJwt;
use Tests\TestCase;

class OidcTest extends TestCase
{
    use RefreshDatabase, AutenticaConJwt;

    private const CALLBACK = 'https://grupo08.example.test/callback?from=campus';
    private const VERIFIER = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    private const SECRET = 'prueba-solo-local-clave-123!!';

    private Usuario $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurarJwt();
        config(['oidc.issuer' => 'https://idp.example.test']);
        $this->user = Usuario::create([
            'codigo' => 'OIDC-TEST', 'nombres' => 'Nombre', 'apellidos' => 'Prueba',
            'correo' => 'oidc@example.test', 'estado' => 'ACTIVO', 'password' => Hash::make(self::SECRET),
        ]);
        OidcClient::create(['client_id' => 'grupo-08-app', 'nombre' => 'Piloto', 'redirect_uris' => [self::CALLBACK]]);
        OidcClient::create(['client_id' => 'otro', 'nombre' => 'Otro', 'redirect_uris' => [self::CALLBACK]]);
    }

    public function test_piloto_callback_pkce_jwks_userinfo_y_cierre_global(): void
    {
        $this->getJson('/.well-known/openid-configuration')->assertOk()
            ->assertJsonPath('token_endpoint', 'https://idp.example.test/oidc/token');
        $jwks = $this->getJson('/.well-known/jwks.json')->assertOk()->json();
        $this->assertSame(['kty', 'use', 'alg', 'kid', 'n', 'e'], array_keys($jwks['keys'][0]));

        $code = $this->loginOidc();
        $this->exchange($code, ['client_id' => 'otro'])->assertBadRequest()->assertJsonPath('error', 'invalid_grant');
        $this->exchange($code, ['redirect_uri' => self::CALLBACK.'&extra=1'])->assertBadRequest()->assertJsonPath('error', 'invalid_grant');
        $this->exchange($code, ['code_verifier' => str_repeat('Z', 43)])->assertBadRequest()->assertJsonPath('error', 'invalid_grant');
        $tokens = $this->exchange($code)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
        $this->exchange($code)->assertBadRequest()->assertJsonPath('error', 'invalid_grant');

        $id = JWT::decode($tokens['id_token'], JWK::parseKeySet($jwks));
        $this->assertSame('grupo-08-app', $id->aud);
        $this->assertSame('nonce 0 ', $id->nonce);
        $this->assertSame($this->user->id, $id->sub);
        $this->withToken($tokens['access_token'])->getJson('/oidc/userinfo')
            ->assertOk()->assertJsonPath('sub', $this->user->id)->assertJsonPath('email', 'oidc@example.test');
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->assertDatabaseHas('bitacora', ['accion' => 'INICIO_SESION', 'actor_id' => $this->user->id]);

        $pwa = $this->postJson('/api/v1/auth/login', ['correo' => $this->user->correo, 'password' => self::SECRET])->assertOk();
        $this->withToken($pwa->json('access_token'))->postJson('/api/v1/auth/logout-all')->assertNoContent();
        $this->withToken($tokens['access_token'])->getJson('/oidc/userinfo')->assertUnauthorized()->assertJsonPath('error', 'invalid_token');
        $this->get($this->authorization())->assertRedirect(route('oidc.login'));
    }

    public function test_rechaza_callback_inexacto_y_codigo_expirado(): void
    {
        $this->getJson($this->authorization(['redirect_uri' => 'https://attacker.example.test/callback']))
            ->assertBadRequest()->assertHeaderMissing('Location');
        $code = $this->loginOidc();
        DB::table('oidc_authorization_codes')->update(['expires_at' => time() - 1]);
        $this->exchange($code)->assertBadRequest()->assertJsonPath('error', 'invalid_grant');
    }

    public function test_cliente_confidencial_exige_basic_ademas_de_pkce(): void
    {
        $secret = 'secreto-del-cliente-de-prueba-123!';
        OidcClient::where('client_id', 'grupo-08-app')->update(['secret_hash' => Hash::make($secret)]);
        $code = $this->loginOidc();
        $this->exchange($code)->assertUnauthorized()->assertJsonPath('error', 'invalid_client');
        $this->withHeader('Authorization', 'Basic '.base64_encode('grupo-08-app:incorrecto'))
            ->post('/oidc/token', [
                'grant_type' => 'authorization_code', 'code' => $code,
                'redirect_uri' => self::CALLBACK, 'code_verifier' => self::VERIFIER,
            ])->assertUnauthorized()->assertJsonPath('error', 'invalid_client');
        $this->withHeader('Authorization', 'Basic '.base64_encode('grupo-08-app:'.$secret))
            ->post('/oidc/token', [
                'grant_type' => 'authorization_code', 'code' => $code,
                'redirect_uri' => self::CALLBACK, 'code_verifier' => self::VERIFIER,
            ])->assertOk();
    }

    public function test_userinfo_rechaza_token_expirado_o_de_firma_invalida(): void
    {
        $claims = ['iss' => config('oidc.issuer'), 'aud' => config('oidc.issuer').'/oidc/userinfo',
            'sub' => $this->user->id, 'jti' => (string) \Illuminate\Support\Str::uuid(), 'iat' => time() - 300];
        $kid = config('oidc.kid');
        $expired = JWT::encode($claims + ['exp' => time() - 120], file_get_contents(config('oidc.private_key_path')), 'RS256', $kid);
        $other = openssl_pkey_new(['private_key_bits' => 2048]);
        $invalid = JWT::encode($claims + ['exp' => time() + 120], $other, 'RS256', $kid);
        foreach ([$expired, $invalid] as $token) {
            $this->withToken($token)->getJson('/oidc/userinfo')->assertUnauthorized()->assertJsonPath('error', 'invalid_token');
        }
    }

    private function authorization(array $overrides = []): string
    {
        return '/oidc/authorize?'.http_build_query($overrides + [
            'client_id' => 'grupo-08-app', 'redirect_uri' => self::CALLBACK, 'response_type' => 'code',
            'scope' => 'openid profile email', 'nonce' => 'nonce 0 ', 'state' => ' state 0 ',
            'code_challenge_method' => 'S256',
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', self::VERIFIER, true)), '+/', '-_'), '='),
        ]);
    }

    private function loginOidc(): string
    {
        $this->get($this->authorization())->assertRedirect(route('oidc.login'));
        $this->get('/oidc/login')->assertOk();
        $response = $this->post('/oidc/login', ['correo' => $this->user->correo, 'password' => self::SECRET])->assertStatus(303);
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith(self::CALLBACK.'&', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame(' state 0 ', $query['state']);

        return $query['code'];
    }

    private function exchange(string $code, array $overrides = [])
    {
        return $this->post('/oidc/token', $overrides + [
            'grant_type' => 'authorization_code', 'code' => $code, 'client_id' => 'grupo-08-app',
            'redirect_uri' => self::CALLBACK, 'code_verifier' => self::VERIFIER,
        ]);
    }
}
