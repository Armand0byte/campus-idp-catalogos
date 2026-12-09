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
use Illuminate\Support\Str;

class TokenService
{
    private ?string $priv = null;
    private ?string $pub = null;

    /** Rol principal: el de mayor privilegio (ADMIN > SOPORTE > DOCENTE > ESTUDIANTE). Lo usa la PWA. */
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
    public function emitirAccessToken(Usuario $u): array
    {
        $now = time();
        $ttl = config('oidc.access_ttl');
        $rol = $this->rol($u);
        $jti = (string) Str::uuid();

        $payload = [
            'iss' => config('oidc.issuer'), 'aud' => config('oidc.audience'),
            'sub' => (string) $u->id,
            'iat' => $now, 'nbf' => $now, 'exp' => $now + $ttl, 'jti' => $jti,
            'correo' => $u->correo, 'rol' => $rol, 'roles' => $this->roles($u),
        ];
        return [JWT::encode($payload, $this->privada(), 'RS256', config('oidc.kid')), $ttl, $jti];
    }

    public function emitirIdToken(Usuario $u, string $clientId, ?string $nonce): string
    {
        $now = time();
        $p = [
            'iss' => config('oidc.issuer'), 'aud' => $clientId, 'sub' => (string) $u->id,
            'iat' => $now, 'exp' => $now + 300, 'auth_time' => $now,
            'email' => $u->correo, 'given_name' => $u->nombres, 'family_name' => $u->apellidos,
            'name' => trim("$u->nombres $u->apellidos"), 'rol' => $this->rol($u),
        ];
        if ($nonce) $p['nonce'] = $nonce;
        return JWT::encode($p, $this->privada(), 'RS256', config('oidc.kid'));
    }

    public function decodificarAccess(string $jwt): object
    {
        JWT::$leeway = 5;
        $c = JWT::decode($jwt, new Key($this->publica(), 'RS256'));
        if (($c->iss ?? null) !== config('oidc.issuer') || ($c->aud ?? null) !== config('oidc.audience')) {
            throw new AuthException('ERR_TOKEN_INVALIDO', 'Token no válido.', 401);
        }
        return $c;
    }

    /** Lista negra de un access token concreto hasta su expiración natural. */
    public function revocarAccess(object $claims): void
    {
        Cache::put('jwt:revocado:' . $claims->jti, 1, max(1, $claims->exp - time()));
    }

    /** ¿Este access token fue revocado individualmente o emitido antes de un "cerrar todas las sesiones"? */
    public function estaRevocado(object $claims): bool
    {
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
            if (! $usuario || $usuario->estado !== 'ACTIVO') return null;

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
     * Cierra TODAS las sesiones del usuario: refresh tokens + access tokens ya emitidos
     * (corte inmediato, sin tocar la tabla usuarios). Llamar al restablecer/cambiar clave,
     * dar de baja (CU-06) y actualizar roles (CU-07).
     */
    public function revocarTodosDeUsuario(string $usuarioId): void
    {
        RefreshToken::where('usuario_id', $usuarioId)->whereNull('revocado_en')
            ->update(['revocado_en' => now()]);
        Cache::put('jwt:valido_desde:' . $usuarioId, time(), config('oidc.access_ttl') + 60);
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
