<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Formato del contrato: { error_code, mensaje, detalle } (ver docs/openapi.yaml → ErrorResponse). */
class AuthException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $mensaje,
        public readonly int $status = 401,
        public readonly array $detalle = [],
    ) {
        parent::__construct($mensaje);
    }

    public function render($request): JsonResponse
    {
        if ($request->is('oidc/userinfo')) {
            return response()->json(['error' => 'invalid_token'], 401, [
                'WWW-Authenticate' => 'Bearer error="invalid_token"',
                'Cache-Control' => 'no-store',
            ]);
        }

        return response()->json([
            'error_code' => $this->errorCode,
            'mensaje'    => $this->getMessage(),
            'detalle'    => $this->detalle,
        ], $this->status);
    }
}
