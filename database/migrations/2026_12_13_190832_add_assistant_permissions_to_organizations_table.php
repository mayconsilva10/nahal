<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Permissões do assistente (§9.3): o que o prestador deixou o assistente fazer sozinho.
     * Nulo = padrão (tudo o que é permitido liberado).
     */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->json('assistant_permissions')->nullable()->after('auto_reply');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('assistant_permissions');
        });
    }
};
