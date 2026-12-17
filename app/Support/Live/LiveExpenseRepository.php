<?php

namespace App\Support\Live;

use App\Models\Expense;
use App\Models\Organization;
use App\Support\Demo\DemoStore;
use App\Support\Demo\ExpenseRepository;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Gastos da organização gravados no banco, no mesmo formato em array usado pelas telas.
 *
 * Só aceita ligar a ordens de serviço da própria organização.
 */
class LiveExpenseRepository extends ExpenseRepository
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
        return $this->organization->expenses()->latest('spent_at')->latest('id')->get()
            ->map(fn (Expense $expense): array => $this->toRecordArray($expense))
            ->values();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        $expense = $this->organization->expenses()->find($id);

        return $expense === null ? null : $this->toRecordArray($expense);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function inMonth(CarbonInterface $month): Collection
    {
        return $this->organization->expenses()
            ->whereBetween('spent_at', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->latest('spent_at')
            ->latest('id')
            ->get()
            ->map(fn (Expense $expense): array => $this->toRecordArray($expense))
            ->values();
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    public function save(array $record): array
    {
        $attributes = collect($record)->only((new Expense)->getFillable())->except('organization_id')->all();

        if (isset($attributes['service_order_id'])) {
            $this->organization->serviceOrders()->findOrFail($attributes['service_order_id']);
        }

        $expense = isset($record['id'])
            ? tap($this->organization->expenses()->findOrFail($record['id']))->update($attributes)
            : $this->organization->expenses()->create($attributes);

        return $this->toRecordArray($expense->refresh());
    }

    public function delete(int $id): void
    {
        $this->organization->expenses()->whereKey($id)->delete();
    }

    protected function seed(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private function toRecordArray(Expense $expense): array
    {
        return [
            'id' => $expense->id,
            'description' => $expense->description,
            'amount' => (float) $expense->amount,
            'category' => $expense->category->value,
            'spent_at' => $expense->spent_at,
            'service_order_id' => $expense->service_order_id,
        ];
    }
}
