<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->boolean('answered_by_assistant')->default(false)->after('answered_at');
            $table->text('assistant_evidence')->nullable()->after('answered_by_assistant');
            $table->timestamp('answer_reviewed_at')->nullable()->after('assistant_evidence');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->dropColumn(['answered_by_assistant', 'assistant_evidence', 'answer_reviewed_at']);
        });
    }
};
