<?php

namespace App\Enums;

/**
 * Situação do plano da organização: em teste grátis, pagando (ativo) ou com o assistente pausado.
 */
enum PlanStatus: string
{
    case Trial = 'trial';
    case Active = 'active';
    case Paused = 'paused';

    public function label(): string
    {
        return match ($this) {
            self::Trial => __('Teste grátis'),
            self::Active => __('Ativo'),
            self::Paused => __('Pausado'),
        };
    }
}
