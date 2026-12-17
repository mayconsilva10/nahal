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
        Schema::create('quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('client_name');
            $table->json('items');
            $table->string('discount_type')->default('amount');
            $table->decimal('discount_value', 10, 2)->default(0);
            $table->string('discount_reason')->nullable();
            $table->text('conditions')->nullable();
            $table->unsignedSmallInteger('validity_days')->default(7);
            $table->timestamp('valid_until')->nullable();
            $table->string('status')->default('Rascunho');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->string('refusal_reason')->nullable();
            $table->unsignedBigInteger('service_order_id')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quotes');
    }
};
