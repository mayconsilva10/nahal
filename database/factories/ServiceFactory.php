<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\Service;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'name' => ucfirst(fake()->unique()->words(3, true)),
            'description' => fake()->sentence(),
            'category' => 'Manutenção',
            'price_type' => 'fixed',
            'price' => fake()->randomFloat(2, 80, 500),
            'duration' => '1 hora',
            'region' => null,
            'conditions' => null,
            'has_photo' => false,
            'active' => true,
        ];
    }

    /**
     * Serviço com preço "sob avaliação" (sem valor).
     */
    public function underEvaluation(): static
    {
        return $this->state(fn (): array => ['price_type' => 'evaluation', 'price' => null]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['active' => false]);
    }
}
