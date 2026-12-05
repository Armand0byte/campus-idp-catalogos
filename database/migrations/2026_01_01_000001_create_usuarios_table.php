<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('usuarios', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('codigo', 50)->unique();
            $table->string('nombres', 120);
            $table->string('apellidos', 120);
            $table->string('correo', 180)->unique();
            $table->string('password')->nullable(); // Null mientras está PENDIENTE
            $table->enum('rol', ['ADMIN', 'DOCENTE', 'ESTUDIANTE', 'SOPORTE'])->default('ESTUDIANTE');
            $table->enum('estado', ['PENDIENTE', 'ACTIVO', 'INACTIVO'])->default('PENDIENTE');
            $table->timestamp('activado_en')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usuarios');
    }
};
