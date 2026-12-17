<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * O que o assistente aprendeu do cliente nas conversas:
     * assistant_filled = campos que ele preencheu sozinho ({campo: {evidence, at}});
     * assistant_suggestions = o que ficou para o prestador decidir (lista de sugestões, ver ClientDetailsRecorder).
     */
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->json('assistant_filled')->nullable()->after('last_contact_at');
            $table->json('assistant_suggestions')->nullable()->after('assistant_filled');
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn(['assistant_filled', 'assistant_suggestions']);
        });
    }
};
