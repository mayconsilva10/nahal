<?php

namespace App\Support\Live;

use App\Models\Organization;
use App\Models\ServiceOrder;
use App\Support\Demo\DemoStore;
use App\Support\Demo\ServiceOrderRepository;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Ordens de serviço da organização gravadas no banco, no mesmo formato em array usado pelas telas.
 *
 * client_id é o contato do WhatsApp. Datas do histórico e das fotos ficam em texto ISO no JSON e voltam como datas.
 */
class LiveServiceOrderRepository extends ServiceOrderRepository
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
        return $this->organization->serviceOrders()->latest('id')->get()
            ->map(fn (ServiceOrder $order): array => $this->toRecordArray($order))
            ->values();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $order = $this->organization->serviceOrders()->find($id);

        return $order === null ? null : $this->toRecordArray($order);
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    public function save(array $record): array
    {
        $attributes = collect($record)->only((new ServiceOrder)->getFillable())->except(['organization_id', 'contact_id'])->all();

        if (array_key_exists('client_id', $record)) {
            $attributes['contact_id'] = $record['client_id'];
        }

        foreach (['history', 'photos'] as $list) {
            if (array_key_exists($list, $attributes)) {
                $attributes[$list] = $this->serializeDates($attributes[$list]);
            }
        }

        $order = isset($record['id'])
            ? tap($this->organization->serviceOrders()->findOrFail($record['id']))->update($attributes)
            : $this->organization->serviceOrders()->create($attributes);

        return $this->toRecordArray($order->refresh());
    }

    public function delete(int $id): void
    {
        $this->organization->serviceOrders()->whereKey($id)->delete();
    }

    protected function seed(): array
    {
        return [];
    }

    /**
     * @param  list<array<string, mixed>>|null  $entries
     * @return list<array<string, mixed>>
     */
    private function serializeDates(?array $entries): array
    {
        return collect($entries ?? [])->map(function (array $entry): array {
            foreach (['date', 'added_at'] as $key) {
                if (($entry[$key] ?? null) instanceof CarbonInterface) {
                    $entry[$key] = $entry[$key]->toIso8601String();
                }
            }

            return $entry;
        })->values()->all();
    }

    /**
     * @param  list<array<string, mixed>>|null  $entries
     * @return list<array<string, mixed>>
     */
    private function parseDates(?array $entries, string $key): array
    {
        return collect($entries ?? [])
            ->map(fn (array $entry): array => [...$entry, $key => isset($entry[$key]) ? Carbon::parse($entry[$key])->setTimezone(config('app.timezone')) : now()])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function toRecordArray(ServiceOrder $order): array
    {
        return [
            'id' => $order->id,
            'client_id' => $order->contact_id,
            'client_name' => $order->client_name,
            'quote_id' => $order->quote_id,
            'service' => $order->service,
            'address' => $order->address,
            'scheduled_at' => $order->scheduled_at,
            'status' => $order->status,
            'total' => (float) $order->total,
            'description' => $order->description,
            'materials' => collect($order->materials ?? [])
                ->map(fn (array $material): array => ['name' => (string) $material['name'], 'quantity' => (int) $material['quantity']])
                ->values()
                ->all(),
            'responsible' => $order->responsible,
            'notes' => $order->notes,
            'photos' => collect($this->parseDates($order->photos, 'added_at'))
                ->map(fn (array $photo): array => [...$photo, 'id' => (int) $photo['id'], 'path' => $photo['path'] ?? null])
                ->all(),
            'started_at' => $order->started_at,
            'completed_at' => $order->completed_at,
            'completion_notes' => $order->completion_notes,
            'cancelled_at' => $order->cancelled_at,
            'cancel_reason' => $order->cancel_reason,
            'history' => $this->parseDates($order->history, 'date'),
            'created_at' => $order->created_at,
        ];
    }
}
