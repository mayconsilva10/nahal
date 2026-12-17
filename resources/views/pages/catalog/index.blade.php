<?php

use App\Support\Demo\CatalogRepository;
use App\Support\Demo\ProductRepository;
use App\Support\Demo\ServiceRepository;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Produtos e Serviços (§7.4): abas Serviços/Produtos com contagem, busca e filtro por situação (ativo/inativo).
 *
 * Simulação: ?simular=vazio (ainda sem cadastros).
 */
new #[Title('Produtos e Serviços')] class extends Component
{
    public const TABS = ['servicos', 'produtos'];

    #[Url(as: 'aba', except: 'servicos')]
    public string $tab = 'servicos';

    #[Url(as: 'situacao', except: 'todos')]
    public string $status = 'todos';

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    public bool $simulateEmpty = false;

    public ?string $notice = null;

    /** Item que acabou de ser ativado/desativado (para desfazer). */
    public ?int $undoId = null;

    public function mount(): void
    {
        $this->simulateEmpty = request()->query('simular') === 'vazio';
        $this->notice = session('catalog_notice');

        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = 'servicos';
        }

        if (! array_key_exists($this->status, CatalogRepository::STATUS_FILTERS)) {
            $this->status = 'todos';
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, self::TABS, true) ? $tab : 'servicos';
        $this->search = '';
        $this->status = 'todos';
        $this->notice = null;
        $this->undoId = null;
    }

    public function setStatus(string $status): void
    {
        $this->status = array_key_exists($status, CatalogRepository::STATUS_FILTERS) ? $status : 'todos';
    }

    public function clearSearch(): void
    {
        $this->search = '';
        $this->status = 'todos';
    }

    public function toggleActive(int $id, bool $undo = false): void
    {
        $item = $this->repository()->toggleActive($id);
        $isService = $this->tab === 'servicos';

        $this->notice = match (true) {
            $item['active'] && $isService => __('Serviço “:name” ativado. O assistente já pode oferecer.', ['name' => $item['name']]),
            $item['active'] => __('Produto “:name” ativado. O assistente já pode oferecer.', ['name' => $item['name']]),
            $isService => __('Serviço “:name” desativado. O assistente deixa de oferecer.', ['name' => $item['name']]),
            default => __('Produto “:name” desativado. O assistente deixa de oferecer.', ['name' => $item['name']]),
        };
        $this->undoId = $undo ? null : $id;

        if ($undo) {
            $this->notice = __('Pronto, desfeito.');
        }
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function items(): Collection
    {
        return $this->simulateEmpty ? collect() : $this->repository()->search($this->status, $this->search);
    }

    /**
     * @return array{servicos: int, produtos: int}
     */
    #[Computed]
    public function tabCounts(): array
    {
        if ($this->simulateEmpty) {
            return ['servicos' => 0, 'produtos' => 0];
        }

        return [
            'servicos' => app(ServiceRepository::class)->all()->count(),
            'produtos' => app(ProductRepository::class)->all()->count(),
        ];
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function statusCounts(): array
    {
        return $this->repository()->statusCounts();
    }

    #[Computed]
    public function hasItems(): bool
    {
        return $this->tabCounts[$this->tab] > 0;
    }

    public function createUrl(): string
    {
        return $this->tab === 'servicos' ? route('servicos.create') : route('servicos.produtos.create');
    }

    public function importUrl(): string
    {
        return route('servicos.importar', $this->tab === 'produtos' ? ['tipo' => 'produto'] : []);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public function editUrl(array $item): string
    {
        return $this->tab === 'servicos' ? route('servicos.edit', $item['id']) : route('servicos.produtos.edit', $item['id']);
    }

    private function repository(): CatalogRepository
    {
        return $this->tab === 'servicos' ? app(ServiceRepository::class) : app(ProductRepository::class);
    }
};
?>

@php
    $isServices = $tab === 'servicos';
    $addLabel = $isServices ? __('Adicionar serviço') : __('Adicionar produto');
@endphp

<div>
    <x-page-header :title="__('Produtos e Serviços')" :subtitle="__('O que você oferece e quanto cobra')">
        <x-slot:actions>
            <span class="hidden sm:inline-flex sm:gap-2">
                <x-button variant="secondary" :href="$this->importUrl()" icon="document">{{ __('Enviar lista') }}</x-button>
                <x-button :href="$this->createUrl()" icon="plus">{{ $addLabel }}</x-button>
            </span>
            <a href="{{ $this->importUrl() }}" class="grid size-11 place-items-center rounded-full border border-line bg-surface text-brand hover:bg-brand-soft sm:hidden" aria-label="{{ __('Enviar lista') }}">
                <x-icon name="document" />
            </a>
        </x-slot:actions>
    </x-page-header>

    <x-tabs :label="__('Tipo de cadastro')">
        <x-tabs.item wire:click="setTab('servicos')" :active="$isServices" :count="$this->tabCounts['servicos']" class="flex-1 justify-center sm:flex-none">{{ __('Serviços') }}</x-tabs.item>
        <x-tabs.item wire:click="setTab('produtos')" :active="! $isServices" :count="$this->tabCounts['produtos']" class="flex-1 justify-center sm:flex-none">{{ __('Produtos') }}</x-tabs.item>
    </x-tabs>

    @if ($notice)
        <div class="mt-3 flex items-start gap-2 rounded-control bg-success-soft px-3 py-2 text-sm text-success" role="status">
            <x-icon name="check-circle" class="mt-0.5 size-4 shrink-0" />
            <p class="flex-1">{{ $notice }}</p>
            @if ($undoId)
                <button type="button" wire:click="toggleActive({{ $undoId }}, true)" class="-my-1 min-h-8 shrink-0 rounded-full px-2 font-semibold underline hover:bg-success/10">{{ __('Desfazer') }}</button>
            @endif
        </div>
    @endif

    @if (! $this->hasItems)
        <x-empty-state
            :icon="$isServices ? 'wrench' : 'cube'"
            :title="$isServices ? __('Nenhum serviço cadastrado') : __('Nenhum produto cadastrado')"
            :description="$isServices
                ? __('Cadastre o que você faz e quanto cobra. O assistente usa isso para responder seus clientes.')
                : __('Cadastre as peças e materiais que você vende. Estoque é opcional.')"
        >
            <div class="flex flex-col gap-2 sm:flex-row">
                <x-button :href="$this->createUrl()" icon="plus">{{ $addLabel }}</x-button>
                <x-button variant="secondary" :href="$this->importUrl()" icon="document">{{ __('Enviar lista') }}</x-button>
            </div>
        </x-empty-state>
    @else
        <div class="mt-3 flex items-center gap-2">
            <x-search-input id="busca-catalogo" :label="$isServices ? __('Buscar serviço') : __('Buscar produto')" wire:model.live.debounce.300ms="search" :placeholder="$isServices ? __('Buscar serviço...') : __('Buscar produto...')" class="min-w-0 flex-1" />

            <x-filter-menu :label="__('Filtrar por situação')" :options="collect(\App\Support\Demo\CatalogRepository::STATUS_FILTERS)->map(fn ($definition) => $definition['label'])->all()" :counts="$this->statusCounts" :selected="$status" action="setStatus" />
        </div>

        <div class="mt-3" wire:loading.class="opacity-60" wire:target="search, setStatus, setTab, clearSearch">
            <p class="sr-only" wire:loading wire:target="search, setStatus">{{ __('Buscando...') }}</p>

            @if ($this->items->isEmpty())
                <x-empty-state icon="search" :title="$isServices ? __('Nenhum serviço encontrado') : __('Nenhum produto encontrado')" :description="$search !== '' ? __('Nada com “:search”. Confira o nome ou tente outra palavra.', ['search' => $search]) : __('Nenhum cadastro nesta situação.')">
                    <x-button variant="secondary" size="sm" wire:click="clearSearch" icon="x">{{ __('Limpar busca e filtro') }}</x-button>
                </x-empty-state>
            @else
                {{-- Celular: lista como no mockup --}}
                <x-card :padding="false" class="overflow-hidden lg:hidden">
                    <ul class="divide-y divide-line">
                        @foreach ($this->items as $item)
                            <li wire:key="{{ $tab }}-{{ $item['id'] }}">
                                <a href="{{ $this->editUrl($item) }}" @class(['flex min-h-20 items-center gap-3 px-4 py-3 transition-colors hover:bg-background', 'opacity-70' => ! $item['active']]) data-item="{{ $item['id'] }}">
                                    <span class="grid size-14 shrink-0 place-items-center rounded-control bg-brand-soft text-brand">
                                        <x-icon :name="$isServices ? \App\Support\Demo\ServiceRepository::icon($item) : 'cube'" class="size-7" />
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block font-semibold text-ink">{{ $item['name'] }}</span>
                                        <span class="block text-sm text-muted">
                                            @if ($item['code'] ?? null)
                                                {{ __('Cód. :code', ['code' => $item['code']]) }} ·
                                            @endif
                                            {{ $isServices ? \App\Support\Demo\ServiceRepository::priceLabel($item) : \App\Support\Formatter::money($item['price']) }}
                                            @if ($isServices && $item['duration'])
                                                · {{ __($item['duration']) }}
                                            @elseif (! $isServices && $item['stock'] !== null)
                                                · {{ trans_choice(':count em estoque|:count em estoque', $item['stock']) }}
                                            @endif
                                        </span>
                                        <span class="mt-1 flex flex-wrap gap-1.5">
                                            <x-badge :tone="$item['active'] ? 'success' : 'neutral'">{{ $item['active'] ? __('Ativo') : __('Inativo') }}</x-badge>
                                            @if (! $isServices && $item['availability'] !== 'Pronta entrega')
                                                <x-badge :tone="$item['availability'] === 'Em falta' ? 'danger' : 'info'">{{ __($item['availability']) }}</x-badge>
                                            @endif
                                        </span>
                                    </span>
                                    <x-icon name="chevron-right" class="size-5 shrink-0 text-muted" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </x-card>

                {{-- Desktop: tabela com ação de ativar/desativar --}}
                <x-card :padding="false" class="hidden overflow-hidden lg:block">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-line bg-background/60 text-xs tracking-wide text-muted uppercase">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-semibold">{{ $isServices ? __('Serviço') : __('Produto') }}</th>
                                @if ($isServices)
                                    <th scope="col" class="hidden px-3 py-3 font-semibold xl:table-cell">{{ __('Categoria') }}</th>
                                    <th scope="col" class="px-3 py-3 font-semibold">{{ __('Preço') }}</th>
                                    <th scope="col" class="px-3 py-3 font-semibold">{{ __('Duração') }}</th>
                                @else
                                    <th scope="col" class="px-3 py-3 font-semibold">{{ __('Preço') }}</th>
                                    <th scope="col" class="px-3 py-3 font-semibold">{{ __('Custo') }}</th>
                                    <th scope="col" class="px-3 py-3 font-semibold">{{ __('Estoque') }}</th>
                                @endif
                                <th scope="col" class="px-3 py-3 font-semibold">{{ __('Situação') }}</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold"><span class="sr-only">{{ __('Ações') }}</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($this->items as $item)
                                <tr wire:key="linha-{{ $tab }}-{{ $item['id'] }}" @class(['transition-colors hover:bg-background', 'text-muted' => ! $item['active']])>
                                    <td class="w-full max-w-0 px-5 py-3">
                                        <a href="{{ $this->editUrl($item) }}" class="flex min-w-0 items-center gap-3">
                                            <span class="grid size-10 shrink-0 place-items-center rounded-control bg-brand-soft text-brand">
                                                <x-icon :name="$isServices ? \App\Support\Demo\ServiceRepository::icon($item) : 'cube'" class="size-5" />
                                            </span>
                                            <span class="min-w-0">
                                                <span class="block font-semibold text-ink hover:underline">{{ $item['name'] }}</span>
                                                @if ($item['code'] ?? null)
                                                    <span class="block text-xs text-muted">{{ __('Cód. :code', ['code' => $item['code']]) }}</span>
                                                @endif
                                                @if ($item['description'])
                                                    <span class="block truncate text-xs text-muted">{{ $item['description'] }}</span>
                                                @endif
                                            </span>
                                        </a>
                                    </td>
                                    @if ($isServices)
                                        <td class="hidden px-3 py-3 whitespace-nowrap text-muted xl:table-cell">{{ $item['category'] ? __($item['category']) : '—' }}</td>
                                        <td class="px-3 py-3 whitespace-nowrap">{{ \App\Support\Demo\ServiceRepository::priceLabel($item) }}</td>
                                        <td class="px-3 py-3 whitespace-nowrap text-muted">{{ $item['duration'] ? __($item['duration']) : '—' }}</td>
                                    @else
                                        <td class="px-3 py-3 whitespace-nowrap">{{ \App\Support\Formatter::money($item['price']) }}</td>
                                        <td class="px-3 py-3 whitespace-nowrap text-muted">{{ $item['cost'] !== null ? \App\Support\Formatter::money($item['cost']) : '—' }}</td>
                                        <td class="px-3 py-3 whitespace-nowrap text-muted">
                                            {{ $item['stock'] ?? '—' }}
                                            @if ($item['availability'] !== 'Pronta entrega')
                                                <x-badge class="ml-1" :tone="$item['availability'] === 'Em falta' ? 'danger' : 'info'">{{ __($item['availability']) }}</x-badge>
                                            @endif
                                        </td>
                                    @endif
                                    <td class="px-3 py-3"><x-badge :tone="$item['active'] ? 'success' : 'neutral'">{{ $item['active'] ? __('Ativo') : __('Inativo') }}</x-badge></td>
                                    <td class="px-5 py-3 whitespace-nowrap">
                                        <div class="flex justify-end gap-1">
                                            <x-button variant="ghost" size="sm" wire:click="toggleActive({{ $item['id'] }})" wire:loading.attr="disabled" wire:target="toggleActive">
                                                {{ $item['active'] ? __('Desativar') : __('Ativar') }}
                                            </x-button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-card>
            @endif
        </div>

        <div class="mt-4 lg:hidden">
            <x-button :href="$this->createUrl()" icon="plus" size="lg" block>{{ $addLabel }}</x-button>
        </div>
    @endif
</div>
