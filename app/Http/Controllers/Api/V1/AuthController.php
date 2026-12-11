<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AuthException;
use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Repositories\BitacoraRepository;
use App\Services\CredencialesService;
use App\Services\TokenService;
use App\Support\ActorBitacora;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public function __construct(
        private readonly TokenService $tokens,
        private readonly CredencialesService $credenciales,
        private readonly BitacoraRepository $bitacora,
    ) {}

    /** CU-01  POST /api/v1/auth/login */
    public function login(Request $request): JsonResponse
    {
        $d = $this->validar($request, [
            'correo'   => ['required', 'email'],
            'password' => ['required', 'string', 'max:200'],
        ], 'ERR_VALIDACION', 'Ingresa tu correo y contraseña.');

        $usuario = $this->credenciales->verificar($d['correo'], $d['password']);
        $this->bitacora->registrar(ActorBitacora::usuario($usuario->id, $request), 'INICIO_SESION', 'usuario', $usuario->id, ['canal' => 'PWA']);
        return $this->sesion($usuario, $this->tokens->crearRefresh($usuario, $request));
    }

    /** POST /api/v1/auth/refresh — cookie HttpOnly + header X-Requested-With (defensa CSRF extra). */
    public function refresh(Request $request): JsonResponse
    {
        if ($request->header('X-Requested-With') !== 'XMLHttpRequest') {
            throw new AuthException('ERR_SOLICITUD_INVALIDA', 'Solicitud no válida.', 400);
        }
        $plain = (string) $request->cookie(config('oidc.refresh_cookie'));
        if ($plain === '') {
            throw new AuthException('ERR_REFRESH_INVALIDO', 'No hay una sesión activa.', 401);
        }
        [$usuario, $nuevo] = $this->tokens->rotarRefresh($plain, $request);
        return $this->sesion($usuario, $nuevo);
    }

    /**
     * POST /api/v1/auth/logout — idempotente: siempre 204. Funciona solo con la cookie, para que
     * sincronizarLogoutPendiente() del authStore (que no manda Bearer) también revoque.
     */
    public function logout(Request $request)
    {
        if ($plain = (string) $request->cookie(config('oidc.refresh_cookie'))) {
            $this->tokens->revocarFamiliaPorToken($plain);
        }
        if ($jwt = $request->bearerToken()) {
            try { $claims = $this->tokens->decodificarAccess($jwt); } catch (\UnexpectedValueException|AuthException) {}
            if (isset($claims)) $this->tokens->revocarAccess($claims);
        }
        return response()->noContent()->withCookie($this->cookie('', -2880));
    }

    /** GET /api/v1/auth/me */
    public function me(Request $request): JsonResponse
    {
        return response()->json(['usuario' => $this->payloadUsuario($request->user())]);
    }

    /** GET /api/v1/auth/sesiones — sesiones abiertas del titular (RF-12, INT-08). */
    public function sesiones(Request $request): JsonResponse
    {
        $cookie = (string) $request->cookie(config('oidc.refresh_cookie'));

        return response()->json(['data' => $this->tokens->sesionesActivas($request->user(), $cookie !== '' ? $cookie : null)])
            ->header('Cache-Control', 'no-store');
    }

    public function logoutAll(Request $request): Response
    {
        $this->tokens->revocarTodosDeUsuario($request->user()->id);

        return response()->noContent()->withCookie($this->cookie('', -2880));
    }

    /** CU-02  POST /api/v1/auth/cambiar-clave */
    public function cambiarClave(Request $request): JsonResponse
    {
        $usuario = $request->user();
        $d = $this->validar($request, [
            'password_actual'       => ['required', 'string'],
            'password_nueva'        => ['required', 'string', 'different:password_actual',
                Password::min(12)->mixedCase()->numbers()->symbols()],
            'password_confirmacion' => ['required', 'same:password_nueva'],
        ], 'ERR_POLITICA_CLAVE',
            'La contraseña debe tener al menos 12 caracteres, mayúscula, minúscula, número, símbolo, ser distinta a la actual y coincidir con la confirmación.');

        // 422 (no 401): el interceptor de la PWA cierra sesión ante cualquier 401.
        if (! Hash::check($d['password_actual'], $usuario->password)) {
            throw new AuthException('ERR_CLAVE_ACTUAL_INCORRECTA', 'La contraseña actual es incorrecta.', 422);
        }
        $usuario->update(['password' => Hash::make($d['password_nueva'])]);

        // Cierra todas las sesiones (refresh + access vivos) y abre una nueva para este dispositivo.
        $this->tokens->revocarTodosDeUsuario($usuario->id);
        $usuario->refresh();
        return $this->sesion($usuario, $this->tokens->crearRefresh($usuario, $request),
            ['mensaje' => 'Contraseña actualizada. Se cerraron tus otras sesiones.']);
    }

    /* ---------- helpers ---------- */

    private function validar(Request $request, array $reglas, string $codigo, string $mensaje): array
    {
        $v = Validator::make($request->all(), $reglas);
        if ($v->fails()) {
            throw new AuthException($codigo, $mensaje, 422, $v->errors()->toArray());
        }
        return $v->validated();
    }

    private function sesion(Usuario $usuario, string $refresh, array $extra = []): JsonResponse
    {
        [$jwt, $ttl] = $this->tokens->emitirAccessToken($usuario);
        return response()->json($extra + [
            'access_token' => $jwt,
            'token_type'   => 'Bearer',
            'expires_in'   => $ttl,
            'usuario'      => $this->payloadUsuario($usuario),
        ])->withCookie($this->cookie($refresh, (int) (config('oidc.refresh_ttl') / 60)))
          ->header('Cache-Control', 'no-store');
    }

    /** Coincide con UsuarioResumen del OpenAPI (+ "rol" para el guard RBAC de la PWA). */
    private function payloadUsuario(Usuario $u): array
    {
        return [
            'id' => $u->id, 'codigo' => $u->codigo, 'correo' => $u->correo,
            'nombres' => $u->nombres, 'apellidos' => $u->apellidos,
            'estado' => $u->estado, 'rol' => $this->tokens->rol($u), 'roles' => $this->tokens->roles($u),
            'unidad_id' => $u->unidad_id ?? null,
            'creado_en' => $u->created_at?->toIso8601String(),
        ];
    }

    private function cookie(string $valor, int $minutos)
    {
        return cookie(
            name: config('oidc.refresh_cookie'), value: $valor, minutes: $minutos,
            path: config('oidc.refresh_path'), domain: null,
            secure: ! app()->environment('local', 'testing'), httpOnly: true, raw: false, sameSite: 'lax',
        );
    }
}
