@props([
    'variant' => 'primary',
    'size' => 'md',
    'href' => null,
    'icon' => null,
    'iconRight' => null,
    'type' => 'button',
    'block' => false,
])

@php
    $variants = [
        'primary' => 'bg-brand text-white shadow-card hover:bg-brand-hover',
        'secondary' => 'border border-line bg-surface text-brand hover:bg-brand-soft',
        'ghost' => 'text-brand hover:bg-brand-soft',
        'danger' => 'bg-danger text-white shadow-card hover:bg-danger/90',
        'success' => 'bg-success text-white shadow-card hover:bg-success/90',
        'dashed' => 'border border-dashed border-muted/50 bg-surface text-brand hover:bg-brand-soft',
    ];

    $sizes = [
        'sm' => 'min-h-9 gap-1.5 px-3 text-sm',
        'md' => 'min-h-11 gap-2 px-4 text-sm',
        'lg' => 'min-h-12 gap-2 px-5 text-base',
    ];

    /* Com "hidden" na classe (ex.: "hidden sm:inline-flex"), quem chama decide quando o botão aparece. */
    $hidden = preg_match('/(^|\s)hidden(\s|$)/', (string) $attributes->get('class')) === 1;

    $classes = implode(' ', [
        $hidden ? '' : 'inline-flex',
        'items-center justify-center rounded-control font-semibold transition-colors select-none',
        'disabled:pointer-events-none disabled:opacity-50',
        $block ? 'w-full' : '',
        $variants[$variant] ?? $variants['primary'],
        $sizes[$size] ?? $sizes['md'],
    ]);

    $iconSize = $size === 'sm' ? 'size-4' : 'size-5';
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>
        @if ($icon)<x-icon :name="$icon" :class="$iconSize" />@endif
        <span>{{ $slot }}</span>
        @if ($iconRight)<x-icon :name="$iconRight" :class="$iconSize" />@endif
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>
        @if ($icon)<x-icon :name="$icon" :class="$iconSize" />@endif
        <span>{{ $slot }}</span>
        @if ($iconRight)<x-icon :name="$iconRight" :class="$iconSize" />@endif
    </button>
@endif
