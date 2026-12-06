<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planes_estudio', function (Blueprint $table) {
            $table->unsignedBigInteger('id')->primary();
            $table->foreignUuid('facultad_id')->constrained('facultades');
            $table->string('codigo_carrera', 50);
            $table->string('carrera', 255);
            $table->string('anio', 30);
            $table->string('modalidad', 30);
            $table->string('grado', 50);
            $table->string('tipo_titulo', 80);
            $table->string('calidad', 60);
            $table->text('advertencias')->nullable();
        });

        Schema::create('escuelas', function (Blueprint $table) {
            $table->string('codigo', 50)->primary();
            $table->string('nombre', 160);
            $table->foreignId('plan_id')->constrained('planes_estudio');
            $table->enum('estado', ['ACTIVO', 'INACTIVO'])->default('ACTIVO');
        });

        Schema::create('materias_plan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('planes_estudio');
            $table->unsignedBigInteger('id_materia');
            $table->unsignedSmallInteger('ciclo');
            $table->string('codigo', 50);
            $table->string('nombre', 255);
            $table->decimal('uv', 7, 2);
            $table->string('tipo', 65);
            $table->text('prerrequisitos')->nullable();
            $table->text('correquisitos')->nullable();
            $table->decimal('uv_aprobadas_requeridas', 7, 2);
            $table->index(['plan_id', 'ciclo', 'codigo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('materias_plan');
        Schema::dropIfExists('escuelas');
        Schema::dropIfExists('planes_estudio');
    }
};
