<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bitácora de solo inserción para las operaciones de gestión de usuarios (altas, bajas, roles, cargas CSV
 * y llamadas de integración). No guarda contraseñas ni tokens.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bitacora', function (Blueprint $table) {
            $table->id();
            $table->enum('actor_tipo', ['USUARIO', 'INTEGRACION', 'SISTEMA']);
            $table->string('actor_id', 64)->nullable(); // UUID del usuario o nombre de la integración (p. ej. REGISTRO)
            $table->string('accion', 60);
            $table->string('entidad', 60);
            $table->string('entidad_id', 64)->nullable();
            $table->json('datos')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('creado_en')->useCurrent();

            $table->index(['entidad', 'entidad_id']);
            $table->index(['actor_tipo', 'actor_id']);
            $table->index(['accion', 'creado_en']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bitacora');
    }
};
