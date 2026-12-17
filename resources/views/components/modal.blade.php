{{--
    Modal de confirmação.
    Abrir: $dispatch('open-modal', 'nome') no Alpine ou $this->dispatch('open-modal', name: 'nome') no Livewire.
    Ação: informe "confirm-action" (método Livewire) ou use o slot "confirm".
--}}
@props([
    'name',
    'title',
    'description' => null,
    'confirmLabel' => __('Confirmar'),
    'cancelLabel' => __('Cancelar'),
    'confirmAction' => null,
    'variant' => 'primary',
    'icon' => null,
])

<div
    x-data="{ open: false }"
    x-on:open-modal.window="if ($event.detail === @js($name) || $event.detail?.name === @js($name)) open = true"
    x-on:close-modal.window="if ($event.detail === @js($name) || $event.detail?.name === @js($name)) open = false"
    x-on:keydown.escape.window="open = false"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-center"
    role="dialog"
    aria-modal="true"
    aria-labelledby="modal-{{ $name }}-titulo"
    {{ $attributes }}
>
    <div class="absolute inset-0 bg-brand/50" x-show="open" x-transition.opacity x-on:click="open = false"></div>

    <div class="relative w-full max-w-md rounded-card bg-surface p-6 shadow-float" x-show="open" x-transition x-trap.noscroll="open">
        @if ($icon)
            <span @class([
                'mb-4 grid size-12 place-items-center rounded-full',
                'bg-danger-soft text-danger' => $variant === 'danger',
                'bg-success-soft text-success' => $variant === 'success',
                'bg-brand-soft text-brand' => ! in_array($variant, ['danger', 'success'], true),
            ])>
                <x-icon :name="$icon" />
            </span>
        @endif

        <h2 id="modal-{{ $name }}-titulo" class="text-lg font-bold text-ink">{{ $title }}</h2>
        @if ($description)
            <p class="mt-1 text-sm text-muted">{{ $description }}</p>
        @endif

        @if ($slot->isNotEmpty())
            <div class="mt-4">{{ $slot }}</div>
        @endif

        <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <x-button variant="secondary" x-on:click="open = false">{{ $cancelLabel }}</x-button>
            @isset($confirm)
                {{ $confirm }}
            @else
                <x-button :variant="$variant" x-on:click="open = false" :wire:click="$confirmAction">{{ $confirmLabel }}</x-button>
            @endisset
        </div>
    </div>
</div>
