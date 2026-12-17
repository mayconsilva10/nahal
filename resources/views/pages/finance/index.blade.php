<?php

use App\Support\Concerns\SelectsMonth;
use App\Support\Demo\ExpenseRepository;
use App\Support\Demo\PaymentRepository;
use App\Support\Demo\ServiceOrderRepository;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Financeiro (§7.9): quanto entrou, quanto gastei e quanto falta receber, mês a mês.
 */
new #[Title('Financeiro')] class extends Component
{
    use SelectsMonth;

    public const TABS = ['entradas' => 'Entradas', 'gastos' => 'Gastos'];

    #[Url(as: 'aba', except: 'entradas')]
    public string $tab = 'entradas';

    public ?string $notice = null;

    public function mount(): void
    {
        $this->notice = session('finance_notice');

        if (! array_key_exists($this->tab, self::TABS)) {
            $this->tab = 'entradas';
        }
    }

    public function afterMonthMoved(): void
    {
        $this->notice = null;
    }

    public function setTab(string $tab): void
    {
        $this->tab = array_key_exists($tab, self::TABS) ? $tab : 'entradas';
    }

    #[Computed]
    public function received(): float
    {
        return app(PaymentRepository::class)->totalInMonth($this->selectedMonth());
    }

    #[Computed]
    public function spent(): float
    {
        return app(ExpenseRepository::class)->totalInMonth($this->selectedMonth());
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function payments(): Collection
    {
        return app(PaymentRepository::class)->inMonth($this->selectedMonth());
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function expenses(): Collection
    {
        return app(ExpenseRepository::class)->inMonth($this->selectedMonth());
    }

    /**
     * Serviços feitos que ainda não foram pagos por inteiro (de qualquer mês).
     *
     * @return Collection<int, array{order: array<string, mixed>, remaining: float, days: int}>
     */
    #[Computed]
    public function outstanding(): Collection
    {
        return app(PaymentRepository::class)->outstanding(app(ServiceOrderRepository::class)->withStatus('Concluído'));
    }
};
?>

@use('App\Support\Formatter')

@php
    $sinceLabel = fn (int $days): string => match (true) {
        $days <= 0 => __('Feito hoje'),
        $days === 1 => __('Feito ontem'),
        default => __('Feito há :count dias', ['count' => $days]),
    };
    $leftOver = round($this->received - $this->spent, 2);
    $monthName = Formatter::month($this->selectedMonth());
@endphp

<div class="mx-auto w-full max-w-3xl pb-8">
    <x-page-header :title="__('Financeiro')" :subtitle="__('Quanto entrou e quanto você gastou')">
        <x-slot:actions>
            <x-button class="hidden sm:inline-flex" :href="route('financeiro.gastos.create')" icon="plus" data-anotar-gasto>{{ __('Anotar gasto') }}</x-button>
            <a href="{{ route('financeiro.gastos.create') }}" class="grid size-11 place-items-center rounded-full bg-brand text-white shadow-card hover:bg-brand-hover sm:hidden" aria-label="{{ __('Anotar gasto') }}">
                <x-icon name="plus" />
            </a>
        </x-slot:actions>
    </x-page-header>

    @if ($notice)
        <div class="mb-4 flex items-start gap-2 rounded-control bg-success-soft px-3 py-2 text-sm text-success" role="status" data-aviso>
            <x-icon name="check-circle" class="mt-0.5 size-4 shrink-0" />
            <p class="flex-1">{{ $notice }}</p>
        </div>
    @endif

    {{-- Seletor de mês --}}
    <x-month-picker :month="$this->selectedMonth()" :is-current="$this->isCurrentMonth" class="mb-4" />

    <div wire:loading.class="opacity-60" wire:target="moveMonth">
        {{-- Os três números do mês --}}
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:gap-4">
            <x-card class="min-w-0" data-total="entrou">
                <p class="text-sm font-semibold text-muted">{{ __('Entrou') }}</p>
                <p class="mt-1 truncate text-lg font-bold text-success lg:text-2xl">{{ Formatter::money($this->received) }}</p>
            </x-card>
            <x-card class="min-w-0" data-total="gastei">
                <p class="text-sm font-semibold text-muted">{{ __('Gastei') }}</p>
                <p class="mt-1 truncate text-lg font-bold text-danger lg:text-2xl">{{ Formatter::money($this->spent) }}</p>
            </x-card>
            <x-card class="col-span-2 min-w-0 sm:col-span-1" data-total="sobrou">
                <p class="text-sm font-semibold text-muted">{{ $leftOver < 0 ? __('Faltou') : __('Sobrou') }}</p>
                <p @class(['mt-1 truncate text-lg font-bold lg:text-2xl', 'text-ink' => $leftOver >= 0, 'text-danger' => $leftOver < 0])>{{ Formatter::money(abs($leftOver)) }}</p>
            </x-card>
        </div>
        <p class="mt-2 text-xs text-muted">{{ $leftOver < 0 ? __('Neste mês você gastou mais do que entrou.') : __('Sobrou é o que entrou menos o que você gastou.') }}</p>

        {{-- Falta receber --}}
        <section class="mt-6" aria-labelledby="falta-receber">
            <div class="mb-2 flex items-baseline justify-between gap-2">
                <h2 id="falta-receber" class="text-base font-semibold text-ink">{{ __('Falta receber') }}</h2>
                @if ($this->outstanding->isNotEmpty())
                    <p class="font-bold text-warning-strong" data-total="falta-receber">{{ Formatter::money($this->outstanding->sum('remaining')) }}</p>
                @endif
            </div>

            @if ($this->outstanding->isEmpty())
                <x-card class="flex items-center gap-3" data-falta-receber-vazio>
                    <span class="grid size-11 shrink-0 place-items-center rounded-full bg-success-soft text-success"><x-icon name="check-circle" /></span>
                    <p class="text-sm text-ink">{{ __('Ninguém está devendo. Todos os serviços feitos já foram pagos.') }}</p>
                </x-card>
            @else
                <x-card :padding="false" class="overflow-hidden">
                    <ul class="divide-y divide-line">
                        @foreach ($this->outstanding as $item)
                            <li wire:key="falta-{{ $item['order']['id'] }}">
                                <a href="{{ route('ordens-de-servico.show', $item['order']['id']) }}" class="flex min-h-16 items-center gap-3 px-4 py-3 transition-colors hover:bg-background" data-falta-receber="{{ $item['order']['id'] }}">
                                    <x-avatar :name="$item['order']['client_name']" />
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate font-semibold text-ink">{{ $item['order']['client_name'] }}</p>
                                        <p class="truncate text-sm text-muted">{{ $item['order']['service'] }}</p>
                                        <p @class(['text-xs', 'font-semibold text-warning-strong' => $item['days'] > 7, 'text-muted' => $item['days'] <= 7])>{{ $sinceLabel($item['days']) }}</p>
                                    </div>
                                    <div class="shrink-0 text-right">
                                        <p class="font-bold text-ink">{{ Formatter::money($item['remaining']) }}</p>
                                        <p class="text-xs font-semibold text-brand">{{ __('Receber') }}</p>
                                    </div>
                                    <x-icon name="chevron-right" class="size-5 shrink-0 text-muted" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif
        </section>

        {{-- Entradas e gastos do mês --}}
        <section class="mt-6" aria-label="{{ __('O que aconteceu no mês') }}">
            <x-tabs :label="__('Ver entradas ou gastos')" class="mb-3">
                <x-tabs.item wire:click="setTab('entradas')" :active="$tab === 'entradas'" :count="$this->payments->count()" data-aba="entradas">{{ __('Entradas') }}</x-tabs.item>
                <x-tabs.item wire:click="setTab('gastos')" :active="$tab === 'gastos'" :count="$this->expenses->count()" data-aba="gastos">{{ __('Gastos') }}</x-tabs.item>
            </x-tabs>

            @if ($tab === 'entradas')
                @if ($this->payments->isEmpty())
                    <x-empty-state icon="banknotes" :title="__('Nada entrou em :month', ['month' => $monthName])" :description="__('Quando um cliente pagar, abra o serviço e toque em “Registrar pagamento”.')">
                        <x-button variant="secondary" :href="route('ordens-de-servico.index')" icon="clipboard-check">{{ __('Ver ordens de serviço') }}</x-button>
                    </x-empty-state>
                @else
                    <x-card :padding="false" class="overflow-hidden">
                        <ul class="divide-y divide-line">
                            @foreach ($this->payments as $payment)
                                <li wire:key="entrada-{{ $payment['id'] }}">
                                    @php $paymentTag = $payment['service_order_id'] ? 'a' : 'div'; @endphp
                                    <{{ $paymentTag }} @if ($payment['service_order_id']) href="{{ route('ordens-de-servico.show', $payment['service_order_id']) }}" @endif class="flex min-h-16 items-center gap-3 px-4 py-3 transition-colors hover:bg-background" data-entrada="{{ $payment['id'] }}">
                                        <span class="grid size-11 shrink-0 place-items-center rounded-full bg-success-soft text-success"><x-icon name="banknotes" class="size-5" /></span>
                                        <div class="min-w-0 flex-1">
                                            <p class="truncate font-semibold text-ink">{{ $payment['client_name'] }}</p>
                                            <p class="text-sm text-muted">{{ __($payment['method']) }} · {{ Formatter::date($payment['paid_at']) }}{{ $payment['service_order_id'] ? ' · '.__('OS #:id', ['id' => $payment['service_order_id']]) : '' }}</p>
                                        </div>
                                        <p class="shrink-0 font-bold text-success">{{ Formatter::money($payment['amount']) }}</p>
                                        @if ($payment['service_order_id'])
                                            <x-icon name="chevron-right" class="size-5 shrink-0 text-muted" />
                                        @endif
                                    </{{ $paymentTag }}>
                                </li>
                            @endforeach
                        </ul>
                    </x-card>
                @endif
            @else
                @if ($this->expenses->isEmpty())
                    <x-empty-state icon="shopping-bag" :title="__('Nenhum gasto em :month', ['month' => $monthName])" :description="__('Anote o que sai do bolso, como material e gasolina, para saber quanto sobra.')">
                        <x-button :href="route('financeiro.gastos.create')" icon="plus">{{ __('Anotar gasto') }}</x-button>
                    </x-empty-state>
                @else
                    <x-card :padding="false" class="overflow-hidden">
                        <ul class="divide-y divide-line">
                            @foreach ($this->expenses as $expense)
                                @php $category = \App\Enums\ExpenseCategory::tryFrom($expense['category']); @endphp
                                <li wire:key="gasto-{{ $expense['id'] }}">
                                    <a href="{{ route('financeiro.gastos.edit', $expense['id']) }}" class="flex min-h-16 items-center gap-3 px-4 py-3 transition-colors hover:bg-background" data-gasto="{{ $expense['id'] }}">
                                        <span class="grid size-11 shrink-0 place-items-center rounded-full bg-brand-soft text-brand"><x-icon :name="$category?->icon() ?? 'tag'" class="size-5" /></span>
                                        <div class="min-w-0 flex-1">
                                            <p class="truncate font-semibold text-ink">{{ $expense['description'] }}</p>
                                            <p class="text-sm text-muted">{{ __($expense['category']) }} · {{ Formatter::date($expense['spent_at']) }}{{ $expense['service_order_id'] ? ' · '.__('OS #:id', ['id' => $expense['service_order_id']]) : '' }}</p>
                                        </div>
                                        <p class="shrink-0 font-bold text-ink">{{ Formatter::money($expense['amount']) }}</p>
                                        <x-icon name="chevron-right" class="size-5 shrink-0 text-muted" />
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </x-card>
                    <div class="mt-3 flex justify-center">
                        <x-button variant="secondary" :href="route('financeiro.gastos.create')" icon="plus">{{ __('Anotar outro gasto') }}</x-button>
                    </div>
                @endif
            @endif
        </section>
    </div>
</div>
