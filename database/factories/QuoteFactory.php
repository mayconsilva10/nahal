<?php

namespace Database\Factories;

use App\Models\Contact;
use App\Models\Organization;
use App\Models\Quote;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Quote>
 */
class QuoteFactory extends Factory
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
            'items' => [
                ['type' => 'custom', 'catalog_id' => null, 'name' => 'Instalação de ar-condicionado', 'quantity' => 1, 'unit_price' => 450.0],
            ],
            'discount_type' => 'amount',
            'discount_value' => 0,
            'conditions' => 'Pagamento via Pix na conclusão do serviço.',
            'validity_days' => 7,
            'valid_until' => now()->addDays(7)->endOfDay(),
            'status' => 'Rascunho',
        ];
    }

    /**
     * Enviado ao cliente e esperando a resposta.
     */
    public function sent(): static
    {
        return $this->state(fn (): array => [
            'status' => 'Enviado',
            'sent_at' => now()->subHour(),
        ]);
    }
}
