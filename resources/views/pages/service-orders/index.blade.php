<?php

use App\Support\Demo\ServiceOrderRepository;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Ordens de serviço (§7.7): lista por situação, com busca por cliente, serviço ou endereço.
 *
 * Simulação: ?simular=vazio (ainda sem ordens de serviço).
 */
new #[Title('Ordens de serviço')] class extends Component
{
    #[Url(as: 'situacao', except: 'todas')]
    public string $filter = 'todas';

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    public bool $simulateEmpty = false;

    public function mount(): void
    {
        $this->simulateEmpty = request()->query('simular') === 'vazio';

        if (! array_key_exists($this->filter, ServiceOrderRepository::FILTERS)) {
            $this->filter = 'todas';
        }
    }

    public function setFilter(string $filter): void
    {
        $this->filter = array_key_exists($filter, ServiceOrderRepository::FILTERS) ? $filter : 'todas';
    }

    public function clearSearch(): void
    {
        $this->search = '';
        $this->filter = 'todas';
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function orders(): Collection
    {
        return $this->simulateEmpty ? collect() : app(ServiceOrderRepository::class)->search($this->filter, $this->search);
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function filterCounts(): array
    {
        return app(ServiceOrderRepository::class)->filterCounts();
    }

    #[Computed]
    public function hasOrders(): bool
    {
        return ! $this->simulateEmpty && app(ServiceOrderRepository::class)->all()->isNotEmpty();
    }

    #[Computed]
    public function openCount(): int
    {
        return app(ServiceOrderRepository::class)->open()->count();
    }
};
?>

@php
    $whenLabel = function (array $order): string {
        return match (true) {
            $order['status'] === 'Concluído' && $order['completed_at'] => __('Concluído em :date', ['date' => \App\Support\Formatter::date($order['completed_at'])]),
            $order['status'] === 'Cancelado' => __('Cancelado'),
            $order['scheduled_at'] !== null => \App\Support\Formatter::dateTime($order['scheduled_at']),
            default => __('Sem data'),
        };
    };
@endphp

<div>
    <x-page-header :title="__('Ordens de serviço')" :subtitle="$this->hasOrders ? trans_choice(':count serviço em aberto|:count serviços em aberto', $this->openCount) : null">
        <x-slot:actions>
            <x-button class="hidden sm:inline-flex" :href="route('ordens-de-servico.create')" icon="plus" data-nova-ordem>{{ __('Nova ordem') }}</x-button>
            <a href="{{ route('ordens-de-servico.create') }}" class="grid size-11 place-items-center rounded-full bg-brand text-white shadow-card hover:bg-brand-hover sm:hidden" aria-label="{{ __('Nova ordem de serviço') }}">
                <x-icon name="plus" />
            </a>
        </x-slot:actions>
    </x-page-header>

    @if (! $this->hasOrders)
        <x-empty-state icon="clipboard-check" :title="__('Nenhuma ordem de serviço ainda')" :description="__('A ordem de serviço nasce quando o cliente aprova um orçamento. Se o serviço já está combinado, crie a ordem direto.')">
            <div class="flex flex-wrap justify-center gap-2">
                <x-button :href="route('ordens-de-servico.create')" icon="plus">{{ __('Nova ordem de serviço') }}</x-button>
                <x-button variant="secondary" :href="route('orcamentos.index')" icon="document">{{ __('Ver orçamentos') }}</x-button>
            </div>
        </x-empty-state>
    @else
        <div class="flex items-center gap-2">
            <x-search-input id="busca-ordens" :label="__('Buscar ordem de serviço')" wire:model.live.debounce.300ms="search" :placeholder="__('Buscar cliente, serviço ou endereço')" class="min-w-0 flex-1" />

            <x-filter-menu :label="__('Filtrar ordens de serviço por situação')" :options="collect(\App\Support\Demo\ServiceOrderRepository::FILTERS)->map(fn ($definition) => $definition['label'])->all()" :counts="$this->filterCounts" :selected="$filter" />
        </div>

        <div class="mt-3" wire:loading.class="opacity-60" wire:target="search, setFilter, clearSearch">
            <p class="sr-only" wire:loading wire:target="search, setFilter">{{ __('Buscando ordens de serviço...') }}</p>

            @if ($this->orders->isEmpty())
                <x-empty-state icon="search" :title="__('Nenhuma ordem encontrada')" :description="$search !== '' ? __('Nada com “:search”. Confira o nome ou tente outra palavra.', ['search' => $search]) : __('Nenhuma ordem de serviço nesta situação agora.')">
                    <x-button variant="secondary" size="sm" wire:click="clearSearch" icon="x">{{ __('Limpar busca e filtro') }}</x-button>
                </x-empty-state>
            @else
                {{-- Celular: lista --}}
                <x-card :padding="false" class="overflow-hidden lg:hidden">
                    <ul class="divide-y divide-line">
                        @foreach ($this->orders as $order)
                            <li wire:key="ordem-{{ $order['id'] }}">
                                <a href="{{ route('ordens-de-servico.show', $order['id']) }}" class="flex min-h-16 items-start gap-3 px-4 py-3 transition-colors hover:bg-background" data-ordem="{{ $order['id'] }}">
                                    <span class="grid size-11 shrink-0 place-items-center rounded-full bg-brand-soft text-brand"><x-icon name="wrench" class="size-5" /></span>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate font-semibold text-ink">{{ $order['service'] }}</p>
                                        <p class="truncate text-sm text-muted">{{ $order['client_name'] }} · {{ __('OS #:id', ['id' => $order['id']]) }}</p>
                                        <div class="mt-1 flex flex-wrap items-center justify-between gap-x-2 gap-y-1">
                                            <x-badge>{{ __($order['status']) }}</x-badge>
                                            <span @class(['text-xs', 'font-semibold text-warning-strong' => $whenLabel($order) === __('Sem data'), 'text-muted' => $whenLabel($order) !== __('Sem data')])>{{ $whenLabel($order) }}</span>
                                        </div>
                                    </div>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </x-card>

                {{-- Desktop: tabela --}}
                <x-card :padding="false" class="hidden overflow-hidden lg:block">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-line bg-background/60 text-xs tracking-wide text-muted uppercase">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-semibold">{{ __('Serviço') }}</th>
                                <th scope="col" class="px-3 py-3 font-semibold">{{ __('Cliente') }}</th>
                                <th scope="col" class="px-3 py-3 font-semibold">{{ __('Data') }}</th>
                                <th scope="col" class="px-3 py-3 font-semibold">{{ __('Situação') }}</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">{{ __('Valor') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($this->orders as $order)
                                <tr wire:key="linha-{{ $order['id'] }}" class="relative transition-colors hover:bg-background">
                                    <td class="w-full max-w-0 px-5 py-3">
                                        <a href="{{ route('ordens-de-servico.show', $order['id']) }}" class="block truncate font-semibold text-ink after:absolute after:inset-0">{{ $order['service'] }}</a>
                                        <p class="truncate text-xs text-muted">{{ __('OS #:id', ['id' => $order['id']]) }}{{ $order['address'] ? ' · '.$order['address'] : '' }}</p>
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap">
                                        <span class="flex items-center gap-2 text-ink"><x-avatar :name="$order['client_name']" size="sm" /> {{ $order['client_name'] }}</span>
                                    </td>
                                    <td @class(['px-3 py-3 whitespace-nowrap', 'font-semibold text-warning-strong' => $whenLabel($order) === __('Sem data'), 'text-muted' => $whenLabel($order) !== __('Sem data')])>{{ $whenLabel($order) }}</td>
                                    <td class="px-3 py-3"><x-badge>{{ __($order['status']) }}</x-badge></td>
                                    <td class="px-5 py-3 text-right font-semibold whitespace-nowrap text-ink">{{ \App\Support\Formatter::money($order['total']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-card>
            @endif
        </div>
    @endif
</div>
