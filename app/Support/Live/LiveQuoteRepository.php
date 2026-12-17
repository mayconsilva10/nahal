<?php

namespace App\Support\Live;

use App\Models\Organization;
use App\Models\Quote;
use App\Support\Demo\DemoStore;
use App\Support\Demo\QuoteRepository;
use Illuminate\Support\Collection;

/**
 * Orçamentos da organização gravados no banco, no mesmo formato em array usado pelas telas.
 *
 * client_id é o contato do WhatsApp. Orçamentos enviados vencem sozinhos quando passa a validade.
 */
class LiveQuoteRepository extends QuoteRepository
{
    public function __construct(DemoStore $store, private Organization $organization)
    {
        parent::__construct($store);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function all(): Collection
    {
        $this->expireOverdue();

        return $this->organization->quotes()->latest()->latest('id')->get()
            ->map(fn (Quote $quote): array => $this->toRecordArray($quote))
            ->values();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $this->expireOverdue();

        $quote = $this->organization->quotes()->find($id);

        return $quote === null ? null : $this->toRecordArray($quote);
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    public function save(array $record): array
    {
        $attributes = collect($record)->only((new Quote)->getFillable())->except(['organization_id', 'contact_id'])->all();

        if (array_key_exists('client_id', $record)) {
            $attributes['contact_id'] = $record['client_id'];
        }

        $quote = isset($record['id'])
            ? tap($this->organization->quotes()->findOrFail($record['id']))->update($attributes)
            : $this->organization->quotes()->create($attributes);

        return $this->toRecordArray($quote->refresh());
    }

    public function delete(int $id): void
    {
        $this->organization->quotes()->whereKey($id)->delete();
    }

    protected function seed(): array
    {
        return [];
    }

    /**
     * Orçamentos enviados cuja validade já passou viram "Expirado".
     */
    private function expireOverdue(): void
    {
        $this->organization->quotes()
            ->whereIn('status', self::WAITING_STATUSES)
            ->where('valid_until', '<', now())
            ->update(['status' => 'Expirado']);
    }

    /**
     * @return array<string, mixed>
     */
    private function toRecordArray(Quote $quote): array
    {
        return [
            'id' => $quote->id,
            'client_id' => $quote->contact_id,
            'client_name' => $quote->client_name,
            'conversation_id' => $quote->conversation_id,
            'items' => collect($quote->items)->map(fn (array $item): array => [
                'type' => $item['type'] ?? 'custom',
                'catalog_id' => isset($item['catalog_id']) ? (int) $item['catalog_id'] : null,
                'name' => (string) $item['name'],
                'quantity' => (int) $item['quantity'],
                'unit_price' => (float) $item['unit_price'],
            ])->all(),
            'discount_type' => $quote->discount_type,
            'discount_value' => (float) $quote->discount_value,
            'discount_reason' => $quote->discount_reason,
            'conditions' => $quote->conditions,
            'validity_days' => $quote->validity_days,
            'valid_until' => $quote->valid_until,
            'status' => $quote->status,
            'created_at' => $quote->created_at,
            'sent_at' => $quote->sent_at,
            'reminded_at' => $quote->reminded_at,
            'answered_at' => $quote->answered_at,
            'answered_by_assistant' => $quote->answered_by_assistant,
            'assistant_evidence' => $quote->assistant_evidence,
            'answer_reviewed_at' => $quote->answer_reviewed_at,
            'refusal_reason' => $quote->refusal_reason,
            'service_order_id' => $quote->service_order_id,
        ];
    }
}
