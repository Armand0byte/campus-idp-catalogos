<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de roles acordado con los grupos que usan el IdP (2026-12-09).
 *
 * - INSTITUCIONAL: roles de la universidad que comparten todas las aplicaciones.
 * - Gnn: roles propios de la aplicación de cada grupo. Llevan el prefijo del grupo para que
 *   el administrador de una aplicación nunca sea ADMIN del IdP ni choque con otro grupo.
 * - `prioridad`: menor número = más privilegio. Define el `rol` principal del JWT.
 * - SOPORTE se retira; quien lo tenía pasa a EMPLEADO.
 */
return new class extends Migration
{
    private const ROLES = [
        ['codigo' => 'ADMIN', 'nombre' => 'Administrador del IdP', 'ambito' => 'INSTITUCIONAL', 'prioridad' => 10,
            'descripcion' => 'Gestiona las cuentas y los roles del proveedor de identidad.'],
        ['codigo' => 'VICEDECANO', 'nombre' => 'Vicedecano', 'ambito' => 'INSTITUCIONAL', 'prioridad' => 20, 'descripcion' => null],
        ['codigo' => 'DIRECTOR_ESCUELA', 'nombre' => 'Director de escuela', 'ambito' => 'INSTITUCIONAL', 'prioridad' => 30, 'descripcion' => null],
        ['codigo' => 'JEFE_DEPARTAMENTO', 'nombre' => 'Jefe de departamento', 'ambito' => 'INSTITUCIONAL', 'prioridad' => 40, 'descripcion' => null],
        ['codigo' => 'DOCENTE', 'nombre' => 'Docente', 'ambito' => 'INSTITUCIONAL', 'prioridad' => 50, 'descripcion' => null],
        ['codigo' => 'EMPLEADO', 'nombre' => 'Empleado', 'ambito' => 'INSTITUCIONAL', 'prioridad' => 60,
            'descripcion' => 'Personal administrativo de la universidad.'],
        ['codigo' => 'EGRESADO', 'nombre' => 'Egresado', 'ambito' => 'INSTITUCIONAL', 'prioridad' => 70,
            'descripcion' => 'Terminó su plan de estudios; puede tener también ESTUDIANTE.'],
        ['codigo' => 'ESTUDIANTE', 'nombre' => 'Estudiante', 'ambito' => 'INSTITUCIONAL', 'prioridad' => 80, 'descripcion' => null],

        ['codigo' => 'G02_ADMIN', 'nombre' => 'Administrador', 'ambito' => 'G02', 'prioridad' => 110, 'descripcion' => null],
        ['codigo' => 'G02_ENCARGADO', 'nombre' => 'Encargado', 'ambito' => 'G02', 'prioridad' => 120, 'descripcion' => null],
        ['codigo' => 'G04_DIRECTOR_BIBLIOTECA', 'nombre' => 'Director de biblioteca', 'ambito' => 'G04', 'prioridad' => 210, 'descripcion' => null],
        ['codigo' => 'G04_BIBLIOTECARIO', 'nombre' => 'Bibliotecario', 'ambito' => 'G04', 'prioridad' => 220, 'descripcion' => null],
        ['codigo' => 'G05_COLECTOR_GENERAL', 'nombre' => 'Colector general', 'ambito' => 'G05', 'prioridad' => 310,
            'descripcion' => 'Administra la aplicación del grupo 5.'],
        ['codigo' => 'G05_COLECTOR', 'nombre' => 'Colector', 'ambito' => 'G05', 'prioridad' => 320, 'descripcion' => null],
        ['codigo' => 'G06_ADMIN', 'nombre' => 'Administrador', 'ambito' => 'G06', 'prioridad' => 410, 'descripcion' => null],
        ['codigo' => 'G06_COORDINADOR_TG', 'nombre' => 'Coordinador de trabajo de grado', 'ambito' => 'G06', 'prioridad' => 420, 'descripcion' => null],
        ['codigo' => 'G07_ADMIN_MENSAJERIA', 'nombre' => 'Administrador de mensajería', 'ambito' => 'G07', 'prioridad' => 510, 'descripcion' => null],
        ['codigo' => 'G08_ADMIN_SISTEMA', 'nombre' => 'Administrador del sistema', 'ambito' => 'G08', 'prioridad' => 610, 'descripcion' => null],
    ];

    private const ANTERIORES = ['ADMIN', 'DOCENTE', 'ESTUDIANTE'];

    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            $table->string('ambito', 20)->default('INSTITUCIONAL');
            $table->unsignedSmallInteger('prioridad')->default(1000);
            $table->string('descripcion', 255)->nullable();
        });

        DB::transaction(function () {
            foreach (self::ROLES as $rol) {
                DB::table('roles')->updateOrInsert(['codigo' => $rol['codigo']], $rol);
            }

            DB::table('usuario_rol')->insertUsing(
                ['usuario_id', 'rol_codigo', 'asignado_por', 'asignado_en'],
                DB::table('usuario_rol as s')
                    ->select('s.usuario_id', DB::raw("'EMPLEADO'"), 's.asignado_por', 's.asignado_en')
                    ->where('s.rol_codigo', 'SOPORTE')
                    ->whereNotExists(fn ($q) => $q->from('usuario_rol as e')
                        ->whereColumn('e.usuario_id', 's.usuario_id')
                        ->where('e.rol_codigo', 'EMPLEADO'))
            );
            DB::table('usuario_rol')->where('rol_codigo', 'SOPORTE')->delete();
            DB::table('roles')->where('codigo', 'SOPORTE')->delete();
        });

        Schema::table('roles', function (Blueprint $table) {
            $table->index(['ambito', 'prioridad']);
        });
    }

    public function down(): void
    {
        $nuevos = array_diff(array_column(self::ROLES, 'codigo'), self::ANTERIORES);

        DB::transaction(function () use ($nuevos) {
            DB::table('roles')->insert(['codigo' => 'SOPORTE', 'nombre' => 'Soporte técnico']);
            DB::table('usuario_rol')->whereIn('rol_codigo', $nuevos)->delete();
            DB::table('roles')->whereIn('codigo', $nuevos)->delete();
        });

        Schema::table('roles', function (Blueprint $table) {
            $table->dropIndex(['ambito', 'prioridad']);
            $table->dropColumn(['ambito', 'prioridad', 'descripcion']);
        });
    }
};
