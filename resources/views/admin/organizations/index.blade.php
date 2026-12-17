{{-- Clientes do admin: organizações com busca, país, idioma, moeda, situação do plano, dias de teste, uso do ciclo e cadastro. --}}
@use('App\Enums\PlanStatus')
@use('App\Support\Localization')

@php
    $countryOptions = collect(Localization::countries())->mapWithKeys(fn (array $country, string $code): array => [$code => $country['name']])->all();
    $statusOptions = [PlanStatus::Trial->value => 'Teste grátis', PlanStatus::Active->value => 'Ativo', PlanStatus::Paused->value => 'Pausado'];
@endphp

<x-layouts::admin title="Clientes">
    <a href="{{ route('admin.inicio') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-muted hover:text-ink">
        <x-icon name="chevron-left" class="size-4" /> Início
    </a>
    <h1 class="mt-2 text-2xl font-bold text-ink">Clientes</h1>
    <p class="mt-1 text-muted">{{ $organizations->total() }} {{ $organizations->total() === 1 ? 'organização' : 'organizações' }}</p>

    <form method="GET" action="{{ route('admin.clientes.index') }}" class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_12rem_12rem_auto] lg:items-end" role="search">
        <x-input label="Buscar" name="busca" :value="$filters['busca']" icon="search" placeholder="Nome ou e-mail" />
        <x-select label="País" name="pais" :options="$countryOptions" placeholder="Todos" :value="$filters['pais']" />
        <x-select label="Situação" name="situacao" :options="$statusOptions" placeholder="Todas" :value="$filters['situacao']" />
        <x-button type="submit" icon="search" class="sm:col-span-2 lg:col-span-1">Buscar</x-button>
    </form>

    <x-card class="mt-6" :padding="false">
        @forelse ($organizations as $organization)
            @php
                $pauseReason = $organization->planPauseReason();
                $count = $conversations[$organization->id] ?? 0;
            @endphp
            <a href="{{ route('admin.clientes.show', $organization) }}" class="flex flex-col gap-2 border-b border-line px-4 py-3 last:border-b-0 hover:bg-background lg:flex-row lg:items-center lg:gap-4" data-admin-organization="{{ $organization->id }}">
                <div class="min-w-0 lg:flex-1">
                    <p class="truncate font-semibold text-ink">{{ $organization->name }}</p>
                    <p class="truncate text-sm text-muted">{{ $organization->email ?: 'Sem e-mail' }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-1.5 text-sm text-muted lg:w-64">
                    <x-flag :country="$organization->country" />
                    <span>{{ Localization::country($organization->country)['name'] ?? $organization->country }}</span>
                    <span>· {{ $organization->assistant_locale }} · {{ $organization->currency }}</span>
                </div>
                <div class="flex flex-wrap items-center gap-1.5 lg:w-56">
                    @if ($pauseReason !== null)
                        <x-badge tone="danger">Pausado</x-badge>
                        <span class="text-xs text-muted">{{ $pauseReason->adminLabel() }}</span>
                    @elseif ($organization->plan_status === PlanStatus::Trial)
                        <x-badge tone="info">Teste grátis</x-badge>
                        <span class="text-xs text-muted">{{ $organization->trialDaysLeft() }} {{ $organization->trialDaysLeft() === 1 ? 'dia' : 'dias' }}</span>
                    @else
                        <x-badge tone="success">Ativo</x-badge>
                    @endif
                </div>
                <div class="flex items-center justify-between gap-3 text-sm lg:w-48 lg:justify-end">
                    <span @class(['font-semibold', 'text-danger' => $count > $conversationLimit, 'text-ink' => $count <= $conversationLimit])>{{ $count }}/{{ $conversationLimit }} conversas</span>
                    <span class="text-muted">{{ $organization->created_at->timezone('America/Sao_Paulo')->format('d/m/Y') }}</span>
                </div>
            </a>
        @empty
            <p class="px-4 py-6 text-center text-muted">Nenhum cliente encontrado.</p>
        @endforelse
    </x-card>

    @if ($organizations->hasPages())
        <nav class="mt-4 flex items-center justify-between gap-3" aria-label="Páginas">
            @if ($organizations->onFirstPage())
                <span></span>
            @else
                <x-button :href="$organizations->previousPageUrl()" variant="secondary" size="sm" icon="chevron-left">Anterior</x-button>
            @endif
            <span class="text-sm text-muted">Página {{ $organizations->currentPage() }} de {{ $organizations->lastPage() }}</span>
            @if ($organizations->hasMorePages())
                <x-button :href="$organizations->nextPageUrl()" variant="secondary" size="sm" icon-right="chevron-right">Próxima</x-button>
            @else
                <span></span>
            @endif
        </nav>
    @endif
</x-layouts::admin>
