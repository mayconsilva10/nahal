<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cupom do admin usado em cada cobrança (nulo sem desconto ou com desconto que não é de um cupom nosso).
     */
    public function up(): void
    {
        Schema::table('subscription_charges', function (Blueprint $table) {
            $table->foreignId('coupon_id')->nullable()->after('stripe_discount_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('subscription_charges', function (Blueprint $table) {
            $table->dropConstrainedForeignId('coupon_id');
        });
    }
};
