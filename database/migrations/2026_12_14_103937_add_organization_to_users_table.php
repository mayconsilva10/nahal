<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cada usuário pertence a uma organização; senha opcional (conta só com Google, Facebook ou Apple) e foto do perfil.
     *
     * A organização é nullable só porque o SQLite não aceita acrescentar coluna obrigatória sem valor padrão;
     * o cadastro sempre grava a organização junto com o usuário.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('organization_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->string('avatar_url')->nullable()->after('email_verified_at');
            $table->string('password')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_id');
            $table->dropColumn('avatar_url');
            $table->string('password')->nullable(false)->change();
        });
    }
};
