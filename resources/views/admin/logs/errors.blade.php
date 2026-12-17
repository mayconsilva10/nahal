{{-- Erros do sistema: fim do log do Laravel, filtrado por nível e dia, do mais recente para o mais antigo. --}}
@php
    $levelTones = ['emergency' => 'danger', 'alert' => 'danger', 'critical' => 'danger', 'error' => 'danger', 'warning' => 'warning', 'notice' => 'info', 'info' => 'info', 'debug' => 'neutral'];
@endphp

<x-layouts::admin title="Logs · Erros do sistema">
    @include('admin.logs._tabs')

    <form method="GET" action="{{ route('admin.logs.erros') }}" class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end" role="search">
        <x-select label="Nível" name="nivel" :options="array_combine($levels, array_map('ucfirst', $levels))" placeholder="Todos" :value="$level" />
        <x-input label="Dia" name="data" type="date" :value="$date" />
        <x-button type="submit" icon="search">Filtrar</x-button>
    </form>

    @if ($errors->any())
        <p class="mt-4 rounded-control bg-danger-soft px-4 py-3 font-semibold text-danger" role="alert">{{ $errors->first() }}</p>
    @endif

    <p class="mt-4 text-sm text-muted">Mostra até 100 registros do fim do arquivo de log (o arquivo inteiro não é carregado).</p>

    <x-card class="mt-3" :padding="false">
        @forelse ($entries as $entry)
            <details class="group border-b border-line px-4 py-3 last:border-b-0" data-admin-log-entry="{{ $entry['level'] }}">
                <summary class="flex cursor-pointer list-none flex-col gap-1 sm:flex-row sm:items-start sm:gap-3">
                    <span class="flex shrink-0 items-center gap-2">
                        <x-badge :tone="$levelTones[$entry['level']] ?? 'neutral'">{{ ucfirst($entry['level']) }}</x-badge>
                        <span class="text-sm text-muted">{{ \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $entry['date'])->format('d/m/Y') }} {{ $entry['time'] }}</span>
                    </span>
                    <span class="min-w-0 break-words font-mono text-sm text-ink">{{ $entry['message'] }}</span>
                </summary>
                @if ($entry['details'] !== '')
                    <pre class="mt-3 max-h-80 overflow-auto rounded-control bg-background p-3 text-xs text-ink">{{ $entry['details'] }}</pre>
                @endif
            </details>
        @empty
            <p class="px-4 py-8 text-center text-muted">
                {{ $hasFile ? 'Nenhum registro com esses filtros.' : 'Ainda não existe arquivo de log.' }}
            </p>
        @endforelse
    </x-card>
</x-layouts::admin>
