<?php

namespace App\Support\Admin;

use App\Enums\PlanPauseReason;
use App\Enums\PlanStatus;
use App\Models\Organization;
use App\Support\Billing\SubscriptionCheckout;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Ações do admin sobre o plano de um cliente: estender o teste grátis, pausar e reativar o assistente.
 * Nenhuma delas chama o Stripe nem apaga dados; todas ficam no log de auditoria.
 */
class OrganizationPlanActions
{
    public const MAX_EXTRA_TRIAL_DAYS = 60;

    /**
     * Quem tem assinatura no Stripe que ainda não terminou paga pelo Stripe: teste grátis não faz sentido para ele.
     */
    public function hasLiveSubscription(Organization $organization): bool
    {
        $subscription = $organization->subscription(SubscriptionCheckout::SUBSCRIPTION);

        return $subscription !== null && ! $subscription->ended();
    }

    public function canExtendTrial(Organization $organization): bool
    {
        return $organization->plan_status !== PlanStatus::Active && ! $this->hasLiveSubscription($organization);
    }

    public function canPause(Organization $organization): bool
    {
        return $organization->plan_status !== PlanStatus::Paused;
    }

    public function canReactivate(Organization $organization): bool
    {
        return $organization->plan_status === PlanStatus::Paused
            && ($this->hasLiveSubscription($organization) || $organization->trial_ends_at?->isFuture() === true);
    }

    /**
     * Soma dias ao teste (a partir de hoje, se ele já acabou). O cliente volta ao teste grátis e o assistente volta a
     * responder; o aviso do fim do teste pode ser enviado de novo.
     */
    public function extendTrial(Organization $organization, int $days): void
    {
        if (! $this->canExtendTrial($organization) || $days < 1 || $days > self::MAX_EXTRA_TRIAL_DAYS) {
            throw new InvalidArgumentException('Não é possível estender o teste deste cliente.');
        }

        $before = $organization->trial_ends_at;
        $start = $before !== null && $before->isFuture() ? CarbonImmutable::make($before) : CarbonImmutable::now();

        $organization->forceFill([
            'trial_ends_at' => $start->addDays($days),
            'plan_status' => PlanStatus::Trial,
            'plan_pause_reason' => null,
            'plan_paused_at' => null,
            'trial_warning_sent_at' => null,
        ])->save();

        Audit::record('organization.trial_extended', $organization, [
            'days' => $days,
            'trial_ends_at_before' => $before?->toIso8601String(),
            'trial_ends_at_after' => $organization->trial_ends_at->toIso8601String(),
        ]);
    }

    public function pause(Organization $organization): void
    {
        if (! $this->canPause($organization)) {
            throw new InvalidArgumentException('Este cliente já está pausado.');
        }

        $before = $organization->plan_status;

        $organization->pausePlan(PlanPauseReason::Admin);

        Audit::record('organization.paused', $organization, ['plan_status_before' => $before->value]);
    }

    /**
     * Volta ao plano pago (se a assinatura do Stripe continua valendo) ou ao teste grátis (se ainda tem dias).
     */
    public function reactivate(Organization $organization): void
    {
        if (! $this->canReactivate($organization)) {
            throw new InvalidArgumentException('Não é possível reativar este cliente.');
        }

        $reasonBefore = $organization->plan_pause_reason;

        $organization->forceFill([
            'plan_status' => $this->hasLiveSubscription($organization) ? PlanStatus::Active : PlanStatus::Trial,
            'plan_pause_reason' => null,
            'plan_paused_at' => null,
        ])->save();

        Audit::record('organization.reactivated', $organization, [
            'pause_reason_before' => $reasonBefore?->value,
            'plan_status_after' => $organization->plan_status->value,
        ]);
    }
}
