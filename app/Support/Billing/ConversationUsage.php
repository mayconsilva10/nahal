<?php

namespace App\Support\Billing;

use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Models\Contact;
use App\Models\Organization;
use Carbon\CarbonImmutable;

/**
 * Conversas do ciclo atendidas pelo assistente: cada contato que recebeu ao menos uma resposta automática do
 * assistente conta uma vez por ciclo. O limite só gera aviso: o assistente nunca para de responder por causa dele.
 */
class ConversationUsage
{
    /**
     * Início do ciclo atual: o ciclo começa em `billing_cycle_started_at` (no teste grátis, o cadastro) e se
     * renova a cada mês a partir dessa data, então o contador zera sozinho no começo de cada ciclo.
     */
    public function cycleStartedAt(Organization $organization): CarbonImmutable
    {
        return $this->firstCycleStart($organization)->addMonthsNoOverflow($this->completedCycles($organization));
    }

    /**
     * Fim do ciclo atual (o momento em que o contador zera).
     */
    public function cycleEndsAt(Organization $organization): CarbonImmutable
    {
        return $this->firstCycleStart($organization)->addMonthsNoOverflow($this->completedCycles($organization) + 1);
    }

    /**
     * Contatos diferentes que receberam resposta do assistente (sem falha de envio) desde o início do ciclo.
     */
    public function count(Organization $organization): int
    {
        $cycleStart = $this->cycleStartedAt($organization);

        return Contact::query()
            ->where('organization_id', $organization->id)
            ->whereHas('conversations.messages', fn ($messages) => $messages
                ->where('direction', MessageDirection::Outbound)
                ->where('sent_by_assistant', true)
                ->where('status', '!=', MessageStatus::Failed)
                ->where('sent_at', '>=', $cycleStart))
            ->count();
    }

    /**
     * Aviso do painel: "near" a partir de 80% do limite, "over" acima de 100%, nulo abaixo disso.
     *
     * @return array{level: 'near'|'over', count: int, limit: int, cycle_ends_at: CarbonImmutable}|null
     */
    public function warning(Organization $organization): ?array
    {
        $count = $this->count($organization);
        $limit = Plan::conversationLimit();

        if ($count < Plan::conversationWarningThreshold()) {
            return null;
        }

        return [
            'level' => $count > $limit ? 'over' : 'near',
            'count' => $count,
            'limit' => $limit,
            'cycle_ends_at' => $this->cycleEndsAt($organization),
        ];
    }

    private function firstCycleStart(Organization $organization): CarbonImmutable
    {
        return CarbonImmutable::make($organization->billing_cycle_started_at ?? $organization->created_at ?? now());
    }

    /**
     * Quantos ciclos de um mês já terminaram desde o primeiro.
     */
    private function completedCycles(Organization $organization): int
    {
        $firstCycle = $this->firstCycleStart($organization);
        $now = CarbonImmutable::now();
        $cycles = 0;

        while ($firstCycle->addMonthsNoOverflow($cycles + 1)->lessThanOrEqualTo($now)) {
            $cycles++;
        }

        return $cycles;
    }
}
