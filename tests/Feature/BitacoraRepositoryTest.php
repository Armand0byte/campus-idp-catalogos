<?php

namespace Tests\Feature;

use App\Models\Bitacora;
use App\Repositories\BitacoraRepository;
use App\Support\ActorBitacora;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class BitacoraRepositoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_registra_actor_accion_y_datos_sin_campos_sensibles(): void
    {
        $request = Request::create('/api/v1/usuarios', 'POST', server: [
            'REMOTE_ADDR' => '10.0.0.7',
            'HTTP_USER_AGENT' => 'PHPUnit',
        ]);

        (new BitacoraRepository())->registrar(
            ActorBitacora::usuario('admin-uuid', $request),
            'USUARIO_CREADO',
            'usuario',
            'usuario-uuid',
            ['correo' => 'ana@campus.edu', 'password' => 'secreta', 'extra' => ['token' => 'abc', 'roles' => ['ESTUDIANTE']]],
        );

        $registro = Bitacora::sole();

        $this->assertSame('USUARIO', $registro->actor_tipo);
        $this->assertSame('admin-uuid', $registro->actor_id);
        $this->assertSame('USUARIO_CREADO', $registro->accion);
        $this->assertSame('usuario-uuid', $registro->entidad_id);
        $this->assertSame('10.0.0.7', $registro->ip);
        $this->assertSame('PHPUnit', $registro->user_agent);
        $this->assertSame(
            ['correo' => 'ana@campus.edu', 'extra' => ['roles' => ['ESTUDIANTE']]],
            $registro->datos
        );
        $this->assertNotNull($registro->creado_en);
    }

    public function test_registra_integraciones_y_sistema_sin_datos(): void
    {
        $repo = new BitacoraRepository();

        $repo->registrar(ActorBitacora::integracion('registro'), 'USUARIO_CREADO', 'usuario', 'u-1');
        $repo->registrar(ActorBitacora::sistema(), 'IMPORTACION_CSV', 'importacion');

        $integracion = Bitacora::where('actor_tipo', 'INTEGRACION')->sole();
        $this->assertSame('REGISTRO', $integracion->actor_id);
        $this->assertNull($integracion->datos);

        $sistema = Bitacora::where('actor_tipo', 'SISTEMA')->sole();
        $this->assertNull($sistema->actor_id);
        $this->assertNull(ActorBitacora::sistema()->usuarioId());
    }
}
