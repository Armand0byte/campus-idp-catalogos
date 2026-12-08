<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refresh_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignUuid('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            $t->uuid('familia_id')->index();          // una familia = una sesión/dispositivo
            $t->char('token_hash', 64)->unique();     // SHA-256, nunca el token en claro
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->timestamp('expira_en');
            $t->timestamp('usado_en')->nullable();    // ya rotado
            $t->timestamp('revocado_en')->nullable();
            $t->timestamps();
            $t->index(['usuario_id', 'revocado_en']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refresh_tokens');
    }
};
