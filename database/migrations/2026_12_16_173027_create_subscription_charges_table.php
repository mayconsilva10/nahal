<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Histórico de cobranças do plano (uma linha por cobrança do Stripe e situação). Valores em centavos da moeda.
     */
    public function up(): void
    {
        Schema::create('subscription_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('stripe_invoice_id');
            $table->string('status', 20);
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3);
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->string('stripe_discount_id')->nullable();
            $table->string('payment_method', 20)->default('card');
            $table->timestamp('charged_at');
            $table->timestamps();

            $table->unique(['stripe_invoice_id', 'status']);
            $table->index(['organization_id', 'charged_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_charges');
    }
};
