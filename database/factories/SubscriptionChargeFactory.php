<?php

namespace Database\Factories;

use App\Enums\ChargeStatus;
use App\Models\Organization;
use App\Models\SubscriptionCharge;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionCharge>
 */
class SubscriptionChargeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'stripe_invoice_id' => 'in_'.fake()->unique()->regexify('[A-Za-z0-9]{24}'),
            'status' => ChargeStatus::Paid,
            'amount' => 6900,
            'currency' => 'BRL',
            'discount_amount' => 0,
            'payment_method' => 'card',
            'charged_at' => now(),
        ];
    }

    public function failed(): static
    {
        return $this->state(fn (): array => ['status' => ChargeStatus::Failed]);
    }
}
