<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tokens_cuenta', function (Blueprint $table) {
            $table->id();
            $table->uuid('usuario_id');
            $table->enum('tipo', ['ACTIVACION', 'RECUPERACION']);
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expira_en');
            $table->timestamp('usado_en')->nullable();
            $table->timestamps();

            $table->foreign('usuario_id')
                ->references('id')
                ->on('usuarios')
                ->cascadeOnDelete();

            $table->index(['usuario_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tokens_cuenta');
    }
};
