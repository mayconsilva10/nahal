<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dados formais, redes sociais e endereço do negócio, para o assistente conhecer melhor o prestador.
     */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('legal_name')->nullable()->after('name');
            $table->string('document', 18)->nullable()->after('legal_name');
            $table->string('instagram')->nullable()->after('services_summary');
            $table->string('facebook')->nullable()->after('instagram');
            $table->string('website')->nullable()->after('facebook');
            $table->string('zip_code', 9)->nullable()->after('website');
            $table->string('street')->nullable()->after('zip_code');
            $table->string('address_number', 20)->nullable()->after('street');
            $table->string('address_complement')->nullable()->after('address_number');
            $table->string('neighborhood')->nullable()->after('address_complement');
            $table->boolean('share_address')->default(false)->after('neighborhood');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn([
                'legal_name', 'document', 'instagram', 'facebook', 'website',
                'zip_code', 'street', 'address_number', 'address_complement', 'neighborhood', 'share_address',
            ]);
        });
    }
};
