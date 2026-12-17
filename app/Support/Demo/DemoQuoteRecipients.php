<?php

namespace App\Support\Demo;

use App\Support\QuoteRecipients;

/**
 * Clientes fictícios; o envio aparece na conversa simulada, quando houver.
 */
class DemoQuoteRecipients implements QuoteRecipients
{
    public function __construct(
        private ClientRepository $clients,
        private ConversationRepository $conversations,
    ) {}

    public function search(string $term, int $limit = 8): array
    {
        $term = mb_strtolower(trim($term));
        $digits = preg_replace('/\D/', '', $term);

        return $this->clients->all()
            ->filter(fn (array $client): bool => $term === ''
                || str_contains(mb_strtolower($client['name']), $term)
                || (strlen($digits) >= 3 && str_contains(preg_replace('/\D/', '', (string) $client['phone']), $digits)))
            ->when(
                $term === '',
                fn ($clients) => $clients->sortByDesc(fn (array $client): int => $client['last_contact_at']?->getTimestamp() ?? 0),
                fn ($clients) => $clients->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE),
            )
            ->take($limit)
            ->map(fn (array $client): array => $this->toRecipient($client))
            ->values()
            ->all();
    }

    public function hasAny(): bool
    {
        return $this->clients->all()->isNotEmpty();
    }

    public function find(int $clientId): ?array
    {
        $client = $this->clients->find($clientId);

        return $client === null ? null : $this->toRecipient($client);
    }

    /**
     * @param  array<string, mixed>  $client
     * @return array{id: int, name: string, phone: string, details: ?string, interest: ?string, url: ?string}
     */
    private function toRecipient(array $client): array
    {
        return [
            'id' => $client['id'],
            'name' => $client['name'],
            'phone' => $client['phone'],
            'details' => collect([$client['address'] ?? null, $client['neighborhood'] ?? null])->filter()->implode(' - ') ?: null,
            'interest' => $client['interest'] ?? null,
            'url' => route('clientes.show', $client['id']),
        ];
    }

    public function createUrl(): ?string
    {
        return route('clientes.create');
    }

    public function resolveLink(?int $clientId, ?int $conversationId): array
    {
        $conversation = $conversationId ? $this->conversations->find($conversationId) : null;
        $clientId = $clientId ?: ($conversation['client_id'] ?? null);

        if ($clientId === null || $this->clients->find($clientId) === null) {
            return ['client_id' => null, 'conversation_id' => null];
        }

        return [
            'client_id' => $clientId,
            'conversation_id' => $conversation !== null && ($conversation['client_id'] ?? null) === $clientId ? $conversation['id'] : null,
        ];
    }

    public function conversationFor(int $clientId, ?int $conversationId): ?array
    {
        $conversation = ($conversationId ? $this->conversations->find($conversationId) : null)
            ?? $this->conversations->all()->firstWhere('client_id', $clientId);

        return $conversation === null ? null : ['id' => $conversation['id']];
    }

    public function deliveryProblem(int $clientId, ?int $conversationId): ?string
    {
        return null;
    }

    public function deliver(int $clientId, ?int $conversationId, string $message): void
    {
        $conversation = $this->conversationFor($clientId, $conversationId);

        if ($conversation !== null) {
            $this->conversations->send($conversation['id'], $message);
        }
    }

    public function markAsActiveClient(int $clientId): void
    {
        $this->clients->save(['id' => $clientId, 'status' => 'Cliente ativo']);
    }
}
