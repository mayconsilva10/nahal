<?php

use App\Support\ClientOverview;
use App\Support\Demo\ClientRepository;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Clientes (§7.3): lista simples com nome, telefone, interesse, situação e último contato, com busca e filtro por situação.
 *
 * Simulação: ?simular=vazio (ainda sem clientes).
 */
new #[Title('Clientes')] class extends Component
{
    #[Url(as: 'filtro', except: 'todos')]
    public string $filter = 'todos';

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    public bool $simulateEmpty = false;

    public function mount(): void
    {
        $this->simulateEmpty = request()->query('simular') === 'vazio';

        if (! array_key_exists($this->filter, ClientRepository::FILTERS)) {
            $this->filter = 'todos';
        }
    }

    public function setFilter(string $filter): void
    {
        $this->filter = array_key_exists($filter, ClientRepository::FILTERS) ? $filter : 'todos';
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
    public function clients(): Collection
    {
        return $this->simulateEmpty ? collect() : app(ClientOverview::class)->list($this->filter, $this->search);
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function filterCounts(): array
    {
        return app(ClientRepository::class)->filterCounts();
    }

    #[Computed]
    public function hasClients(): bool
    {
        return ! $this->simulateEmpty && app(ClientRepository::class)->all()->isNotEmpty();
    }
};
?>

<div>
    <x-page-header :title="__('Clientes')" :subtitle="$this->hasClients ? trans_choice(':count cliente|:count clientes', $this->filterCounts['todos']) : null">
        <x-slot:actions>
            <span class="hidden sm:inline-flex">
                <x-button :href="route('clientes.create')" icon="plus">{{ __('Novo cliente') }}</x-button>
            </span>
            <a href="{{ route('clientes.create') }}" class="grid size-11 place-items-center rounded-full bg-brand text-white shadow-card hover:bg-brand-hover sm:hidden" aria-label="{{ __('Novo cliente') }}">
                <x-icon name="plus" />
            </a>
        </x-slot:actions>
    </x-page-header>

    @if (! $this->hasClients)
        <x-empty-state icon="users" :title="__('Nenhum cliente ainda')" :description="__('Quem mandar mensagem no WhatsApp entra aqui sozinho. Você também pode cadastrar um cliente agora.')">
            <x-button :href="route('clientes.create')" icon="plus">{{ __('Cadastrar cliente') }}</x-button>
        </x-empty-state>
    @else
        <div class="flex items-center gap-2">
            <x-search-input id="busca-clientes" :label="__('Buscar cliente')" wire:model.live.debounce.300ms="search" :placeholder="__('Buscar por nome, telefone, serviço ou bairro')" class="min-w-0 flex-1" />

            <x-filter-menu :label="__('Filtrar clientes por situação')" :options="collect(\App\Support\Demo\ClientRepository::FILTERS)->map(fn ($definition) => $definition['label'])->all()" :counts="$this->filterCounts" :selected="$filter" />
        </div>

        <div class="mt-3" wire:loading.class="opacity-60" wire:target="search, setFilter, clearSearch">
            <p class="sr-only" wire:loading wire:target="search, setFilter">{{ __('Buscando clientes...') }}</p>

            @if ($this->clients->isEmpty())
                <x-empty-state icon="search" :title="__('Nenhum cliente encontrado')" :description="$search !== '' ? __('Nada com “:search”. Confira o nome ou tente outra palavra.', ['search' => $search]) : __('Nenhum cliente nesta situação agora.')">
                    <x-button variant="secondary" size="sm" wire:click="clearSearch" icon="x">{{ __('Limpar busca e filtro') }}</x-button>
                </x-empty-state>
            @else
                {{-- Celular: lista --}}
                <x-card :padding="false" class="overflow-hidden lg:hidden">
                    <ul class="divide-y divide-line">
                        @foreach ($this->clients as $client)
                            <li wire:key="cliente-{{ $client['id'] }}">
                                <x-list-item
                                    :href="route('clientes.show', $client['id'])"
                                    :avatar="$client['name']"
                                    :title="$client['name']"
                                    :subtitle="$client['phone'].($client['interest'] ? ' · '.$client['interest'] : '')"
                                    :meta="$client['last_contact'] ? \App\Support\Formatter::relative($client['last_contact']) : __('Sem contato')"
                                    data-cliente="{{ $client['id'] }}"
                                >
                                    <x-badge>{{ __($client['status']) }}</x-badge>
                                </x-list-item>
                            </li>
                        @endforeach
                    </ul>
                </x-card>

                {{-- Desktop: tabela --}}
                <x-card :padding="false" class="hidden overflow-hidden lg:block">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-line bg-background/60 text-xs tracking-wide text-muted uppercase">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-semibold">{{ __('Nome') }}</th>
                                <th scope="col" class="px-3 py-3 font-semibold">{{ __('Telefone') }}</th>
                                <th scope="col" class="px-3 py-3 font-semibold">{{ __('Serviço ou interesse') }}</th>
                                <th scope="col" class="px-3 py-3 font-semibold">{{ __('Situação') }}</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">{{ __('Último contato') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($this->clients as $client)
                                <tr wire:key="linha-{{ $client['id'] }}" class="relative transition-colors hover:bg-background">
                                    <td class="px-5 py-3">
                                        <a href="{{ route('clientes.show', $client['id']) }}" class="flex items-center gap-3 font-semibold text-ink after:absolute after:inset-0">
                                            <x-avatar :name="$client['name']" size="sm" />
                                            {{ $client['name'] }}
                                        </a>
                                    </td>
                                    <td class="px-3 py-3 whitespace-nowrap text-muted">{{ $client['phone'] }}</td>
                                    <td class="px-3 py-3 text-muted">{{ $client['interest'] ?? '—' }}</td>
                                    <td class="px-3 py-3"><x-badge>{{ __($client['status']) }}</x-badge></td>
                                    <td class="px-5 py-3 text-right whitespace-nowrap text-muted">{{ $client['last_contact'] ? \App\Support\Formatter::relative($client['last_contact']) : __('Sem contato') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-card>
            @endif
        </div>
    @endif
</div>
