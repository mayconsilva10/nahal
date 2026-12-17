<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cupons de desconto criados no admin. Cada um tem um Coupon e um Promotion Code no Stripe.
     */
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('stripe_coupon_id');
            $table->string('stripe_promotion_code_id');
            $table->string('discount_type', 20);
            $table->unsignedTinyInteger('percent_off')->nullable();
            $table->json('amounts_off')->nullable();
            $table->string('duration', 20);
            $table->unsignedSmallInteger('duration_in_months')->nullable();
            $table->unsignedInteger('max_redemptions')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedInteger('times_redeemed')->default(0);
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupons');
    }
};
