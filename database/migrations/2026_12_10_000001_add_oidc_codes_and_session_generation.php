<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->unsignedBigInteger('generacion_sesion')->default(0);
        });
        Schema::table('refresh_tokens', function (Blueprint $table) {
            $table->unsignedBigInteger('generacion_sesion')->default(0);
        });

        Schema::create('oidc_authorization_codes', function (Blueprint $table) {
            $table->string('code_hash', 64)->primary();
            $table->foreignId('oidc_client_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            $table->text('redirect_uri');
            $table->string('challenge', 43);
            $table->string('scope');
            $table->string('nonce')->nullable();
            $table->unsignedBigInteger('generation');
            $table->unsignedBigInteger('auth_time');
            $table->unsignedBigInteger('expires_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('oidc_authorization_codes');
        Schema::table('refresh_tokens', fn (Blueprint $table) => $table->dropColumn('generacion_sesion'));
        Schema::table('usuarios', fn (Blueprint $table) => $table->dropColumn('generacion_sesion'));
    }
};
