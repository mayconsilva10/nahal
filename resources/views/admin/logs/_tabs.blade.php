{{-- Abas dos logs do admin: erros do sistema, ações registradas (auditoria), falhas de webhooks e pedidos de dados. --}}
@php
    $tabs = [
        'admin.logs.erros' => 'Erros do sistema',
        'admin.logs.auditoria' => 'Ações registradas',
        'admin.logs.webhooks' => 'Falhas de webhooks',
        'admin.logs.pedidos' => 'Pedidos de dados',
    ];
@endphp

<a href="{{ route('admin.inicio') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-muted hover:text-ink">
    <x-icon name="chevron-left" class="size-4" /> Início
</a>
<h1 class="mt-2 text-2xl font-bold text-ink">Logs</h1>

<nav class="mt-4 flex gap-2 overflow-x-auto border-b border-line" aria-label="Tipos de log">
    @foreach ($tabs as $tabRoute => $tabLabel)
        <a href="{{ route($tabRoute) }}"
            @class([
                '-mb-px shrink-0 border-b-2 px-3 py-2.5 text-sm font-semibold whitespace-nowrap',
                'border-brand text-brand' => request()->routeIs($tabRoute),
                'border-transparent text-muted hover:text-ink' => ! request()->routeIs($tabRoute),
            ])
            @if (request()->routeIs($tabRoute)) aria-current="page" @endif
        >{{ $tabLabel }}</a>
    @endforeach
</nav>
