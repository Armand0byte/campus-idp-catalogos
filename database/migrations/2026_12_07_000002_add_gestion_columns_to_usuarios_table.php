<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CU-04 / CU-06 e INT-01, INT-04: unidad académica, origen del alta y datos de la baja.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            // Facultad del catálogo. Sin llave foránea: se valida con el cliente de Catálogos (INT-04),
            // que puede estar desplegado aparte.
            $table->uuid('unidad_id')->nullable()->index();
            $table->enum('origen', ['MANUAL', 'CSV', 'REGISTRO'])->default('MANUAL');
            $table->timestamp('dado_baja_en')->nullable();
            $table->uuid('dado_baja_por')->nullable();
            $table->string('motivo_baja', 500)->nullable();

            $table->index('estado');
        });
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropIndex(['estado']);
            $table->dropIndex(['unidad_id']);
            $table->dropColumn(['unidad_id', 'origen', 'dado_baja_en', 'dado_baja_por', 'motivo_baja']);
        });
    }
};
