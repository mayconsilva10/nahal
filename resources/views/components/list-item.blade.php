{{-- Linha de lista com avatar (nome) ou ícone, título, subtítulo, meta (hora) e contador. --}}
@props(['title', 'subtitle' => null, 'meta' => null, 'href' => null, 'avatar' => null, 'icon' => null, 'count' => null, 'chevron' => false])

@php
    $tag = $href ? 'a' : 'div';
@endphp

<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->class(['flex min-h-16 items-center gap-3 px-4 py-3', 'transition-colors hover:bg-background' => $href]) }}>
    @if ($avatar)
        <x-avatar :name="$avatar" />
    @elseif ($icon)
        <span class="grid size-11 shrink-0 place-items-center rounded-control bg-brand-soft text-brand">
            <x-icon :name="$icon" />
        </span>
    @endif

    <div class="min-w-0 flex-1">
        <p class="truncate font-semibold text-ink">{{ $title }}</p>
        @if ($subtitle)
            <p class="truncate text-sm text-muted">{{ $subtitle }}</p>
        @endif
        @if ($slot->isNotEmpty())
            <div class="mt-1 flex flex-wrap items-center gap-1.5">{{ $slot }}</div>
        @endif
    </div>

    @if ($meta || $count)
        <div class="flex shrink-0 flex-col items-end gap-1.5">
            @if ($meta)<span class="text-xs text-muted">{{ $meta }}</span>@endif
            @if ($count)
                <span class="grid h-5 min-w-5 place-items-center rounded-full bg-success px-1.5 text-xs font-bold text-white">
                    {{ $count }}<span class="sr-only"> {{ __('não lidas') }}</span>
                </span>
            @endif
        </div>
    @endif

    @if ($chevron)
        <x-icon name="chevron-right" class="size-5 text-muted" />
    @endif
</{{ $tag }}>
