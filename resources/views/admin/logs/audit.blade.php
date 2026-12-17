{{-- Ações registradas (auditoria): filtro por pessoa, ação e período. --}}
<x-layouts::admin title="Logs · Ações registradas">
    @include('admin.logs._tabs')

    <form method="GET" action="{{ route('admin.logs.auditoria') }}" class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_auto_auto_auto] lg:items-end" role="search">
        <x-input label="Pessoa" name="pessoa" :value="$person" icon="search" placeholder="Nome ou e-mail" />
        <x-select label="Ação" name="acao" :options="$actions->combine($actions)->all()" placeholder="Todas" :value="$action" />
        <x-input label="De" name="de" type="date" :value="$from" />
        <x-input label="Até" name="ate" type="date" :value="$until" />
        <x-button type="submit" icon="search">Filtrar</x-button>
    </form>

    @if ($errors->any())
        <p class="mt-4 rounded-control bg-danger-soft px-4 py-3 font-semibold text-danger" role="alert">{{ $errors->first() }}</p>
    @endif

    <p class="mt-4 text-sm text-muted">{{ $logs->total() }} {{ $logs->total() === 1 ? 'ação' : 'ações' }}</p>

    <x-card class="mt-3" :padding="false">
        @forelse ($logs as $log)
            <div class="flex flex-col gap-1 border-b border-line px-4 py-3 last:border-b-0 sm:flex-row sm:items-start sm:justify-between sm:gap-4" data-admin-audit="{{ $log->action }}">
                <div class="min-w-0">
                    <p class="font-mono font-semibold text-ink">{{ $log->action }}</p>
                    <p class="truncate text-sm text-muted">
                        {{ $log->user?->email ?? 'Sistema ou visitante' }}@if ($log->ip_address) · {{ $log->ip_address }}@endif
                        @if ($log->target_type) · {{ class_basename($log->target_type) }} #{{ $log->target_id }}@endif
                    </p>
                    @if ($log->data)
                        <details class="mt-1">
                            <summary class="cursor-pointer text-sm font-semibold text-brand">Detalhes</summary>
                            <pre class="mt-2 max-h-60 overflow-auto rounded-control bg-background p-3 text-xs text-ink">{{ json_encode($log->data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                        </details>
                    @endif
                </div>
                <p class="shrink-0 text-sm text-muted">{{ $log->created_at->format('d/m/Y H:i') }}</p>
            </div>
        @empty
            <p class="px-4 py-8 text-center text-muted">Nenhuma ação encontrada.</p>
        @endforelse
    </x-card>

    @include('admin.logs._pagination', ['paginator' => $logs])
</x-layouts::admin>
