<?php

namespace Database\Factories;

use App\Enums\ExpenseCategory;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\ServiceOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'service_order_id' => null,
            'description' => fake()->randomElement(['Gasolina', 'Fita isolante', 'Broca nova', 'Almoço']),
            'amount' => 80,
            'category' => ExpenseCategory::Other,
            'spent_at' => now()->toDateString(),
        ];
    }

    /**
     * Gasto ligado a uma ordem de serviço (mesma organização da ordem).
     */
    public function forServiceOrder(ServiceOrder $order): static
    {
        return $this->state(fn (): array => [
            'organization_id' => $order->organization_id,
            'service_order_id' => $order->id,
        ]);
    }
}
