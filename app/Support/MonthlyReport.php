<?php

namespace App\Support;

use App\Support\Demo\PaymentRepository;
use App\Support\Demo\QuoteRepository;
use App\Support\Demo\ServiceOrderRepository;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Relatórios (§15): como o negócio foi num mês, comparado ao mês anterior.
 *
 * Tudo vem dos repositórios (demonstração ou dados reais da organização), então cada organização só vê o que é seu.
 */
class MonthlyReport
{
    /**
     * Quantos meses aparecem nas barras de "quanto entrou".
     */
    public const MONTHS_IN_CHART = 6;

    public function __construct(
        private ServiceOrderRepository $serviceOrders,
        private QuoteRepository $quotes,
        private PaymentRepository $payments,
    ) {}

    /**
     * Números do mês: serviços feitos, orçamentos enviados e aceitos, quanto entrou e quanto falta receber.
     *
     * "Aceitos" são os orçamentos enviados no mês que o cliente aprovou. "Falta receber" é o que ainda não foi pago dos
     * serviços feitos no mês.
     *
     * @return array{completed: int, quotes_sent: int, quotes_approved: int, received: float, outstanding: float}
     */
    public function totals(CarbonInterface $month): array
    {
        $completed = $this->completedIn($month);
        $sent = $this->quotes->all()->filter(fn (array $quote): bool => $this->isInMonth($quote['sent_at'] ?? null, $month));
        $paid = $this->payments->paidByServiceOrder();

        return [
            'completed' => $completed->count(),
            'quotes_sent' => $sent->count(),
            'quotes_approved' => $sent->where('status', 'Aprovado')->count(),
            'received' => $this->payments->totalInMonth($month),
            'outstanding' => round((float) $completed->sum(
                fn (array $order): float => max(0.0, (float) $order['total'] - ($paid[$order['id']] ?? 0.0))
            ), 2),
        ];
    }

    /**
     * De cada 10 orçamentos enviados, quantos foram aceitos (nulo se nenhum foi enviado).
     *
     * @param  array{quotes_sent: int, quotes_approved: int}  $totals
     */
    public static function approvedOutOfTen(array $totals): ?int
    {
        if ($totals['quotes_sent'] === 0) {
            return null;
        }

        return (int) round($totals['quotes_approved'] / $totals['quotes_sent'] * 10);
    }

    /**
     * Comparação com o mês anterior em frase curta: "+20% que novembro", "Igual a novembro", "Novembro não teve".
     *
     * @return array{text: string, trend: 'up'|'down'|'same'|'new'|'none'}
     */
    public static function comparison(float $current, float $previous, CarbonInterface $previousMonth): array
    {
        $monthName = Formatter::monthName($previousMonth);

        if ($previous <= 0) {
            return $current > 0
                ? ['text' => __(':Month não teve', ['month' => $monthName]), 'trend' => 'new']
                : ['text' => __('Nada em :month também', ['month' => $monthName]), 'trend' => 'none'];
        }

        $percent = (int) round(($current - $previous) / $previous * 100);

        return match (true) {
            $percent > 0 => ['text' => __('+:percent% que :month', ['percent' => $percent, 'month' => $monthName]), 'trend' => 'up'],
            $percent < 0 => ['text' => __('−:percent% que :month', ['percent' => abs($percent), 'month' => $monthName]), 'trend' => 'down'],
            default => ['text' => __('Igual a :month', ['month' => $monthName]), 'trend' => 'same'],
        };
    }

    /**
     * Quanto entrou em cada um dos últimos meses, terminando no mês informado (do mais antigo ao mais novo).
     *
     * @return list<array{month: CarbonInterface, label: string, total: float}>
     */
    public function receivedByMonth(CarbonInterface $lastMonth, int $months = self::MONTHS_IN_CHART): array
    {
        $byMonth = $this->payments->all()
            ->groupBy(fn (array $payment): string => $payment['paid_at']->format('Y-m'))
            ->map(fn (Collection $payments): float => round((float) $payments->sum('amount'), 2));

        $result = [];

        for ($offset = $months - 1; $offset >= 0; $offset--) {
            $month = $lastMonth->copy()->startOfMonth()->subMonthsNoOverflow($offset);
            $result[] = [
                'month' => $month,
                'label' => mb_substr(Formatter::monthName($month), 0, 3),
                'total' => (float) ($byMonth[$month->format('Y-m')] ?? 0.0),
            ];
        }

        return $result;
    }

    /**
     * Serviços que mais foram feitos no mês (até 5), do mais feito para o menos feito.
     *
     * @return list<array{service: string, count: int}>
     */
    public function topServices(CarbonInterface $month, int $limit = 5): array
    {
        return $this->completedIn($month)
            ->groupBy('service')
            ->map(fn (Collection $orders, string $service): array => ['service' => $service, 'count' => $orders->count()])
            ->sortBy([['count', 'desc'], ['service', 'asc']])
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * Clientes que mais pagaram no mês (até 5), do maior valor para o menor.
     *
     * @return list<array{client_name: string, total: float}>
     */
    public function topClients(CarbonInterface $month, int $limit = 5): array
    {
        return $this->payments->inMonth($month)
            ->groupBy('client_name')
            ->map(fn (Collection $payments, string $clientName): array => ['client_name' => $clientName, 'total' => round((float) $payments->sum('amount'), 2)])
            ->sortBy([['total', 'desc'], ['client_name', 'asc']])
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * Ordens de serviço concluídas no mês.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function completedIn(CarbonInterface $month): Collection
    {
        return $this->serviceOrders->withStatus('Concluído')
            ->filter(fn (array $order): bool => $this->isInMonth($order['completed_at'] ?? null, $month))
            ->values();
    }

    private function isInMonth(mixed $date, CarbonInterface $month): bool
    {
        return $date instanceof CarbonInterface && $date->isSameMonth($month);
    }
}
