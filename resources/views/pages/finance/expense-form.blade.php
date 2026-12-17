<?php

use App\Enums\ExpenseCategory;
use App\Support\Demo\ExpenseRepository;
use App\Support\Demo\ServiceOrderRepository;
use App\Support\Formatter;
use Carbon\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Anotar e corrigir um gasto (o que foi, quanto, quando e de que tipo). Ligar a uma ordem de serviço é opcional.
 *
 * Ao criar, aceita ?os= para já deixar o gasto ligado a uma ordem de serviço.
 */
new class extends Component
{
    public ?int $expenseId = null;

    public string $description = '';

    public string $amount = '';

    public string $spentAt = '';

    public string $category = '';

    public string $serviceOrderId = '';

    public function mount(?int $expense = null): void
    {
        if ($expense === null) {
            $this->spentAt = now()->toDateString();
            $this->category = ExpenseCategory::Material->value;

            $orderId = (int) request()->query('os', 0);
            if ($orderId > 0 && app(ServiceOrderRepository::class)->find($orderId) !== null) {
                $this->serviceOrderId = (string) $orderId;
            }

            return;
        }

        $record = app(ExpenseRepository::class)->findOrFail($expense);

        $this->expenseId = $expense;
        $this->description = $record['description'];
        $this->amount = Formatter::moneyInput($record['amount']);
        $this->spentAt = $record['spent_at']->toDateString();
        $this->category = $record['category'];
        $this->serviceOrderId = $record['service_order_id'] === null ? '' : (string) $record['service_order_id'];
    }

    public function chooseCategory(string $category): void
    {
        if (ExpenseCategory::tryFrom($category) !== null) {
            $this->category = $category;
        }
    }

    public function save(ExpenseRepository $expenses): void
    {
        $this->validate(
            [
                'description' => ['required', 'string', 'min:2', 'max:120'],
                'amount' => ['required', 'string'],
                'spentAt' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
                'category' => ['required', Rule::enum(ExpenseCategory::class)],
                'serviceOrderId' => ['nullable', Rule::in(array_map('strval', array_keys($this->serviceOrderOptions)))],
            ],
            [
                'description.required' => __('Conte o que foi, por exemplo “Gasolina”.'),
                'amount.required' => __('Informe quanto gastou, por exemplo 50,00.'),
                'spentAt.required' => __('Informe o dia do gasto.'),
                'spentAt.before_or_equal' => __('A data não pode ser no futuro.'),
                'category.required' => __('Escolha o tipo do gasto.'),
                'serviceOrderId.in' => __('Escolha um serviço da lista ou deixe sem serviço.'),
            ],
            ['description' => __('o que foi'), 'amount' => __('valor'), 'spentAt' => __('data'), 'category' => __('tipo'), 'serviceOrderId' => __('serviço')],
        );

        $amount = Formatter::parseMoney($this->amount);

        if ($amount === null || $amount <= 0) {
            $this->addError('amount', __('Digite só o valor, por exemplo 50,00.'));

            return;
        }

        $data = [
            'description' => $this->description,
            'amount' => $amount,
            'category' => ExpenseCategory::from($this->category),
            'spent_at' => Carbon::createFromFormat('Y-m-d', $this->spentAt),
            'service_order_id' => $this->serviceOrderId === '' ? null : (int) $this->serviceOrderId,
        ];

        if ($this->expenseId === null) {
            $expenses->create($data);
            session()->flash('finance_notice', __('Gasto de :amount anotado.', ['amount' => Formatter::money($amount)]));
        } else {
            $expenses->update($this->expenseId, $data);
            session()->flash('finance_notice', __('Gasto corrigido.'));
        }

        $this->redirect($this->backUrl());
    }

    public function remove(ExpenseRepository $expenses): void
    {
        if ($this->expenseId === null) {
            return;
        }

        $expenses->remove($this->expenseId);
        session()->flash('finance_notice', __('Gasto excluído.'));

        $this->redirect($this->backUrl());
    }

    /**
     * Serviços que podem receber o gasto (não cancelados, mais recentes primeiro), mais o já ligado.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function serviceOrderOptions(): array
    {
        $current = $this->serviceOrderId === '' ? null : (int) $this->serviceOrderId;

        return app(ServiceOrderRepository::class)->all()
            ->filter(fn (array $order): bool => $order['status'] !== 'Cancelado' || $order['id'] === $current)
            ->sortByDesc('id')
            ->mapWithKeys(fn (array $order): array => [$order['id'] => __('OS #:id', ['id' => $order['id']]).' · '.$order['client_name'].' · '.$order['service']])
            ->all();
    }

    public function backUrl(): string
    {
        return route('financeiro.index');
    }

    public function render(): mixed
    {
        return $this->view()->title($this->expenseId === null ? 'Anotar gasto' : 'Corrigir gasto');
    }
};
?>

<div class="mx-auto max-w-2xl">
    <x-page-header :title="$expenseId === null ? __('Anotar gasto') : __('Corrigir gasto')" :subtitle="__('O que saiu do seu bolso')" :back="$this->backUrl()" />

    <form wire:submit="save" class="space-y-4" novalidate>
        <x-card class="space-y-4">
            <x-input :label="__('O que foi?')" wire:model="description" icon="pencil" :placeholder="__('Ex.: Gasolina, fita isolante')" required />
            <div class="grid grid-cols-2 gap-3">
                <x-input :label="__('Quanto? (:currency)', ['currency' => \App\Support\Formatter::currencySymbol()])" wire:model.blur="amount" inputmode="decimal" :placeholder="\App\Support\Formatter::moneyInput(50)" x-mask:dynamic="{{ \App\Support\Formatter::moneyMask() }}" required />
                <x-input type="date" :label="__('Quando?')" wire:model="spentAt" :max="now()->toDateString()" required />
            </div>
        </x-card>

        <x-card class="space-y-3">
            <h2 id="tipo-gasto" class="text-base font-bold text-ink">{{ __('Que tipo de gasto?') }}</h2>
            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3" role="radiogroup" aria-labelledby="tipo-gasto">
                @foreach (\App\Enums\ExpenseCategory::cases() as $option)
                    @php($selected = $category === $option->value)
                    <button
                        type="button"
                        role="radio"
                        aria-checked="{{ $selected ? 'true' : 'false' }}"
                        wire:click="chooseCategory('{{ $option->value }}')"
                        data-tipo-gasto="{{ $option->value }}"
                        @class([
                            'flex min-h-12 items-center gap-3 rounded-control border-2 px-3 text-left text-base font-semibold transition-colors',
                            'border-brand bg-brand-soft text-brand' => $selected,
                            'border-line bg-surface text-ink hover:border-brand/40' => ! $selected,
                        ])
                    >
                        <x-icon :name="$option->icon()" class="size-5" />
                        {{ $option->label() }}
                    </button>
                @endforeach
            </div>
            @error('category')
                <p class="text-sm text-danger">{{ $message }}</p>
            @enderror
        </x-card>

        <x-card class="space-y-4">
            <x-select
                :label="__('Foi para algum serviço?')"
                wire:model="serviceOrderId"
                icon="clipboard-check"
                :placeholder="__('Não, foi um gasto geral')"
                :options="$this->serviceOrderOptions"
                :hint="__('Opcional. Ajuda a saber quanto cada serviço custou.')"
            />
        </x-card>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <x-button variant="secondary" :href="$this->backUrl()">{{ __('Cancelar') }}</x-button>
            <x-button type="submit" size="lg" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">{{ $expenseId === null ? __('Anotar gasto') : __('Salvar') }}</span>
                <span wire:loading wire:target="save">{{ __('Salvando...') }}</span>
            </x-button>
        </div>
    </form>

    @if ($expenseId !== null)
        <div class="mt-8 border-t border-line pt-4 text-center">
            <button type="button" wire:click="remove" wire:confirm="{{ __('Excluir este gasto?') }}" class="min-h-11 rounded-control px-4 text-sm font-semibold text-danger hover:bg-danger-soft" data-acao="excluir-gasto">
                <x-icon name="trash" class="mr-1 inline size-5" />
                {{ __('Excluir este gasto') }}
            </button>
        </div>
    @endif
</div>
