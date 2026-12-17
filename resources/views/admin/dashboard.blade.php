{{-- Início do admin: as áreas e as últimas ações registradas. --}}
@php
    $areas = [
        ['icon' => 'users', 'title' => 'Clientes', 'text' => 'Organizações, plano e uso.', 'route' => 'admin.clientes.index'],
        ['icon' => 'banknotes', 'title' => 'Pagamentos e custos', 'text' => 'Cobranças, falhas e custos de IA.', 'route' => 'admin.pagamentos.index'],
        ['icon' => 'tag', 'title' => 'Cupons', 'text' => 'Descontos para novos clientes.', 'route' => 'admin.cupons.index'],
        ['icon' => 'document', 'title' => 'Logs', 'text' => 'Erros, ações, webhooks e pedidos de dados.', 'route' => 'admin.logs.erros'],
    ];
@endphp

<x-layouts::admin title="Início">
    <h1 class="text-2xl font-bold text-ink">Olá, {{ auth()->user()->name }}</h1>
    <p class="mt-1 text-muted">Área administrativa do ServiceFlow.</p>

    <section class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4" aria-label="Áreas">
        @foreach ($areas as $area)
            @php($areaRoute = $area['route'] ?? null)
            <x-card class="flex items-start gap-3" :href="$areaRoute ? route($areaRoute) : null">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-control bg-brand-soft text-brand">
                    <x-icon :name="$area['icon']" class="size-5" />
                </span>
                <div class="min-w-0">
                    <p class="font-semibold text-ink">{{ $area['title'] }}</p>
                    <p class="text-sm text-muted">{{ $area['text'] }}</p>
                    @if ($areaRoute)
                        <p class="mt-1 text-xs font-semibold text-brand">Abrir</p>
                    @else
                        <p class="mt-1 text-xs font-semibold text-muted">Em breve</p>
                    @endif
                </div>
            </x-card>
        @endforeach
    </section>

    <section class="mt-8">
        <h2 class="text-lg font-bold text-ink">Últimas ações</h2>

        <x-card class="mt-3" :padding="false">
            @forelse ($recentLogs as $log)
                <div class="flex flex-col gap-0.5 border-b border-line px-4 py-3 last:border-b-0 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <p class="font-semibold text-ink">{{ $log->action }}</p>
                        <p class="truncate text-sm text-muted">{{ $log->user?->email ?? 'Sistema ou visitante' }} · {{ $log->ip_address }}</p>
                    </div>
                    <p class="shrink-0 text-sm text-muted">{{ $log->created_at->timezone('America/Sao_Paulo')->format('d/m/Y H:i') }}</p>
                </div>
            @empty
                <p class="px-4 py-6 text-center text-muted">Nenhuma ação registrada ainda.</p>
            @endforelse
        </x-card>
    </section>
</x-layouts::admin>
