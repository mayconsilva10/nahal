<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Resultado da análise do assistente (§9, Modo Assistente): sugestão de resposta ou pedido de atendimento humano.
     */
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->text('suggestion_body')->nullable()->after('unread_count');
            $table->string('suggestion_reason')->nullable()->after('suggestion_body');
            $table->foreignId('suggestion_message_id')->nullable()->after('suggestion_reason')->constrained('messages')->nullOnDelete();
            $table->boolean('needs_human')->default(false)->after('suggestion_message_id');
            $table->string('human_reason')->nullable()->after('needs_human');
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('suggestion_message_id');
            $table->dropColumn(['suggestion_body', 'suggestion_reason', 'needs_human', 'human_reason']);
        });
    }
};
