<?php

namespace App\Support\Demo;

use App\Enums\ExpenseCategory;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Gastos anotados pelo prestador (fictícios): o que saiu do bolso, opcionalmente ligado a uma ordem de serviço.
 *
 * Registro: id, description, amount, category (valor de ExpenseCategory), spent_at (dia), service_order_id.
 */
class ExpenseRepository extends DemoRepository
{
    protected function collection(): string
    {
        return 'expenses';
    }

    /**
     * Anota um gasto novo.
     *
     * @param  array{description: string, amount: float, category: ExpenseCategory, spent_at: CarbonInterface, service_order_id: ?int}  $data
     * @return array<string, mixed>
     */
    public function create(array $data): array
    {
        return $this->save($this->normalize($data));
    }

    /**
     * Corrige um gasto já anotado.
     *
     * @param  array{description: string, amount: float, category: ExpenseCategory, spent_at: CarbonInterface, service_order_id: ?int}  $data
     * @return array<string, mixed>
     */
    public function update(int $id, array $data): array
    {
        $this->findOrFail($id);

        return $this->save(['id' => $id] + $this->normalize($data));
    }

    /**
     * Exclui um gasto anotado.
     */
    public function remove(int $id): void
    {
        $this->delete($id);
    }

    /**
     * Gastos de um mês, do mais recente para o mais antigo.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function inMonth(CarbonInterface $month): Collection
    {
        return $this->all()
            ->filter(fn (array $expense): bool => $expense['spent_at']->isSameMonth($month))
            ->sortByDesc(fn (array $expense): string => $expense['spent_at']->format('Ymd').str_pad((string) $expense['id'], 10, '0', STR_PAD_LEFT))
            ->values();
    }

    /**
     * Quanto foi gasto num mês.
     */
    public function totalInMonth(CarbonInterface $month): float
    {
        return round((float) $this->inMonth($month)->sum('amount'), 2);
    }

    /**
     * @param  array{description: string, amount: float, category: ExpenseCategory, spent_at: CarbonInterface, service_order_id: ?int}  $data
     * @return array<string, mixed>
     */
    protected function normalize(array $data): array
    {
        return [
            'description' => trim($data['description']),
            'amount' => round($data['amount'], 2),
            'category' => $data['category']->value,
            'spent_at' => $data['spent_at']->copy()->startOfDay(),
            'service_order_id' => $data['service_order_id'] ?? null,
        ];
    }

    /**
     * Três gastos neste mês (um ligado à ordem 1) e um no mês passado.
     */
    protected function seed(): array
    {
        $lastMonth = now()->startOfDay()->subMonthNoOverflow()->startOfMonth()->addDays(9);

        return [
            $this->seedExpense(1, 'Suporte e tubulação de cobre', 165.0, ExpenseCategory::Material, $this->daysAgoThisMonth(2), 1),
            $this->seedExpense(2, 'Gasolina', 120.0, ExpenseCategory::Fuel, $this->daysAgoThisMonth(4)),
            $this->seedExpense(3, 'Almoço na rua', 32.5, ExpenseCategory::Food, $this->daysAgoThisMonth(1)),
            $this->seedExpense(4, 'Bomba de vácuo', 480.0, ExpenseCategory::Tool, $lastMonth),
        ];
    }

    private function daysAgoThisMonth(int $daysAgo): CarbonInterface
    {
        return now()->startOfDay()->subDays(min($daysAgo, now()->day - 1));
    }

    /**
     * @return array<string, mixed>
     */
    private function seedExpense(int $id, string $description, float $amount, ExpenseCategory $category, CarbonInterface $spentAt, ?int $serviceOrderId = null): array
    {
        return [
            'id' => $id,
            'description' => $description,
            'amount' => $amount,
            'category' => $category->value,
            'spent_at' => $spentAt,
            'service_order_id' => $serviceOrderId,
        ];
    }
}
