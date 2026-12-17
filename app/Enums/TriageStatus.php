<?php

namespace App\Enums;

/**
 * Situação da ficha de triagem de uma conversa. Só descreve a ficha: quem aceita ou recusa o cliente é sempre o profissional.
 */
enum TriageStatus: string
{
    case Collecting = 'coletando';
    case Ready = 'pronto';
    case OutOfScope = 'fora';

    public function label(): string
    {
        return match ($this) {
            self::Collecting => __('Coletando dados'),
            self::Ready => __('Pronto para você'),
            self::OutOfScope => __('Fora do que você atende'),
        };
    }

    /**
     * Tom do selo (componente x-badge).
     */
    public function tone(): string
    {
        return match ($this) {
            self::Collecting => 'neutral',
            self::Ready => 'success',
            self::OutOfScope => 'warning',
        };
    }
}
