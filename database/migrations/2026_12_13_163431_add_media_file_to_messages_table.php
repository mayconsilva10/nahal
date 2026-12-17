<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Arquivo de uma mensagem com mídia, guardado no disco do app: o que o prestador enviou ou,
     * na primeira vez que alguém abre, o que o cliente mandou (a Meta só guarda a mídia por um tempo).
     */
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('media_path')->nullable()->after('media_text');
            $table->string('media_mime_type')->nullable()->after('media_path');
            $table->string('media_name')->nullable()->after('media_mime_type');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn(['media_path', 'media_mime_type', 'media_name']);
        });
    }
};
