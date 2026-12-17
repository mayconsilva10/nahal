{{-- Cabeçalho de tela: botão voltar opcional, título, subtítulo e ações (slot "actions"). "compact" reduz os espaçamentos. --}}
@props(['title', 'subtitle' => null, 'back' => null, 'compact' => false])

<header {{ $attributes->class([
    'sticky top-0 z-20 -mx-4 flex items-center gap-2 bg-background/90 px-4 backdrop-blur lg:static lg:mx-0 lg:bg-transparent lg:px-0 lg:backdrop-blur-none',
    'mb-4 min-h-16 py-3 lg:mb-6 lg:pt-8' => ! $compact,
    'mb-2 min-h-14 py-2 lg:mb-3 lg:pt-4' => $compact,
]) }}>
    @if ($back)
        <a href="{{ $back }}" class="-ml-2 grid size-11 shrink-0 place-items-center rounded-full text-brand hover:bg-brand-soft" aria-label="{{ __('Voltar') }}">
            <x-icon name="arrow-left" />
        </a>
    @endif

    <div class="min-w-0 flex-1">
        <h1 class="truncate text-xl font-bold text-ink lg:text-2xl">{{ $title }}</h1>
        @if ($subtitle)
            <p class="truncate text-sm text-muted">{{ $subtitle }}</p>
        @endif
    </div>

    @isset($actions)
        <div class="flex shrink-0 items-center gap-1">{{ $actions }}</div>
    @endisset
</header>
