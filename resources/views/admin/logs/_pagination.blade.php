{{-- Paginação simples (Anterior / Próxima) das listas de logs. --}}
@if ($paginator->hasPages())
    <nav class="mt-4 flex items-center justify-between gap-3" aria-label="Páginas">
        @if ($paginator->onFirstPage())
            <span></span>
        @else
            <x-button :href="$paginator->previousPageUrl()" variant="secondary" size="sm" icon="chevron-left">Anterior</x-button>
        @endif
        <span class="text-sm text-muted">Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</span>
        @if ($paginator->hasMorePages())
            <x-button :href="$paginator->nextPageUrl()" variant="secondary" size="sm" icon-right="chevron-right">Próxima</x-button>
        @else
            <span></span>
        @endif
    </nav>
@endif
