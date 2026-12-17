<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Código opcional (SKU/referência do prestador) em serviços e produtos, usado para reconhecer
     * itens já cadastrados ao importar uma lista.
     */
    public function up(): void
    {
        foreach (['services', 'products'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('code', 60)->nullable()->after('organization_id');
                $table->index(['organization_id', 'code']);
            });
        }
    }

    public function down(): void
    {
        foreach (['services', 'products'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropIndex(['organization_id', 'code']);
                $table->dropColumn('code');
            });
        }
    }
};
