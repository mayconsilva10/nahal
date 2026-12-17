<?php

namespace App\Support\Demo;

use App\Enums\PaymentMethod;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Pagamentos recebidos das ordens de serviço (fictícios). Uma ordem pode ser paga em partes.
 *
 * Registro: id, service_order_id, client_id, client_name, amount, method (valor de PaymentMethod), paid_at (dia), notes.
 * Situação de uma ordem: "Pago", "Pago em parte" ou "Falta receber".
 */
class PaymentRepository extends DemoRepository
{
    public const PAID = 'Pago';

    public const PARTIALLY_PAID = 'Pago em parte';

    public const UNPAID = 'Falta receber';

    protected function collection(): string
    {
        return 'payments';
    }

    /**
     * Registra um pagamento recebido de uma ordem de serviço.
     *
     * @param  array<string, mixed>  $order
     * @return array<string, mixed>
     */
    public function register(array $order, float $amount, PaymentMethod $method, CarbonInterface $paidAt, ?string $notes = null): array
    {
        return $this->save([
            'service_order_id' => $order['id'],
            'client_id' => $order['client_id'] ?? null,
            'client_name' => $order['client_name'],
            'amount' => round($amount, 2),
            'method' => $method->value,
            'paid_at' => $paidAt->copy()->startOfDay(),
            'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
        ]);
    }

    /**
     * Desfaz um pagamento registrado por engano.
     */
    public function remove(int $id): void
    {
        $this->delete($id);
    }

    /**
     * Pagamentos de uma ordem de serviço, do mais recente para o mais antigo.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function forServiceOrder(int $serviceOrderId): Collection
    {
        return $this->all()
            ->where('service_order_id', $serviceOrderId)
            ->sortByDesc(fn (array $payment): string => $payment['paid_at']->format('Ymd').str_pad((string) $payment['id'], 10, '0', STR_PAD_LEFT))
            ->values();
    }

    /**
     * Quanto já foi pago de uma ordem de serviço.
     */
    public function totalPaid(int $serviceOrderId): float
    {
        return round((float) $this->forServiceOrder($serviceOrderId)->sum('amount'), 2);
    }

    /**
     * Quanto ainda falta receber de uma ordem de serviço (nunca negativo).
     *
     * @param  array<string, mixed>  $order
     */
    public function remaining(array $order): float
    {
        return max(0.0, round((float) $order['total'] - $this->totalPaid((int) $order['id']), 2));
    }

    /**
     * Pagamentos recebidos num mês, do mais recente para o mais antigo.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function inMonth(CarbonInterface $month): Collection
    {
        return $this->all()
            ->filter(fn (array $payment): bool => $payment['paid_at']->isSameMonth($month))
            ->sortByDesc(fn (array $payment): string => $payment['paid_at']->format('Ymd').str_pad((string) $payment['id'], 10, '0', STR_PAD_LEFT))
            ->values();
    }

    /**
     * Quanto entrou num mês.
     */
    public function totalInMonth(CarbonInterface $month): float
    {
        return round((float) $this->inMonth($month)->sum('amount'), 2);
    }

    /**
     * Quanto já foi pago de cada ordem de serviço (id da ordem => valor).
     *
     * @return array<int, float>
     */
    public function paidByServiceOrder(): array
    {
        return $this->all()
            ->whereNotNull('service_order_id')
            ->groupBy('service_order_id')
            ->map(fn (Collection $payments): float => round((float) $payments->sum('amount'), 2))
            ->all();
    }

    /**
     * Ordens concluídas que ainda têm dinheiro a receber, da mais antiga para a mais nova.
     *
     * @param  Collection<int, array<string, mixed>>  $completedOrders
     * @return Collection<int, array{order: array<string, mixed>, remaining: float, days: int}>
     */
    public function outstanding(Collection $completedOrders): Collection
    {
        $paid = $this->paidByServiceOrder();

        return $completedOrders
            ->map(function (array $order) use ($paid): array {
                $completedAt = $order['completed_at'] ?? null;

                return [
                    'order' => $order,
                    'remaining' => max(0.0, round((float) $order['total'] - ($paid[$order['id']] ?? 0.0), 2)),
                    'days' => $completedAt instanceof CarbonInterface ? (int) $completedAt->copy()->startOfDay()->diffInDays(now()->startOfDay()) : 0,
                ];
            })
            ->filter(fn (array $item): bool => $item['remaining'] > 0)
            ->sortByDesc('days')
            ->values();
    }

    /**
     * Situação do pagamento: "Pago", "Pago em parte" ou "Falta receber".
     *
     * @param  array<string, mixed>  $order
     */
    public function situation(array $order): string
    {
        $paid = $this->totalPaid((int) $order['id']);

        return match (true) {
            $paid <= 0 => self::UNPAID,
            $paid >= (float) $order['total'] => self::PAID,
            default => self::PARTIALLY_PAID,
        };
    }

    /**
     * Mês atual: ordens 4 e 5 pagas, 7 paga em parte e 6 sem pagamento.
     * Meses anteriores (sem ordem ligada): histórico para os relatórios dos últimos 6 meses.
     */
    protected function seed(): array
    {
        return [
            $this->seedPayment(1, 4, 5, 'Marcos Silva', 180.0, PaymentMethod::Pix, 5),
            $this->seedPayment(2, 5, 2, 'Fernanda Lima', 600.0, PaymentMethod::Transfer, 12),
            $this->seedPayment(3, 5, 2, 'Fernanda Lima', 650.0, PaymentMethod::Card, 10),
            $this->seedPayment(4, 7, 4, 'Juliana Mendes', 150.0, PaymentMethod::Cash, 3),
            $this->seedPastPayment(5, 1, 'Carlos Souza', 800.0, PaymentMethod::Pix, 1, 18),
            $this->seedPastPayment(6, 3, 'Roberto Alves', 460.0, PaymentMethod::Cash, 1, 6),
            $this->seedPastPayment(7, 6, 'Patrícia Rocha', 1350.0, PaymentMethod::Transfer, 2, 22),
            $this->seedPastPayment(8, 7, 'Antônio Ferreira', 720.0, PaymentMethod::Pix, 3, 11),
            $this->seedPastPayment(9, 2, 'Fernanda Lima', 980.0, PaymentMethod::Card, 4, 15),
            $this->seedPastPayment(10, 5, 'Marcos Silva', 540.0, PaymentMethod::Pix, 5, 9),
        ];
    }

    /**
     * Pagamento de um serviço antigo, num dia fixo de um mês anterior.
     *
     * @return array<string, mixed>
     */
    private function seedPastPayment(int $id, int $clientId, string $clientName, float $amount, PaymentMethod $method, int $monthsAgo, int $day): array
    {
        return [
            'id' => $id,
            'service_order_id' => null,
            'client_id' => $clientId,
            'client_name' => $clientName,
            'amount' => $amount,
            'method' => $method->value,
            'paid_at' => now()->startOfMonth()->subMonthsNoOverflow($monthsAgo)->addDays($day - 1),
            'notes' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function seedPayment(int $id, int $serviceOrderId, int $clientId, string $clientName, float $amount, PaymentMethod $method, int $daysAgo): array
    {
        return [
            'id' => $id,
            'service_order_id' => $serviceOrderId,
            'client_id' => $clientId,
            'client_name' => $clientName,
            'amount' => $amount,
            'method' => $method->value,
            'paid_at' => now()->startOfDay()->subDays(min($daysAgo, now()->day - 1)),
            'notes' => null,
        ];
    }
}
