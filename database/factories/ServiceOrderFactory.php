<?php

namespace Database\Factories;

use App\Models\Contact;
use App\Models\Organization;
use App\Models\ServiceOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceOrder>
 */
class ServiceOrderFactory extends Factory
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
            'service' => 'Instalação de ar-condicionado',
            'address' => fake()->streetAddress(),
            'scheduled_at' => null,
            'status' => 'Aguardando execução',
            'total' => 450,
            'description' => 'Instalação de split 12.000 BTUs.',
            'materials' => [],
            'photos' => [],
            'history' => [
                ['date' => now()->subDay()->toIso8601String(), 'icon' => 'clipboard-check', 'title' => 'Ordem criada', 'description' => null],
            ],
        ];
    }

    /**
     * Marcada na agenda.
     */
    public function scheduled(): static
    {
        return $this->state(fn (): array => [
            'status' => 'Agendado',
            'scheduled_at' => now()->addDay()->setTime(9, 0),
        ]);
    }

    /**
     * Já começou.
     */
    public function inProgress(): static
    {
        return $this->state(fn (): array => [
            'status' => 'Em andamento',
            'scheduled_at' => now()->setTime(8, 0),
            'started_at' => now()->setTime(8, 5),
        ]);
    }

    /**
     * Serviço já feito.
     */
    public function completed(): static
    {
        return $this->state(fn (): array => [
            'status' => 'Concluído',
            'scheduled_at' => now()->subDays(2)->setTime(8, 0),
            'started_at' => now()->subDays(2)->setTime(8, 5),
            'completed_at' => now()->subDays(2)->setTime(10, 0),
        ]);
    }
}
