<?php

namespace App\Support\Admin;

use App\Enums\ChargeStatus;
use App\Enums\UsageEventType;
use App\Models\Organization;
use App\Models\SubscriptionCharge;
use App\Models\UsageEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Custos estimados do mês por organização (IA e templates de `usage_events`, custo por unidade em `billing.costs`)
 * comparados com o que a organização pagou no mês, para conferir a margem. Valores na moeda dos custos.
 */
class MonthlyCosts
{
    /**
     * @return array{
     *     rows: Collection<int, array{organization: Organization, ai_calls: int, ai_tokens: int, templates: int, ai_cost: float, template_cost: float, cost: float, received: float, margin: float}>,
     *     totals: array{ai_calls: int, ai_tokens: int, templates: int, ai_cost: float, template_cost: float, cost: float, received: float, margin: float}
     * }
     */
    public function forMonth(Carbon $month): array
    {
        $period = [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()];

        $usage = UsageEvent::query()
            ->whereNotNull('organization_id')
            ->whereBetween('occurred_at', $period)
            ->selectRaw('organization_id, type, SUM(units) as units, SUM(COALESCE(tokens, 0)) as tokens')
            ->groupBy('organization_id', 'type')
            ->get()
            ->groupBy('organization_id');

        $received = SubscriptionCharge::query()
            ->where('status', ChargeStatus::Paid)
            ->whereBetween('charged_at', $period)
            ->selectRaw('organization_id, currency, SUM(amount) as total')
            ->groupBy('organization_id', 'currency')
            ->get()
            ->groupBy('organization_id');

        $organizationIds = $usage->keys()->merge($received->keys())->unique()->all();
        $organizations = Organization::query()->whereIn('id', $organizationIds)->get(['id', 'name', 'country'])->keyBy('id');

        $rows = $organizations->map(function (Organization $organization) use ($usage, $received): array {
            $events = $usage->get($organization->id, collect());
            $aiEvents = $events->firstWhere('type', UsageEventType::AiCall);
            $templateEvents = $events->firstWhere('type', UsageEventType::WhatsAppTemplate);

            $aiCalls = (int) ($aiEvents?->units ?? 0);
            $templates = (int) ($templateEvents?->units ?? 0);
            $aiCost = $aiCalls * self::unitCost('ai_call');
            $templateCost = $templates * self::unitCost('whatsapp_template');
            $receivedAmount = $received->get($organization->id, collect())
                ->sum(fn (SubscriptionCharge $charge): float => self::toCostCurrency((int) $charge->total / 100, $charge->currency));

            return [
                'organization' => $organization,
                'ai_calls' => $aiCalls,
                'ai_tokens' => (int) ($aiEvents?->tokens ?? 0),
                'templates' => $templates,
                'ai_cost' => round($aiCost, 2),
                'template_cost' => round($templateCost, 2),
                'cost' => round($aiCost + $templateCost, 2),
                'received' => round($receivedAmount, 2),
                'margin' => round($receivedAmount - $aiCost - $templateCost, 2),
            ];
        })->sortByDesc('cost')->values();

        $totals = [];
        foreach (['ai_calls', 'ai_tokens', 'templates'] as $key) {
            $totals[$key] = (int) $rows->sum($key);
        }
        foreach (['ai_cost', 'template_cost', 'cost', 'received', 'margin'] as $key) {
            $totals[$key] = round((float) $rows->sum($key), 2);
        }

        return ['rows' => $rows, 'totals' => $totals];
    }

    public static function currency(): string
    {
        return strtoupper((string) config('billing.costs.currency', 'BRL'));
    }

    public static function unitCost(string $type): float
    {
        return (float) config("billing.costs.{$type}", 0);
    }

    /**
     * Converte um valor recebido para a moeda dos custos pela cotação aproximada da config (sem cotação, conta 1:1).
     */
    public static function toCostCurrency(float $amount, string $currency): float
    {
        $currency = strtoupper($currency);

        if ($currency === self::currency()) {
            return $amount;
        }

        return $amount * (float) config("billing.costs.exchange_rates.{$currency}", 1);
    }
}
