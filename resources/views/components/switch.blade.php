{{-- Interruptor liga/desliga com rótulo e descrição. Use com wire:model (booleano). --}}
@props(['label', 'description' => null, 'id' => null])

@php
    $field = $attributes->wire('model')->value();
    $id ??= $field ? 'campo-'.str_replace(['.', '_'], '-', $field) : 'switch-'.md5($label);
@endphp

<label for="{{ $id }}" class="flex min-h-11 cursor-pointer items-center justify-between gap-4">
    <span class="min-w-0">
        <span class="block font-semibold text-ink">{{ $label }}</span>
        @if ($description)
            <span class="block text-sm text-muted">{{ $description }}</span>
        @endif
    </span>
    <span class="relative inline-flex shrink-0">
        <input id="{{ $id }}" type="checkbox" role="switch" {{ $attributes->class('peer sr-only') }}>
        <span class="h-7 w-12 rounded-full bg-line transition-colors peer-checked:bg-success peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand" aria-hidden="true"></span>
        <span class="pointer-events-none absolute top-1 left-1 size-5 rounded-full bg-white shadow-card transition-transform peer-checked:translate-x-5" aria-hidden="true"></span>
    </span>
</label>
