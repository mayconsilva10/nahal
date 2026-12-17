<?php

namespace Database\Factories;

use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'direction' => MessageDirection::Inbound,
            'wa_message_id' => 'wamid.'.fake()->unique()->regexify('[A-Za-z0-9]{32}'),
            'type' => 'text',
            'body' => fake()->sentence(),
            'payload' => null,
            'status' => MessageStatus::Received,
            'sent_at' => now(),
        ];
    }

    public function outbound(MessageStatus $status = MessageStatus::Sent): static
    {
        return $this->state(fn (): array => [
            'direction' => MessageDirection::Outbound,
            'status' => $status,
        ]);
    }
}
