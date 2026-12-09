<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unidades_organizativas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('codigo', 50);
            $table->string('nombre', 160);
            $table->string('tipo', 40);
            $table->uuid('unidad_padre_id')->nullable();
            $table->string('estado', 16)->default('ACTIVO');
            $table->timestamps();
            $table->unique(['tipo', 'codigo']);
            $table->index(['estado', 'tipo']);
            $table->index('unidad_padre_id');
        });

        Schema::table('unidades_organizativas', function (Blueprint $table) {
            $table->foreign('unidad_padre_id')
                ->references('id')
                ->on('unidades_organizativas')
                ->nullOnDelete();
        });

        Schema::create('carreras', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('codigo', 50)->unique();
            $table->string('nombre', 255);
            $table->string('estado', 16)->default('ACTIVO');
            $table->timestamps();
        });

        Schema::create('carrera_unidades', function (Blueprint $table) {
            $table->foreignUuid('carrera_id')->constrained('carreras')->cascadeOnDelete();
            $table->foreignUuid('unidad_id')->constrained('unidades_organizativas')->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['carrera_id', 'unidad_id']);
        });

        Schema::table('planes_estudio', function (Blueprint $table) {
            $table->foreignUuid('carrera_id')->nullable()->constrained('carreras')->restrictOnDelete();
        });

        $unidadesFacultad = [];
        foreach (DB::table('facultades')->orderBy('codigo')->get() as $facultad) {
            $id = (string) Str::uuid();
            DB::table('unidades_organizativas')->insert([
                'id' => $id,
                'codigo' => $facultad->codigo,
                'nombre' => $facultad->nombre,
                'tipo' => 'FACULTAD',
                'estado' => $facultad->estado,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $unidadesFacultad[(string) $facultad->id] = $id;
        }

        $unidadesEscuela = [];
        foreach (DB::table('escuelas as e')
            ->join('planes_estudio as p', 'p.id', '=', 'e.plan_id')
            ->select('e.codigo', 'e.nombre', 'e.estado', 'p.facultad_id')
            ->orderBy('e.codigo')
            ->get() as $escuela) {
            $id = (string) Str::uuid();
            DB::table('unidades_organizativas')->insert([
                'id' => $id,
                'codigo' => $escuela->codigo,
                'nombre' => $escuela->nombre,
                'tipo' => 'ESCUELA',
                'unidad_padre_id' => $unidadesFacultad[(string) $escuela->facultad_id] ?? null,
                'estado' => $escuela->estado,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $unidadesEscuela[$escuela->codigo] = $id;
        }

        foreach (DB::table('planes_estudio')->orderBy('id')->get() as $plan) {
            $carrera = DB::table('carreras')->where('codigo', $plan->codigo_carrera)->first();
            if ($carrera === null) {
                $carreraId = (string) Str::uuid();
                DB::table('carreras')->insert([
                    'id' => $carreraId,
                    'codigo' => $plan->codigo_carrera,
                    'nombre' => $plan->carrera,
                    'estado' => 'ACTIVO',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $carreraId = (string) $carrera->id;
            }

            DB::table('planes_estudio')->where('id', $plan->id)->update(['carrera_id' => $carreraId]);
        }

        foreach (DB::table('escuelas')->get() as $escuela) {
            $plan = DB::table('planes_estudio')->where('id', $escuela->plan_id)->first();
            $unidadId = $unidadesEscuela[$escuela->codigo] ?? null;
            if ($plan === null || $unidadId === null || $plan->carrera_id === null) {
                continue;
            }

            DB::table('carrera_unidades')->insert([
                'carrera_id' => $plan->carrera_id,
                'unidad_id' => $unidadId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('carrera_unidades');

        Schema::table('planes_estudio', function (Blueprint $table) {
            $table->dropForeign(['carrera_id']);
            $table->dropColumn('carrera_id');
        });

        Schema::dropIfExists('carreras');
        Schema::dropIfExists('unidades_organizativas');
    }
};
