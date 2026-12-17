<?php

namespace App\Enums;

/**
 * Por quanto tempo o desconto do cupom vale: só no 1º mês, por alguns meses ou para sempre (mesmos valores do Stripe).
 */
enum CouponDuration: string
{
    case Once = 'once';
    case Repeating = 'repeating';
    case Forever = 'forever';

    public function label(): string
    {
        return match ($this) {
            self::Once => 'Só no 1º mês',
            self::Repeating => 'Por alguns meses',
            self::Forever => 'Para sempre',
        };
    }
}
