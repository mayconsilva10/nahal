<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * País, moeda, fuso e idioma do assistente do negócio. Organizações existentes: Brasil, real, São Paulo e português.
     */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('country', 2)->default('BR')->after('name');
            $table->string('currency', 3)->default('BRL')->after('country');
            $table->string('timezone', 64)->default('America/Sao_Paulo')->after('currency');
            $table->string('assistant_locale', 10)->default('pt_BR')->after('timezone');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['country', 'currency', 'timezone', 'assistant_locale']);
        });
    }
};
