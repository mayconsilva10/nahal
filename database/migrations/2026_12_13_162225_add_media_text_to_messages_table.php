<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * O que o assistente leu numa mídia recebida: a transcrição de um áudio ou a descrição de uma foto ou PDF.
     * Fica separado de `body`, que guarda só o que o cliente escreveu.
     */
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->text('media_text')->nullable()->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn('media_text');
        });
    }
};
