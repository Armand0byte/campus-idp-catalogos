<?php

namespace App\Services;

use App\Exceptions\AuthException;
use App\Models\RefreshToken;
use App\Models\Usuario;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class TokenService
{
    private ?string $priv = null;
    private ?string $pub = null;

    /** Rol principal: el de mayor privilegio según `roles.prioridad` (ADMIN primero). Lo usa la PWA. */
    public function rol(Usuario $u): string
    {
        return $u->rolPrincipal() ?? '';
    }

    /** Todos los roles del usuario (CU-07: un usuario puede tener varios). */
    public function roles(Usuario $u): array
    {
        return $u->codigosRoles();
    }

    /* ---------- Access token (JWT RS256; en la PWA vive solo en memoria) ---------- */

    /** @return array{0:string,1:int,2:string} [jwt, expires_in, jti] */
    public function emitirAccessToken(Usuario $u, array $oidc = []): array
    {
        $now = now()->getTimestamp();
        $ttl = config('oidc.access_ttl');
        $rol = $this->rol($u);
        $jti = (string) Str::uuid();

        $payload = [
            'iss' => config('oidc.issuer'), 'aud' => $this->audiencia($oidc !== []),
            'sub' => (string) $u->id,
            'iat' => $now, 'nbf' => $now, 'exp' => $now + $ttl, 'jti' => $jti,
            'correo' => $u->correo, 'rol' => $rol, 'roles' => $this->roles($u),
            'gen' => (int) $u->generacion_sesion,
        ];
        return [JWT::encode($payload + $oidc, $this->privada(), 'RS256', config('oidc.kid')), $ttl, $jti];
    }

    public function emitirIdToken(Usuario $u, string $clientId, ?string $nonce, int $authTime, array $scopes): string
    {
        $now = now()->getTimestamp();
        $p = [
            'iss' => config('oidc.issuer'), 'aud' => $clientId, 'sub' => (string) $u->id,
            'iat' => $now, 'exp' => $now + 300, 'auth_time' => $authTime,
        ];
        if ($nonce !== null) $p['nonce'] = $nonce;
        $p += $this->perfilOidc($u, $scopes);
        return JWT::encode($p, $this->privada(), 'RS256', config('oidc.kid'));
    }

    public function perfilOidc(Usuario $usuario, array $scopes): array
    {
        $claims = ['sub' => (string) $usuario->id];
        if (in_array('profile', $scopes, true)) {
            $claims += [
                'name' => trim("$usuario->nombres $usuario->apellidos"),
                'given_name' => $usuario->nombres, 'family_name' => $usuario->apellidos,
                'rol' => $this->rol($usuario), 'roles' => $this->roles($usuario),
            ];
        }
        if (in_array('email', $scopes, true)) {
            $claims['email'] = $usuario->correo;
        }
        return $claims;
    }

    public function decodificarAccess(string $jwt, bool $userinfo = false): object
    {
        if (strlen($jwt) > 16384 || ! preg_match('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/D', $jwt)) {
            throw new AuthException('ERR_TOKEN_INVALIDO', 'Token no válido.', 401);
        }
        JWT::$leeway = 5;
        try {
            $c = JWT::decode($jwt, new Key($this->publica(), 'RS256'));
        } catch (\DomainException) {
            // Cabecera o payload con forma de JWT pero que no son JSON válido (token manipulado a mano): 401, no 500.
            throw new AuthException('ERR_TOKEN_INVALIDO', 'Token no válido.', 401);
        }
        if (($c->iss ?? null) !== config('oidc.issuer') || ($c->aud ?? null) !== $this->audiencia($userinfo)
            || ! is_string($c->jti ?? null) || ! Str::isUuid($c->jti)
            || ! is_string($c->sub ?? null) || ! Str::isUuid($c->sub)
            || ! is_int($c->exp ?? null) || ! is_int($c->iat ?? null)) {
            throw new AuthException('ERR_TOKEN_INVALIDO', 'Token no válido.', 401);
        }
        return $c;
    }

    private function audiencia(bool $userinfo): string
    {
        return $userinfo ? config('oidc.issuer').'/oidc/userinfo' : config('oidc.audience');
    }

    /** Lista negra de un access token concreto hasta su expiración natural. */
    public function revocarAccess(object $claims): void
    {
        Cache::put('jwt:revocado:' . $claims->jti, 1, max(1, $claims->exp - time()));
    }

    /** ¿Este access token fue revocado individualmente o emitido antes de un "cerrar todas las sesiones"? */
    public function estaRevocado(object $claims, Usuario $usuario): bool
    {
        if ((int) ($claims->gen ?? 0) !== (int) $usuario->generacion_sesion) return true;
        if (Cache::has('jwt:revocado:' . $claims->jti)) return true;
        $desde = Cache::get('jwt:valido_desde:' . $claims->sub);
        return $desde !== null && $claims->iat < $desde;
    }

    /* ---------- Refresh token (opaco, rotativo, cookie HttpOnly) ---------- */

    public function crearRefresh(Usuario $u, Request $r, ?string $familia = null): string
    {
        $plain = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        RefreshToken::create([
            'usuario_id' => $u->id,
            'familia_id' => $familia ?? (string) Str::uuid(),
            'token_hash' => hash('sha256', $plain),
            'generacion_sesion' => (int) $u->generacion_sesion,
            'ip'         => $r->ip(),
            'user_agent' => Str::limit((string) $r->userAgent(), 250, ''),
            'expira_en'  => now()->addSeconds(config('oidc.refresh_ttl')),
        ]);
        return $plain;
    }

    /**
     * Rota el refresh. Si se reutiliza uno ya usado (posible robo) se revoca toda la familia.
     * @return array{0:Usuario,1:string}
     */
    public function rotarRefresh(string $plain, Request $r): array
    {
        $resultado = DB::transaction(function () use ($plain, $r) {
            $rt = RefreshToken::where('token_hash', hash('sha256', $plain))->lockForUpdate()->first();
            if (! $rt || $rt->revocado_en || $rt->expira_en->isPast()) return null;

            if ($rt->usado_en) {   // reutilización -> revocar familia completa
                RefreshToken::where('familia_id', $rt->familia_id)->whereNull('revocado_en')
                    ->update(['revocado_en' => now()]);
                return null;
            }
            $usuario = Usuario::find($rt->usuario_id);
            if (! $usuario || $usuario->estado !== 'ACTIVO'
                || (int) $usuario->generacion_sesion !== (int) $rt->generacion_sesion) return null;

            $rt->update(['usado_en' => now()]);
            return [$usuario, $this->crearRefresh($usuario, $r, $rt->familia_id)];
        });

        return $resultado ?? throw new AuthException('ERR_REFRESH_INVALIDO', 'Sesión expirada. Inicia sesión de nuevo.', 401);
    }

    public function revocarFamiliaPorToken(string $plain): void
    {
        $rt = RefreshToken::where('token_hash', hash('sha256', $plain))->first();
        if ($rt) {
            RefreshToken::where('familia_id', $rt->familia_id)->whereNull('revocado_en')
                ->update(['revocado_en' => now()]);
        }
    }

    /**
     * Sesiones (dispositivos) abiertas del usuario: una por familia de refresh tokens vigente, o sea sin
     * revocar, sin expirar y de la generación de sesión actual. `$refreshActual` es el valor de la cookie
     * de quien consulta, para marcar cuál es «esta sesión».
     *
     * @return list<array{id:string,iniciada_en:string,ultimo_uso_en:string,ip:?string,dispositivo:?string,actual:bool}>
     */
    public function sesionesActivas(Usuario $u, ?string $refreshActual): array
    {
        $familiaActual = $refreshActual
            ? RefreshToken::where('token_hash', hash('sha256', $refreshActual))->where('usuario_id', $u->id)->value('familia_id')
            : null;

        return RefreshToken::where('usuario_id', $u->id)
            ->whereNull('revocado_en')->whereNull('usado_en')
            ->where('expira_en', '>', now())
            ->where('generacion_sesion', (int) $u->generacion_sesion)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->get()
            ->map(fn (RefreshToken $rt) => [
                'id' => $rt->familia_id,
                // Cada rotación crea un token nuevo en la misma familia: el más antiguo marca el inicio.
                'iniciada_en' => Carbon::parse(RefreshToken::where('familia_id', $rt->familia_id)->min('created_at'))->toIso8601String(),
                'ultimo_uso_en' => $rt->created_at->toIso8601String(),
                'ip' => $rt->ip,
                'dispositivo' => $rt->user_agent,
                'actual' => $familiaActual !== null && $rt->familia_id === $familiaActual,
            ])->all();
    }

    /**
     * Cierra TODAS las sesiones del usuario: refresh tokens + access tokens ya emitidos
     * (corte inmediato, sin tocar la tabla usuarios). Llamar al restablecer/cambiar clave,
     * dar de baja (CU-06) y actualizar roles (CU-07).
     */
    public function revocarTodosDeUsuario(string $usuarioId): void
    {
        DB::transaction(function () use ($usuarioId) {
            Usuario::whereKey($usuarioId)->increment('generacion_sesion');
            RefreshToken::where('usuario_id', $usuarioId)->whereNull('revocado_en')
                ->update(['revocado_en' => now()]);
        }, 3);
    }

    /* ---------- JWKS ---------- */

    public function jwks(): array
    {
        $d = openssl_pkey_get_details(openssl_pkey_get_public($this->publica()));
        $b64 = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        return ['keys' => [[
            'kty' => 'RSA', 'use' => 'sig', 'alg' => 'RS256', 'kid' => config('oidc.kid'),
            'n' => $b64($d['rsa']['n']), 'e' => $b64($d['rsa']['e']),
        ]]];
    }

    private function privada(): string
    {
        return $this->priv ??= file_get_contents(config('oidc.private_key_path'));
    }

    private function publica(): string
    {
        return $this->pub ??= file_get_contents(config('oidc.public_key_path'));
    }
}
