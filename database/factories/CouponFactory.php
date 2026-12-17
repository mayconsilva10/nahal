<?php

namespace Database\Factories;

use App\Enums\CouponDiscountType;
use App\Enums\CouponDuration;
use App\Models\Coupon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Coupon>
 */
class CouponFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('CUPOM##??')),
            'stripe_coupon_id' => 'coupon_'.fake()->unique()->bothify('########'),
            'stripe_promotion_code_id' => 'promo_'.fake()->unique()->bothify('########'),
            'discount_type' => CouponDiscountType::Percent,
            'percent_off' => 20,
            'amounts_off' => null,
            'duration' => CouponDuration::Once,
            'duration_in_months' => null,
            'max_redemptions' => null,
            'expires_at' => null,
            'active' => true,
            'times_redeemed' => 0,
            'notes' => null,
        ];
    }

    /**
     * Cupom de valor fixo (centavos por moeda).
     *
     * @param  array<string, int>  $amounts
     */
    public function fixed(array $amounts = ['BRL' => 1000, 'USD' => 200, 'EUR' => 200]): static
    {
        return $this->state(fn (): array => [
            'discount_type' => CouponDiscountType::Fixed,
            'percent_off' => null,
            'amounts_off' => $amounts,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['active' => false]);
    }
}
