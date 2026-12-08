<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CU-07: un usuario puede tener varios roles. Reemplaza la columna `usuarios.rol`
 * por el catálogo `roles` y la tabla pivote `usuario_rol`, conservando el rol actual de cada usuario.
 */
return new class extends Migration
{
    // Ordenados de mayor a menor privilegio (lo usa down()).
    private const ROLES = [
        ['codigo' => 'ADMIN', 'nombre' => 'Administrador del IdP'],
        ['codigo' => 'SOPORTE', 'nombre' => 'Soporte técnico'],
        ['codigo' => 'DOCENTE', 'nombre' => 'Docente'],
        ['codigo' => 'ESTUDIANTE', 'nombre' => 'Estudiante'],
    ];

    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->string('codigo', 40)->primary();
            $table->string('nombre', 120);
        });

        DB::table('roles')->insert(self::ROLES);

        Schema::create('usuario_rol', function (Blueprint $table) {
            $table->foreignUuid('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            $table->string('rol_codigo', 40);
            $table->uuid('asignado_por')->nullable(); // Null si lo asignó el sistema o una integración
            $table->timestamp('asignado_en')->useCurrent();

            $table->primary(['usuario_id', 'rol_codigo']);
            $table->foreign('rol_codigo')->references('codigo')->on('roles');
            $table->index('rol_codigo');
        });

        DB::table('usuario_rol')->insertUsing(
            ['usuario_id', 'rol_codigo'],
            DB::table('usuarios')->select('id', 'rol')
        );

        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropColumn('rol');
        });
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->enum('rol', ['ADMIN', 'DOCENTE', 'ESTUDIANTE', 'SOPORTE'])->default('ESTUDIANTE');
        });

        // Con varios roles solo cabe uno en la columna: se conserva el de mayor privilegio.
        foreach (array_reverse(array_column(self::ROLES, 'codigo')) as $rol) {
            DB::table('usuarios')
                ->whereIn('id', DB::table('usuario_rol')->select('usuario_id')->where('rol_codigo', $rol))
                ->update(['rol' => $rol]);
        }

        Schema::dropIfExists('usuario_rol');
        Schema::dropIfExists('roles');
    }
};
