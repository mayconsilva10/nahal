<?php

namespace App\Enums;

/**
 * Por que o assistente da organização foi pausado: o teste grátis acabou sem assinatura, o pagamento foi recusado
 * ou a assinatura foi encerrada no Stripe; ou a equipe do ServiceFlow pausou pelo admin.
 */
enum PlanPauseReason: string
{
    case TrialEnded = 'trial_ended';
    case PaymentFailed = 'payment_failed';
    case SubscriptionEnded = 'subscription_ended';
    case Admin = 'admin';

    /**
     * Motivo em português para o admin.
     */
    public function adminLabel(): string
    {
        return match ($this) {
            self::TrialEnded => 'Teste acabou',
            self::PaymentFailed => 'Pagamento recusado',
            self::SubscriptionEnded => 'Plano encerrado',
            self::Admin => 'Pausado pela equipe',
        };
    }
}
