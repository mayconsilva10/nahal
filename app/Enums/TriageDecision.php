<?php

namespace App\Enums;

/**
 * Decisão do profissional sobre a ficha de triagem ("Vou atender" / "Não vou atender").
 */
enum TriageDecision: string
{
    case Accepted = 'aceito';
    case Declined = 'recusado';

    public function label(): string
    {
        return match ($this) {
            self::Accepted => __('Você vai atender'),
            self::Declined => __('Você não vai atender'),
        };
    }
}
