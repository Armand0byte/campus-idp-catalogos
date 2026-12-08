<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('oidc_clients', function (Blueprint $t) {
            $t->id();
            $t->string('client_id')->unique();
            $t->string('nombre');
            $t->string('secret_hash')->nullable();   // null = cliente público (solo PKCE)
            $t->json('redirect_uris');
            $t->json('post_logout_redirect_uris')->nullable();
            $t->boolean('activo')->default(true);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('oidc_clients');
    }
};
