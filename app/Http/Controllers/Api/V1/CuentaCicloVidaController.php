<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\CuentaCicloVidaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpKernel\Exception\HttpException;

class CuentaCicloVidaController extends Controller
{
    public function __construct(private readonly CuentaCicloVidaService $service) {}

    public function validarToken(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'token' => ['required', 'string', 'min:32'],
            'tipo' => ['required', 'in:ACTIVACION,RECUPERACION'],
        ]);

        if ($validator->fails()) {
            return $this->errorJson(422, 'ERR_VALIDACION', 'Parámetros inválidos.', $validator->errors()->toArray());
        }

        try {
            $registro = $this->service->validarToken($request->string('token'), $request->string('tipo'));

            return response()->json([
                'valido' => true,
                'expira_en' => $registro->expira_en->toIso8601String(),
                'usuario' => [
                    'nombres' => $registro->usuario->nombres,
                    'correo' => $registro->usuario->correo,
                ],
            ]);
        } catch (HttpException $e) {
            return $this->mapearErrorToken($e);
        }
    }

    public function activar(Request $request): JsonResponse
    {
        if ($error = $this->validarCuerpoNuevaClave($request)) {
            return $error;
        }

        try {
            $this->service->activarCuenta($request->string('token'), $request->string('password_nueva'));

            return response()->json([
                'mensaje' => 'Tu cuenta ha sido activada correctamente. Ya puedes iniciar sesión.',
            ]);
        } catch (HttpException $e) {
            return $this->mapearErrorToken($e);
        }
    }

    public function restablecer(Request $request): JsonResponse
    {
        if ($error = $this->validarCuerpoNuevaClave($request)) {
            return $error;
        }

        try {
            $this->service->restablecerClave($request->string('token'), $request->string('password_nueva'));

            return response()->json([
                'mensaje' => 'Contraseña restablecida correctamente. Se cerraron tus sesiones activas.',
            ]);
        } catch (HttpException $e) {
            return $this->mapearErrorToken($e);
        }
    }

    public function recuperar(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'correo' => ['required', 'email'],
        ]);

        if ($validator->fails()) {
            return $this->errorJson(422, 'ERR_VALIDACION', 'Ingresa un correo electrónico válido.', $validator->errors()->toArray());
        }

        $this->service->solicitarRecuperacion($request->string('correo'));

        // Siempre 200 para no revelar qué correos existen en el sistema
        return response()->json([
            'mensaje' => 'Si el correo está registrado y activo, recibirás un enlace para restablecer tu contraseña en unos instantes.',
        ]);
    }

    /**
     * Valida { token, password_nueva, password_confirmacion } de activar y restablecer.
     * Un problema con el token se informa como ERR_VALIDACION (tiene prioridad): el mensaje de la política
     * de contraseña solo sale cuando el fallo es de la contraseña.
     */
    private function validarCuerpoNuevaClave(Request $request): ?JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'token' => ['required', 'string', 'min:32'],
            'password_nueva' => ['required', 'string', Password::min(12)->mixedCase()->numbers()->symbols()],
            'password_confirmacion' => ['required', 'same:password_nueva'],
        ]);

        if (! $validator->fails()) {
            return null;
        }

        $errores = $validator->errors();
        if ($errores->has('token')) {
            return $this->errorJson(
                422,
                'ERR_VALIDACION',
                'El enlace está incompleto o no es válido. Abre de nuevo el enlace que recibiste por correo.',
                ['token' => $errores->get('token')]
            );
        }

        return $this->errorJson(
            422,
            'ERR_POLITICA_CLAVE',
            'La contraseña debe tener al menos 12 caracteres, mayúscula, minúscula, número, símbolo y coincidir con la confirmación.',
            $errores->toArray()
        );
    }

    private function mapearErrorToken(HttpException $e): JsonResponse
    {
        $mensajes = [
            'ERR_TOKEN_INVALIDO' => 'El enlace no es válido.',
            'ERR_TOKEN_USADO' => 'Este enlace ya fue utilizado anteriormente.',
            'ERR_TOKEN_EXPIRADO' => 'El enlace ha expirado. Solicita uno nuevo.',
            'ERR_CUENTA_INACTIVA' => 'La cuenta no se encuentra activa.',
            'ERR_CUENTA_NO_PENDIENTE' => 'Esta cuenta ya no puede activarse. Contacta al administrador.',
        ];

        $codigo = $e->getMessage();

        return $this->errorJson(
            $e->getStatusCode(),
            $codigo,
            $mensajes[$codigo] ?? 'No se pudo procesar la solicitud.'
        );
    }

    private function errorJson(int $status, string $code, string $mensaje, array $detalle = []): JsonResponse
    {
        return response()->json([
            'error_code' => $code,
            'mensaje' => $mensaje,
            'detalle' => $detalle,
        ], $status);
    }
}
