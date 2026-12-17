@props(['month', 'isCurrent' => false])

{{-- Seletor de mês (anterior/próximo). Usado com o trait App\Support\Concerns\SelectsMonth. --}}
<x-card :padding="false" {{ $attributes->class('flex items-center gap-1 p-1') }}>
    <button type="button" wire:click="moveMonth(-1)" class="grid size-11 shrink-0 place-items-center rounded-full text-brand hover:bg-brand-soft" aria-label="{{ __('Mês anterior') }}" data-mes-anterior>
        <x-icon name="chevron-left" />
    </button>
    <p class="min-w-0 flex-1 truncate text-center font-semibold text-ink first-letter:uppercase" aria-live="polite" data-mes>{{ \App\Support\Formatter::month($month) }}</p>
    @if ($isCurrent)
        <span class="size-11 shrink-0" aria-hidden="true"></span>
    @else
        <button type="button" wire:click="moveMonth(1)" class="grid size-11 shrink-0 place-items-center rounded-full text-brand hover:bg-brand-soft" aria-label="{{ __('Próximo mês') }}" data-proximo-mes>
            <x-icon name="chevron-right" />
        </button>
    @endif
</x-card>
