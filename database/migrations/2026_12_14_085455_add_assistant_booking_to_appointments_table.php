<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Marcações feitas pelo assistente nas conversas do WhatsApp: o que ele fez, a frase do cliente e
     * o horário anterior (para desfazer uma remarcação), até o prestador conferir.
     */
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignId('conversation_id')->nullable()->after('service_order_id')->constrained()->nullOnDelete();
            $table->boolean('booked_by_assistant')->default(false)->after('notes');
            $table->string('assistant_action')->nullable()->after('booked_by_assistant');
            $table->text('assistant_evidence')->nullable()->after('assistant_action');
            $table->timestamp('assistant_previous_starts_at')->nullable()->after('assistant_evidence');
            $table->string('assistant_previous_status')->nullable()->after('assistant_previous_starts_at');
            $table->timestamp('assistant_acted_at')->nullable()->after('assistant_previous_status');
            $table->timestamp('assistant_reviewed_at')->nullable()->after('assistant_acted_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('conversation_id');
            $table->dropColumn([
                'booked_by_assistant',
                'assistant_action',
                'assistant_evidence',
                'assistant_previous_starts_at',
                'assistant_previous_status',
                'assistant_acted_at',
                'assistant_reviewed_at',
            ]);
        });
    }
};
