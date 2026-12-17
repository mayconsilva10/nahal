<?php

namespace Database\Factories;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\WhatsAppAccount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Conversation>
 */
class ConversationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'whatsapp_account_id' => WhatsAppAccount::factory(),
            'organization_id' => fn (array $attributes): int => WhatsAppAccount::findOrFail($attributes['whatsapp_account_id'])->organization_id,
            'contact_id' => fn (array $attributes): int => Contact::factory()->create(['organization_id' => $attributes['organization_id']])->id,
            'last_inbound_at' => now()->subMinutes(5),
            'last_message_at' => now()->subMinutes(5),
            'unread_count' => 0,
        ];
    }

    /**
     * Cliente escreveu há mais de 24 h: só templates podem ser enviados.
     */
    public function withClosedWindow(): static
    {
        return $this->state(fn (): array => [
            'last_inbound_at' => now()->subHours(Conversation::SERVICE_WINDOW_HOURS + 1),
            'last_message_at' => now()->subHours(Conversation::SERVICE_WINDOW_HOURS + 1),
        ]);
    }
}
