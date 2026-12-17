<?php

namespace Database\Factories;

use App\Enums\UsageEventType;
use App\Models\Organization;
use App\Models\UsageEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UsageEvent>
 */
class UsageEventFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'type' => UsageEventType::AiCall,
            'units' => 1,
            'tokens' => fake()->numberBetween(100, 3000),
            'occurred_at' => now(),
        ];
    }

    public function whatsAppTemplate(): static
    {
        return $this->state(fn (): array => ['type' => UsageEventType::WhatsAppTemplate, 'tokens' => null]);
    }
}
