<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dias e horários de trabalho do prestador (usados nos horários livres da agenda e pelo assistente).
     */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->json('working_hours')->nullable()->after('assistant_permissions');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn('working_hours');
        });
    }
};
