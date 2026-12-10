<?php

namespace App\Http\Controllers\Oidc;

use App\Exceptions\AuthException;
use App\Http\Controllers\Controller;
use App\Models\OidcClient;
use App\Models\Usuario;
use App\Repositories\BitacoraRepository;
use App\Services\CredencialesService;
use App\Services\TokenService;
use App\Support\ActorBitacora;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use League\OAuth2\Server\CodeChallengeVerifiers\S256Verifier;
use League\OAuth2\Server\Exception\OAuthServerException as OAuthError;
use Symfony\Component\HttpFoundation\Response;

class OidcController extends Controller
{
    private const SCOPES = ['openid', 'profile', 'email'];

    public function __construct(
        private readonly TokenService $tokens,
        private readonly CredencialesService $credentials,
        private readonly BitacoraRepository $audit,
        private readonly S256Verifier $pkce,
    ) {}

    public function discovery(): Response
    {
        $issuer = rtrim(config('oidc.issuer'), '/');

        return response()->json([
            'issuer' => $issuer,
            'authorization_endpoint' => $issuer.'/oidc/authorize',
            'token_endpoint' => $issuer.'/oidc/token',
            'userinfo_endpoint' => $issuer.'/oidc/userinfo',
            'jwks_uri' => $issuer.'/.well-known/jwks.json',
            'scopes_supported' => self::SCOPES,
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query'],
            'grant_types_supported' => ['authorization_code'],
            'code_challenge_methods_supported' => ['S256'],
            'subject_types_supported' => ['public'],
            'request_parameter_supported' => false,
            'request_uri_parameter_supported' => false,
            'claims_parameter_supported' => false,
            'id_token_signing_alg_values_supported' => ['RS256'],
            'token_endpoint_auth_methods_supported' => ['none', 'client_secret_basic'],
            'claims_supported' => ['sub', 'iss', 'aud', 'exp', 'iat', 'auth_time', 'nonce', 'name', 'given_name', 'family_name', 'email', 'rol', 'roles'],
        ]);
    }

    public function jwks(): Response
    {
        return response()->json($this->tokens->jwks())->header('Cache-Control', 'public, max-age=300');
    }

    public function authorizeEndpoint(Request $request): Response
    {
        $input = $request->query->all();
        $validator = Validator::make($input, [
            'client_id' => 'required|string|max:255',
            'redirect_uri' => 'required|string|max:2048',
        ]);
        if ($validator->fails()) {
            return $this->error('invalid_request', 'client_id y redirect_uri son obligatorios.');
        }
        $client = $this->client($input['client_id']);
        $uri = $input['redirect_uri'];
        if (! $client || ! in_array($uri, $client->redirect_uris, true)) {
            return $this->error('invalid_request', 'Cliente o callback no registrado.');
        }

        $state = $input['state'] ?? null;
        if ($state !== null && (! is_string($state) || strlen($state) > 1024)) {
            return $this->error('invalid_request', 'state no es válido.');
        }

        $parameters = Validator::make($input, [
            'response_type' => 'required|string',
            'response_mode' => 'sometimes|in:query',
            'scope' => 'required|string|max:100',
            'code_challenge' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{43}$/D'],
            'code_challenge_method' => 'required|in:S256',
            'nonce' => 'sometimes|required|string|max:255',
            'prompt' => 'sometimes|in:login,none',
        ]);
        if ($parameters->fails() || array_key_exists('request', $input) || array_key_exists('request_uri', $input)
            || array_key_exists('max_age', $input)) {
            return $this->callback($uri, $state, ['error' => 'invalid_request']);
        }
        if ($input['response_type'] !== 'code') {
            return $this->callback($uri, $state, ['error' => 'unsupported_response_type']);
        }
        $scopes = array_unique(explode(' ', $input['scope']));
        if (! in_array('openid', $scopes, true) || array_diff($scopes, self::SCOPES)) {
            return $this->callback($uri, $state, ['error' => 'invalid_scope']);
        }

        $flow = [
            'client_id' => $client->client_id, 'redirect_uri' => $uri,
            'scope' => implode(' ', $scopes), 'challenge' => $input['code_challenge'],
            'state' => $state, 'nonce' => $input['nonce'] ?? null, 'start' => time(),
        ];

        if (($input['prompt'] ?? null) !== 'login' && ($user = $this->sessionUser($request))) {
            return $this->issue($client, $flow, $user, (int) $request->session()->get('oidc.auth_time'));
        }
        if (($input['prompt'] ?? null) === 'none') {
            return $this->callback($uri, $state, ['error' => 'login_required']);
        }

        $request->session()->put('oidc.pending', $flow);
        return redirect()->route('oidc.login')->header('Cache-Control', 'no-store');
    }

    public function loginForm(Request $request): Response
    {
        $flow = $this->pending($request);
        if (! $flow) {
            return $this->error('invalid_request', 'Inicia el acceso desde tu aplicación.');
        }

        return response()->view('oidc.login')->header('Cache-Control', 'no-store');
    }

    public function loginSubmit(Request $request): Response
    {
        $flow = $this->pending($request);
        $client = $flow ? $this->client($flow['client_id']) : null;
        if (! $client || ! in_array($flow['redirect_uri'], $client->redirect_uris, true)) {
            return $this->error('invalid_request', 'Solicitud de acceso caducada o no registrada.');
        }

        $input = Validator::make($request->only('correo', 'password'), [
            'correo' => 'required|email|max:180',
            'password' => 'required|string|max:200',
        ]);
        if ($input->fails()) {
            return redirect()->route('oidc.login')->withErrors(['correo' => 'Ingresa tu correo y contraseña.']);
        }
        try {
            $user = $this->credentials->verificar($input->validated()['correo'], $input->validated()['password']);
        } catch (AuthException $error) {
            return redirect()->route('oidc.login')->withErrors(['correo' => $error->getMessage()]);
        }

        $time = time();
        $this->audit->registrar(ActorBitacora::usuario($user->id, $request), 'INICIO_SESION', 'usuario', $user->id, [
            'canal' => 'OIDC', 'client_id' => $client->client_id,
        ]);
        $request->session()->regenerate(true);
        $request->session()->forget('oidc.pending');
        $request->session()->put('oidc', [
            'usuario' => $user->id, 'generation' => (int) $user->generacion_sesion, 'auth_time' => $time,
        ]);

        return $this->issue($client, $flow, $user, $time);
    }

    public function token(Request $request): Response
    {
        $input = $request->request->all();
        try {
            if (($input['grant_type'] ?? null) !== 'authorization_code') {
                throw OAuthError::unsupportedGrantType();
            }
            $data = Validator::make($input, [
                'code' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
                'redirect_uri' => 'required|string|max:2048',
                'code_verifier' => ['required', 'string', 'regex:/^[A-Za-z0-9._~-]{43,128}$/D'],
                'client_id' => 'sometimes|required|string|max:255',
            ]);
            if ($data->fails() || array_key_exists('client_secret', $input)) {
                throw OAuthError::invalidRequest('authorization_code');
            }
            $basic = $request->getUser();
            $id = $basic === null ? ($input['client_id'] ?? '') : urldecode($basic);
            $client = $this->client($id);
            if (($basic !== null && isset($input['client_id'])) || ! $client
                || ($client->secret_hash === null && $basic !== null)
                || ($client->secret_hash !== null && ($basic === null
                    || ! Hash::check(urldecode((string) $request->getPassword()), $client->secret_hash)))) {
                return $this->error('invalid_client', 'Autenticación de cliente no válida.', 401, ['WWW-Authenticate' => 'Basic realm="Campus"']);
            }
            $hash = hash('sha256', $input['code']);

            $result = DB::transaction(function () use ($client, $hash, $input) {
                $record = DB::table('oidc_authorization_codes')->where('code_hash', $hash)->lockForUpdate()->first();
                if (! $record || (int) $record->oidc_client_id !== (int) $client->id
                    || $record->expires_at <= time() || $record->redirect_uri !== $input['redirect_uri']
                    || ! in_array($record->redirect_uri, $client->redirect_uris, true)
                    || ! $this->pkce->verifyCodeChallenge($input['code_verifier'], $record->challenge)) {
                    throw OAuthError::invalidGrant();
                }
                $user = Usuario::find($record->usuario_id);
                if (! $user || $user->estado !== 'ACTIVO' || (int) $user->generacion_sesion !== (int) $record->generation) {
                    throw OAuthError::invalidGrant();
                }

                $scopes = explode(' ', $record->scope);
                [$access, $ttl] = $this->tokens->emitirAccessToken($user, [
                    'scope' => $record->scope, 'client_id' => $client->client_id,
                ]);
                $idToken = $this->tokens->emitirIdToken($user, $client->client_id, $record->nonce, (int) $record->auth_time, $scopes);
                DB::table('oidc_authorization_codes')->where('code_hash', $hash)->delete();

                return [
                    'access_token' => $access, 'token_type' => 'Bearer', 'expires_in' => $ttl,
                    'id_token' => $idToken, 'scope' => $record->scope,
                ];
            }, 3);
        } catch (OAuthError $error) {
            return $this->error($error->getErrorType(), $error->getMessage(), $error->getHttpStatusCode());
        }

        return response()->json($result, 200, ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }

    public function userinfo(Request $request): Response
    {
        $claims = $request->attributes->get('jwt');
        $scopes = explode(' ', $claims->scope ?? '');
        if (! in_array('openid', $scopes, true) || ! isset($claims->client_id) || ! $this->client($claims->client_id)) {
            return $this->error('invalid_token', 'Token OIDC no válido.', 401, ['WWW-Authenticate' => 'Bearer error="invalid_token"']);
        }

        return response()->json($this->tokens->perfilOidc($request->user(), $scopes), 200, ['Cache-Control' => 'no-store']);
    }

    public function logoutForm(): Response
    {
        return response()->view('oidc.logout')->header('Cache-Control', 'no-store');
    }

    public function logout(Request $request): Response
    {
        if ($user = $this->sessionUser($request)) {
            $this->tokens->revocarTodosDeUsuario($user->id);
        }
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent()->header('Cache-Control', 'no-store');
    }

    private function sessionUser(Request $request): ?Usuario
    {
        $id = $request->session()->get('oidc.usuario');
        $user = $id ? Usuario::find($id) : null;

        return $user?->estado === 'ACTIVO'
            && (int) $user->generacion_sesion === $request->session()->get('oidc.generation') ? $user : null;
    }

    private function pending(Request $request): ?array
    {
        $flow = $request->session()->get('oidc.pending');

        return is_array($flow) && $flow['start'] > time() - 300 ? $flow : null;
    }

    private function client(string $id): ?OidcClient
    {
        return OidcClient::where('client_id', $id)->where('activo', true)->first();
    }

    private function issue(OidcClient $client, array $flow, Usuario $user, int $authTime): Response
    {
        $code = bin2hex(random_bytes(32));
        DB::table('oidc_authorization_codes')->insert([
            'code_hash' => hash('sha256', $code), 'oidc_client_id' => $client->id,
            'usuario_id' => $user->id, 'redirect_uri' => $flow['redirect_uri'],
            'scope' => $flow['scope'], 'challenge' => $flow['challenge'], 'nonce' => $flow['nonce'],
            'generation' => (int) $user->generacion_sesion, 'auth_time' => $authTime,
            'expires_at' => time() + config('oidc.code_ttl'),
        ]);

        return $this->callback($flow['redirect_uri'], $flow['state'], ['code' => $code]);
    }

    private function callback(string $uri, ?string $state, array $params): Response
    {
        if ($state !== null) {
            $params['state'] = $state;
        }
        $separator = str_contains($uri, '?') ? '&' : '?';

        return redirect()->away($uri.$separator.http_build_query($params, '', '&', PHP_QUERY_RFC3986), 303)
            ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    private function error(string $error, string $description, int $status = 400, array $headers = []): Response
    {
        return response()->json(['error' => $error, 'error_description' => $description], $status,
            $headers + ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache']);
    }
}
