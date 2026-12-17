<?php

namespace App\Enums;

/**
 * Tipo de desconto de um cupom: porcentagem do plano ou valor fixo (um valor por moeda).
 */
enum CouponDiscountType: string
{
    case Percent = 'percent';
    case Fixed = 'fixed';

    public function label(): string
    {
        return match ($this) {
            self::Percent => 'Porcentagem',
            self::Fixed => 'Valor fixo',
        };
    }
}
