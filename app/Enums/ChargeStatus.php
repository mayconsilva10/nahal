<?php

namespace App\Enums;

/**
 * Situação de uma cobrança do plano no Stripe: paga ou recusada.
 */
enum ChargeStatus: string
{
    case Paid = 'paid';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Paid => __('Pago'),
            self::Failed => __('Recusado'),
        };
    }
}
