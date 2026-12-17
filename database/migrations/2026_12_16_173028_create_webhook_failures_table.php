<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Avisos de webhook recusados ou que deram erro (base dos logs do admin).
     */
    public function up(): void
    {
        Schema::create('webhook_failures', function (Blueprint $table) {
            $table->id();
            $table->string('source', 20);
            $table->string('event_id')->nullable();
            $table->string('event_type')->nullable();
            $table->text('reason');
            $table->longText('payload')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['source', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('webhook_failures');
    }
};
