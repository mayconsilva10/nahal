<?php

namespace Database\Factories;

use App\Enums\WhatsAppAccountStatus;
use App\Models\Organization;
use App\Models\WhatsAppAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WhatsAppAccount>
 */
class WhatsAppAccountFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'business_account_id' => (string) fake()->unique()->numerify('1##############'),
            'phone_number_id' => (string) fake()->unique()->numerify('1##############'),
            'display_phone_number' => '+55 11 9'.fake()->numerify('####-####'),
            'verified_name' => fake()->company(),
            'access_token' => 'EAAG'.fake()->sha256(),
            'status' => WhatsAppAccountStatus::Connected,
            'connected_at' => now(),
            'last_checked_at' => now(),
        ];
    }

    public function disconnected(): static
    {
        return $this->state(fn (): array => ['status' => WhatsAppAccountStatus::Disconnected]);
    }
}
