<?php

use App\Support\Demo\QuoteRepository;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Orçamentos (§7.5): lista por situação, com busca por cliente ou item.
 *
 * Simulação: ?simular=vazio (ainda sem orçamentos).
 */
new #[Title('Orçamentos')] class extends Component
{
    #[Url(as: 'situacao', except: 'todos')]
    public string $filter = 'todos';

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    public bool $simulateEmpty = false;

    public ?string $notice = null;

    public function mount(): void
    {
        $this->simulateEmpty = request()->query('simular') === 'vazio';
        $this->notice = session('quote_notice');

        if (! array_key_exists($this->filter, QuoteRepository::FILTERS)) {
            $this->filter = 'todos';
        }
    }

    public function setFilter(string $filter): void
    {
        $this->filter = array_key_exists($filter, QuoteRepository::FILTERS) ? $filter : 'todos';
    }

    public function clearSearch(): void
    {
        $this->search = '';
        $this->filter = 'todos';
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function quotes(): Collection
    {
        if ($this->simulateEmpty) {
            return collect();
        }

        $repository = app(QuoteRepository::class);

        return $repository->search($this->filter, $this->search)
            ->map(fn (array $quote): array => [...$quote, 'total' => $repository->total($quote)]);
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function filterCounts(): array
    {
        return app(QuoteRepository::class)->filterCounts();
    }

    #[Computed]
    public function hasQuotes(): bool
    {
        return ! $this->simulateEmpty && app(QuoteRepository::class)->all()->isNotEmpty();
    }

    /**
     * Soma dos orçamentos que ainda esperam resposta ou envio.
     */
    #[Computed]
    public function openTotal(): float
    {
        $repository = app(QuoteRepository::class);

        return (float) $repository->open()->sum(fn (array $quote): float => $repository->total($quote));
    }
};
?>

<div>
    <x-page-header :title="__('Orçamentos')" :subtitle="$this->hasQuotes ? __(':amount em aberto', ['amount' => \App\Support\Formatter::money($this->openTotal)]) : null">
        <x-slot:actions>
            <span class="hidden sm:inline-flex">
                <x-button :href="route('orcamentos.create')" icon="plus">{{ __('Novo orçamento') }}</x-button>
            </span>
            <a href="{{ route('orcamentos.create') }}" class="grid size-11 place-items-center rounded-full bg-brand text-white shadow-card hover:bg-brand-hover sm:hidden" aria-label="{{ __('Novo orçamento') }}">
                <x-icon name="plus" />
            </a>
        </x-slot:actions>
    </x-page-header>

    @if ($notice)
        <p class="mb-4 flex items-start gap-2 rounded-control bg-success-soft px-3 py-2 text-sm text-success" role="status">
            <x-icon name="check-circle" class="mt-0.5 size-4 shrink-0" />
            {{ $notice }}
        </p>
    @endif

    @if (! $this->hasQuotes)
        <x-empty-state icon="document" :title="__('Nenhum orçamento ainda')" :description="__('Monte um orçamento com seus serviços e produtos e envie pelo WhatsApp em poucos toques.')">
            <x-button :href="route('orcamentos.create')" icon="plus">{{ __('Criar orçamento') }}</x-button>
        </x-empty-state>
    @else
        <div class="flex items-center gap-2">
            <x-search-input id="busca-orcamentos" :label="__('Buscar orçamento')" wire:model.live.debounce.300ms="search" :placeholder="__('Buscar por cliente ou serviço')" class="min-w-0 flex-1" />

            <x-filter-menu :label="__('Filtrar orçamentos por situação')" :options="collect(\App\Support\Demo\QuoteRepository::FILTERS)->map(fn ($definition) => $definition['label'])->all()" :counts="$this->filterCounts" :selected="$filter" />
        </div>

        <div class="mt-3" wire:loading.class="opacity-60" wire:target="search, setFilter, clearSearch">
            <p class="sr-only" wire:loading wire:target="search, setFilter">{{ __('Buscando orçamentos...') }}</p>

            @if ($this->quotes->isEmpty())
                <x-empty-state icon="search" :title="__('Nenhum orçamento encontrado')" :description="$search !== '' ? __('Nada com “:search”. Confira o nome ou tente outra palavra.', ['search' => $search]) : __('Nenhum orçamento nesta situação agora.')">
                    <x-button variant="secondary" size="sm" wire:click="clearSearch" icon="x">{{ __('Limpar busca e filtro') }}</x-button>
                </x-empty-state>
            @else
                {{-- Celular: lista --}}
                <x-card :padding="false" class="overflow-hidden lg:hidden">
                    <ul class="divide-y divide-line">
                        @foreach ($this->quotes as $quote)
                            <li wire:key="orcamento-{{ $quote['id'] }}">
                                <a href="{{ route('orcamentos.show', $quote['id']) }}" class="flex min-h-16 items-start gap-3 px-4 py-3 transition-colors hover:bg-background" data-orcamento="{{ $quote['id'] }}">
                                    <x-avatar :name="$quote['client_name']" />
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-baseline justify-between gap-2">
                                            <p class="truncate font-semibold text-ink">{{ $quote['client_name'] }}</p>
                                            <p class="shrink-0 font-bold text-ink">{{ \App\Support\Formatter::money($quote['total']) }}</p>
                                        </div>
                                        <p class="truncate text-sm text-muted">{{ collect($quote['items'])->pluck('name')->implode(', ') ?: __('Sem itens') }}</p>
                                        <div class="mt-1 flex items-center justify-between gap-2">
                                            <x-badge>{{ __($quote['status']) }}</x-badge>
                                            @if (\App\Support\Demo\QuoteRepository::awaitsReview($quote))
                                            <span class="inline-flex items-center gap-1 text-xs font-semibold text-info" title="{{ __('Marcado pelo assistente. Confira.') }}" data-marcado-ia><x-icon name="sparkles" class="size-3.5" /> {{ __('Confira') }}</span>
                                        @endif
                                            <span class="text-xs text-muted">{{ \App\Support\Formatter::relative($quote['created_at']) }}</span>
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
                                <th scope="col" class="px-5 py-3 font-semibold">{{ __('Cliente') }}</th>
                                <th scope="col" class="px-3 py-3 font-semibold">{{ __('Itens') }}</th>
                                <th scope="col" class="px-3 py-3 font-semibold">{{ __('Situação') }}</th>
                                <th scope="col" class="px-3 py-3 font-semibold">{{ __('Criado em') }}</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">{{ __('Total') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($this->quotes as $quote)
                                <tr wire:key="linha-{{ $quote['id'] }}" class="relative transition-colors hover:bg-background">
                                    <td class="px-5 py-3 whitespace-nowrap">
                                        <a href="{{ route('orcamentos.show', $quote['id']) }}" class="flex items-center gap-3 font-semibold text-ink after:absolute after:inset-0">
                                            <x-avatar :name="$quote['client_name']" size="sm" />
                                            {{ $quote['client_name'] }}
                                        </a>
                                    </td>
                                    <td class="w-full max-w-0 px-3 py-3 text-muted"><p class="truncate">{{ collect($quote['items'])->pluck('name')->implode(', ') ?: __('Sem itens') }}</p></td>
                                    <td class="px-3 py-3">
                                        <span class="flex flex-wrap items-center gap-1.5">
                                            <x-badge>{{ __($quote['status']) }}</x-badge>
                                            @if (\App\Support\Demo\QuoteRepository::awaitsReview($quote))
                                            <span class="inline-flex items-center gap-1 text-xs font-semibold text-info" title="{{ __('Marcado pelo assistente. Confira.') }}" data-marcado-ia><x-icon name="sparkles" class="size-3.5" /> {{ __('Confira') }}</span>
                                        @endif
                                        </span>
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap text-muted">{{ \App\Support\Formatter::date($quote['created_at']) }}</td>
                                    <td class="px-5 py-3 text-right font-semibold whitespace-nowrap text-ink">{{ \App\Support\Formatter::money($quote['total']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-card>
            @endif
        </div>
    @endif
</div>
