<?php

namespace App\Support\Concerns;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * Seletor de mês das telas Financeiro e Relatórios: `?mes=aaaa-mm` no endereço, começa no mês atual e nunca vai para o futuro.
 *
 * A tela pode definir `afterMonthMoved()` para reagir à troca de mês.
 */
trait SelectsMonth
{
    /**
     * Mês exibido no formato "2026-12" (vazio = mês atual).
     */
    #[Url(as: 'mes', except: '')]
    public string $month = '';

    public function mountSelectsMonth(): void
    {
        $this->month = $this->normalizeMonth($this->month);
    }

    /**
     * Vai para o mês anterior (-1) ou para o próximo (1), sem passar do mês atual.
     */
    public function moveMonth(int $direction): void
    {
        $target = $this->selectedMonth()->addMonthsNoOverflow($direction > 0 ? 1 : -1);

        $this->month = $this->normalizeMonth($target->format('Y-m'));

        if (method_exists($this, 'afterMonthMoved')) {
            $this->afterMonthMoved();
        }
    }

    public function selectedMonth(): CarbonInterface
    {
        return $this->month === '' ? now()->startOfMonth() : Carbon::createFromFormat('!Y-m', $this->month)->startOfMonth();
    }

    #[Computed]
    public function isCurrentMonth(): bool
    {
        return $this->selectedMonth()->isSameMonth(now());
    }

    /**
     * Aceita só "aaaa-mm" válido e não futuro; o mês atual vira vazio (endereço limpo).
     */
    private function normalizeMonth(string $month): string
    {
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            return '';
        }

        $date = Carbon::createFromFormat('!Y-m', $month);

        return $date->greaterThanOrEqualTo(now()->startOfMonth()) ? '' : $month;
    }
}
