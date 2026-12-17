{{--
    Botão de filtro (funil) ao lado da busca: abre uma lista com as opções e a quantidade de cada uma.
    Quando um filtro diferente do primeiro (o "Todos") está escolhido, o botão fica escuro e mostra o nome do filtro.
    Uso: <x-filter-menu label="Filtrar clientes" :options="['todos' => 'Todos', ...]" :counts="[...]" :selected="$filter" action="setFilter" />
--}}
@props(['label', 'options', 'selected', 'counts' => [], 'action' => 'setFilter'])

@php
    $options = array_map(fn (string $option): string => __($option), $options);
    $defaultKey = array_key_first($options);
    $isFiltering = $selected !== $defaultKey;
    $menuId = 'filtro-'.\Illuminate\Support\Str::slug($label);
@endphp

<div x-data="{ open: false }" x-on:keydown.escape.window="open = false" {{ $attributes->class('relative shrink-0') }}>
    <button
        type="button"
        x-on:click="open = ! open"
        x-bind:aria-expanded="open"
        aria-controls="{{ $menuId }}"
        aria-haspopup="true"
        aria-label="{{ $label }}{{ $isFiltering ? ': '.$options[$selected] : '' }}"
        @class([
            'inline-flex min-h-11 items-center gap-2 rounded-control border font-semibold transition-colors',
            'border-brand bg-brand px-3 text-sm text-white shadow-card hover:bg-brand-hover' => $isFiltering,
            'w-11 justify-center border-line bg-surface text-ink hover:bg-brand-soft' => ! $isFiltering,
        ])
    >
        <x-icon name="funnel" class="size-5" />
        @if ($isFiltering)
            <span class="max-w-32 truncate sm:max-w-48">{{ $options[$selected] }}</span>
        @endif
    </button>

    <div
        id="{{ $menuId }}"
        x-show="open"
        x-cloak
        x-transition.origin.top.right
        x-on:click.outside="open = false"
        class="absolute top-full right-0 z-30 mt-2 w-64 max-w-[calc(100vw-2rem)] rounded-card border border-line bg-surface p-1.5 shadow-float"
        role="menu"
        aria-label="{{ $label }}"
    >
        @foreach ($options as $key => $optionLabel)
            <button
                type="button"
                role="menuitemradio"
                aria-checked="{{ $selected === $key ? 'true' : 'false' }}"
                wire:key="{{ $menuId }}-{{ $key }}"
                wire:click="{{ $action }}('{{ $key }}')"
                x-on:click="open = false"
                @class([
                    'flex min-h-11 w-full items-center gap-3 rounded-control px-3 text-left text-sm transition-colors',
                    'bg-brand-soft font-semibold text-ink' => $selected === $key,
                    'text-ink hover:bg-background' => $selected !== $key,
                ])
            >
                <span class="grid size-5 place-items-center">
                    @if ($selected === $key)
                        <x-icon name="check" class="size-5 text-brand" />
                    @endif
                </span>
                <span class="flex-1">{{ $optionLabel }}</span>
                @if (array_key_exists($key, $counts))
                    <span class="rounded-full bg-background px-2 py-0.5 text-xs font-bold text-muted">{{ $counts[$key] }}</span>
                @endif
            </button>
        @endforeach
    </div>
</div>
