<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Perfil do negócio (cadastro + entrevista), usado pelas telas e pelo assistente de IA.
     */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->string('owner_name')->nullable()->after('name');
            $table->string('activity')->nullable()->after('owner_name');
            $table->string('city')->nullable()->after('activity');
            $table->string('region')->nullable()->after('city');
            $table->string('phone', 32)->nullable()->after('region');
            $table->string('email')->nullable()->after('phone');
            $table->text('services_summary')->nullable()->after('email');
            $table->unsignedTinyInteger('knowledge_progress')->default(0)->after('services_summary');
            $table->json('interview')->nullable()->after('knowledge_progress');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['owner_name', 'activity', 'city', 'region', 'phone', 'email', 'services_summary', 'knowledge_progress', 'interview']);
        });
    }
};
