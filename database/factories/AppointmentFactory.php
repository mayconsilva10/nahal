<?php

namespace Database\Factories;

use App\Models\Appointment;
use App\Models\Contact;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Appointment>
 */
class AppointmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'contact_id' => fn (array $attributes): int => Contact::factory()->create(['organization_id' => $attributes['organization_id']])->id,
            'client_name' => fn (array $attributes): string => Contact::findOrFail($attributes['contact_id'])->displayName(),
            'service' => 'Limpeza de ar-condicionado',
            'address' => fake()->streetAddress(),
            'starts_at' => now()->addDay()->setTime(9, 0),
            'duration_minutes' => 60,
            'status' => 'Agendado',
            'notes' => null,
        ];
    }
}
