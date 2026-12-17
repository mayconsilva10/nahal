<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Resposta automática (Modo Copiloto, §9): a organização autoriza o assistente a responder sozinho
     * o que ele sabe, e cada mensagem enviada por ele fica marcada.
     */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->boolean('auto_reply')->default(false)->after('interview');
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->boolean('sent_by_assistant')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('auto_reply');
        });

        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn('sent_by_assistant');
        });
    }
};
