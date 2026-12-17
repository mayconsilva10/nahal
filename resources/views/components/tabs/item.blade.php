{{-- Aba em formato de pílula. Com "href" vira link; sem "href" é um botão (use wire:click). size="sm": compacta, divide a largura da linha. --}}
@props(['active' => false, 'href' => null, 'count' => null, 'size' => 'md'])

@php
    $classes = [
        'inline-flex items-center rounded-control font-semibold transition-colors',
        'min-h-10 shrink-0 gap-2 px-4 text-sm' => $size !== 'sm',
        'min-h-8 min-w-0 flex-auto justify-center gap-1 px-2 text-[13px]' => $size === 'sm',
        'bg-brand text-white shadow-card' => $active,
        'border border-line bg-surface text-ink hover:bg-brand-soft' => ! $active,
    ];
@endphp

@if ($href)
    <a href="{{ $href }}" role="tab" aria-selected="{{ $active ? 'true' : 'false' }}" @if ($active) aria-current="page" @endif {{ $attributes->class($classes) }}>
@else
    <button type="button" role="tab" aria-selected="{{ $active ? 'true' : 'false' }}" {{ $attributes->class($classes) }}>
@endif
        {{ $slot }}
        @if ($count !== null)
            @if ($size === 'sm')
                <span @class(['text-xs font-bold', 'text-white/70' => $active, 'text-muted' => ! $active])>{{ $count }}</span>
            @else
                <span @class(['rounded-full px-2 py-0.5 text-xs font-bold', 'bg-white/20 text-white' => $active, 'bg-brand-soft text-muted' => ! $active])>{{ $count }}</span>
            @endif
        @endif
@if ($href)
    </a>
@else
    </button>
@endif
