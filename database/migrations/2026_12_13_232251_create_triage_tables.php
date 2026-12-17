<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ficha de triagem: roteiros que o profissional define (o que perguntar e quando atende)
     * e a ficha que o assistente preenche em cada conversa do WhatsApp.
     */
    public function up(): void
    {
        Schema::create('triage_scripts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->json('fields');
            $table->text('accept_when')->nullable();
            $table->text('reject_when')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index(['organization_id', 'active']);
        });

        Schema::create('conversation_triages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('triage_script_id')->nullable()->constrained()->nullOnDelete();
            $table->string('script_name');
            $table->json('fields');
            $table->text('answers');
            $table->string('status', 16);
            $table->text('summary')->nullable();
            $table->string('decision', 16)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversation_triages');
        Schema::dropIfExists('triage_scripts');
    }
};
