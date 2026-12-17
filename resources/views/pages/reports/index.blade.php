<?php

use App\Support\Concerns\SelectsMonth;
use App\Support\MonthlyReport;
use Carbon\CarbonInterface;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Relatórios (§15): como o negócio está indo no mês, comparado ao mês anterior, sem complicação.
 */
new #[Title('Relatórios')] class extends Component
{
    use SelectsMonth;

    /**
     * @return array{completed: int, quotes_sent: int, quotes_approved: int, received: float, outstanding: float}
     */
    #[Computed]
    public function totals(): array
    {
        return app(MonthlyReport::class)->totals($this->selectedMonth());
    }

    /**
     * @return array{completed: int, quotes_sent: int, quotes_approved: int, received: float, outstanding: float}
     */
    #[Computed]
    public function previousTotals(): array
    {
        return app(MonthlyReport::class)->totals($this->selectedMonth()->subMonthNoOverflow());
    }

    /**
     * @return list<array{month: CarbonInterface, label: string, total: float}>
     */
    #[Computed]
    public function receivedByMonth(): array
    {
        return app(MonthlyReport::class)->receivedByMonth($this->selectedMonth());
    }

    /**
     * @return list<array{service: string, count: int}>
     */
    #[Computed]
    public function topServices(): array
    {
        return app(MonthlyReport::class)->topServices($this->selectedMonth());
    }

    /**
     * @return list<array{client_name: string, total: float}>
     */
    #[Computed]
    public function topClients(): array
    {
        return app(MonthlyReport::class)->topClients($this->selectedMonth());
    }
};
?>

@use('App\Support\Formatter')

@php
    $month = $this->selectedMonth();
    $previousMonth = $month->copy()->subMonthNoOverflow();
    $monthName = Formatter::month($month);
    $totals = $this->totals;
    $previous = $this->previousTotals;
    $approvedOutOfTen = MonthlyReport::approvedOutOfTen($totals);
    $isEmptyMonth = $totals['completed'] === 0 && $totals['quotes_sent'] === 0 && $totals['received'] <= 0;

    // Cartões do mês. "higher_is_better" decide a cor da comparação (falta receber: menos é melhor).
    $cards = [
        ['key' => 'servicos', 'label' => __('Serviços feitos'), 'value' => (string) $totals['completed'], 'current' => $totals['completed'], 'previous' => $previous['completed'], 'higher_is_better' => true],
        ['key' => 'orcamentos', 'label' => __('Orçamentos enviados'), 'value' => (string) $totals['quotes_sent'], 'current' => $totals['quotes_sent'], 'previous' => $previous['quotes_sent'], 'higher_is_better' => true],
        ['key' => 'entrou', 'label' => __('Entrou'), 'value' => Formatter::money($totals['received']), 'current' => $totals['received'], 'previous' => $previous['received'], 'higher_is_better' => true],
        ['key' => 'falta-receber', 'label' => __('Falta receber'), 'value' => Formatter::money($totals['outstanding']), 'current' => $totals['outstanding'], 'previous' => $previous['outstanding'], 'higher_is_better' => false],
    ];

    $bars = $this->receivedByMonth;
    $highestBar = max(array_column($bars, 'total')) ?: 1;
@endphp

<div class="mx-auto w-full max-w-3xl pb-8">
    <x-page-header :title="__('Relatórios')" :subtitle="__('Como seu negócio está indo no mês')" />

    <x-month-picker :month="$month" :is-current="$this->isCurrentMonth" class="mb-4" />

    <div wire:loading.class="opacity-60" wire:target="moveMonth">
        @if ($isEmptyMonth)
            <x-card class="mb-4 flex items-center gap-3" data-mes-vazio>
                <span class="grid size-11 shrink-0 place-items-center rounded-full bg-brand-soft text-brand"><x-icon name="chart-bar" /></span>
                <p class="text-sm text-ink">{{ __('Em :month ainda não houve serviço feito, orçamento enviado nem pagamento.', ['month' => $monthName]) }}</p>
            </x-card>
        @endif

        {{-- Números do mês, comparados ao mês anterior --}}
        <div class="grid grid-cols-2 gap-2 lg:gap-4">
            @foreach ($cards as $card)
                @php
                    $comparison = MonthlyReport::comparison((float) $card['current'], (float) $card['previous'], $previousMonth);
                    $isGood = match ($comparison['trend']) {
                        'up', 'new' => $card['higher_is_better'],
                        'down' => ! $card['higher_is_better'],
                        default => null,
                    };
                @endphp
                <x-card class="min-w-0" data-cartao="{{ $card['key'] }}">
                    <p class="text-sm font-semibold text-muted">{{ $card['label'] }}</p>
                    <p class="mt-1 truncate text-2xl font-bold text-ink">{{ $card['value'] }}</p>
                    <p @class([
                        'mt-1 text-xs font-semibold',
                        'text-success' => $isGood === true,
                        'text-danger' => $isGood === false,
                        'text-muted' => $isGood === null,
                    ]) data-comparacao="{{ $card['key'] }}">{{ $comparison['text'] }}</p>
                    @if ($card['key'] === 'orcamentos' && $totals['quotes_sent'] > 0)
                        <p class="mt-2 text-sm text-ink" data-aceitos>{{ trans_choice(':count aceito|:count aceitos', $totals['quotes_approved']) }}</p>
                    @endif
                </x-card>
            @endforeach
        </div>

        @if ($approvedOutOfTen !== null)
            <p class="mt-3 flex items-start gap-2 rounded-control bg-brand-soft px-3 py-2 text-sm text-ink" data-de-cada-10>
                <x-icon name="document" class="mt-0.5 size-4 shrink-0 text-brand" />
                <span>{!! trans_choice('De cada 10 orçamentos, :count foi aceito.|De cada 10 orçamentos, :count foram aceitos.', $approvedOutOfTen, ['count' => '<strong>'.$approvedOutOfTen.'</strong>']) !!}</span>
            </p>
        @endif

        {{-- Quanto entrou nos últimos meses --}}
        <section class="mt-6" aria-labelledby="entrou-por-mes">
            <h2 id="entrou-por-mes" class="mb-2 text-base font-semibold text-ink">{{ __('Quanto entrou nos últimos :count meses', ['count' => count($bars)]) }}</h2>
            <x-card>
                <div class="flex h-40 items-end gap-0.5" aria-hidden="true" data-barras>
                    @foreach ($bars as $index => $bar)
                        @php $isSelected = $index === array_key_last($bars); @endphp
                        <div class="group relative flex h-full flex-1 flex-col items-center justify-end" title="{{ Formatter::month($bar['month']) }}: {{ Formatter::money($bar['total']) }}">
                            <span @class([
                                'mb-1 whitespace-nowrap text-xs font-semibold text-ink',
                                'hidden group-hover:block' => ! $isSelected,
                            ])>{{ Formatter::money($bar['total']) }}</span>
                            <div @class([
                                'w-full max-w-12 rounded-t',
                                'bg-brand' => $isSelected,
                                'bg-brand/35 group-hover:bg-brand/60' => ! $isSelected,
                            ]) style="height: {{ $bar['total'] > 0 ? max(2, round($bar['total'] / $highestBar * 100)) : 0 }}%"></div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-1 flex gap-0.5 border-t border-line pt-1" aria-hidden="true">
                    @foreach ($bars as $index => $bar)
                        <span @class(['flex-1 text-center text-xs', 'font-semibold text-ink' => $index === array_key_last($bars), 'text-muted' => $index !== array_key_last($bars)])>{{ $bar['label'] }}</span>
                    @endforeach
                </div>
                <table class="sr-only">
                    <caption>{{ __('Quanto entrou em cada mês') }}</caption>
                    <thead><tr><th scope="col">{{ __('Mês') }}</th><th scope="col">{{ __('Entrou') }}</th></tr></thead>
                    <tbody>
                        @foreach ($bars as $bar)
                            <tr data-barra="{{ $bar['month']->format('Y-m') }}"><td>{{ Formatter::month($bar['month']) }}</td><td>{{ Formatter::money($bar['total']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </x-card>
        </section>

        <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
            {{-- Serviços mais feitos --}}
            <section class="min-w-0" aria-labelledby="servicos-mais-feitos">
                <h2 id="servicos-mais-feitos" class="mb-2 text-base font-semibold text-ink">{{ __('Serviços mais feitos') }}</h2>
                @if ($this->topServices === [])
                    <x-card class="text-sm text-muted" data-servicos-vazio>{{ __('Nenhum serviço feito em :month.', ['month' => $monthName]) }}</x-card>
                @else
                    <x-card :padding="false" class="overflow-hidden">
                        <ol class="divide-y divide-line">
                            @foreach ($this->topServices as $position => $item)
                                <li class="flex min-h-14 items-center gap-3 px-4 py-3" data-servico-top="{{ $position + 1 }}">
                                    <span class="grid size-8 shrink-0 place-items-center rounded-full bg-brand-soft text-sm font-bold text-brand">{{ $position + 1 }}</span>
                                    <p class="min-w-0 flex-1 truncate font-semibold text-ink">{{ $item['service'] }}</p>
                                    <p class="shrink-0 text-sm text-muted">{{ trans_choice(':count vez|:count vezes', $item['count']) }}</p>
                                </li>
                            @endforeach
                        </ol>
                    </x-card>
                @endif
            </section>

            {{-- Melhores clientes --}}
            <section class="min-w-0" aria-labelledby="melhores-clientes">
                <h2 id="melhores-clientes" class="mb-2 text-base font-semibold text-ink">{{ __('Clientes que mais pagaram') }}</h2>
                @if ($this->topClients === [])
                    <x-card class="text-sm text-muted" data-clientes-vazio>{{ __('Nenhum pagamento em :month.', ['month' => $monthName]) }}</x-card>
                @else
                    <x-card :padding="false" class="overflow-hidden">
                        <ol class="divide-y divide-line">
                            @foreach ($this->topClients as $position => $item)
                                <li class="flex min-h-14 items-center gap-3 px-4 py-3" data-cliente-top="{{ $position + 1 }}">
                                    <x-avatar :name="$item['client_name']" />
                                    <p class="min-w-0 flex-1 truncate font-semibold text-ink">{{ $item['client_name'] }}</p>
                                    <p class="shrink-0 font-bold text-success">{{ Formatter::money($item['total']) }}</p>
                                </li>
                            @endforeach
                        </ol>
                    </x-card>
                @endif
            </section>
        </div>
    </div>
</div>
