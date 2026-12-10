<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sistemas del campus que consumen la API del IdP desde su backend (un registro por grupo).
 * Solo se guarda el hash SHA-256 de su llave; la llave se muestra una vez al crearla.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clientes_integracion', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('codigo', 20)->unique(); // G04, REGISTRO...
            $table->string('nombre', 120);
            $table->char('llave_sha256', 64)->unique();
            $table->json('permisos');
            $table->boolean('activo')->default(true);
            $table->timestamp('ultimo_uso_en')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clientes_integracion');
    }
};
