{{-- Campo de busca com lupa e rótulo só para leitores de tela. Use com wire:model.live.debounce. --}}
@props(['label', 'id'])

<div {{ $attributes->only('class')->class('relative') }}>
    <label for="{{ $id }}" class="sr-only">{{ $label }}</label>
    <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3.5 size-5 -translate-y-1/2 text-muted" />
    <input
        id="{{ $id }}"
        type="search"
        autocomplete="off"
        {{ $attributes->except('class') }}
        class="block min-h-11 w-full rounded-control border border-line bg-surface py-2.5 pr-3.5 pl-11 text-base text-ink placeholder:text-muted/80 focus:border-brand focus:ring-2 focus:ring-brand/15 focus:outline-none"
    >
</div>
