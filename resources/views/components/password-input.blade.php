{{-- Campo de senha com botão para mostrar/ocultar o que foi digitado. --}}
@props(['label' => __('Senha'), 'name' => null, 'id' => null, 'hint' => null, 'required' => false, 'error' => null])

@php
    $field = $name ?? $attributes->wire('model')->value();
    $id ??= $field ? 'campo-'.str_replace(['.', '_'], '-', $field) : null;
    $error ??= $field ? $errors->first($field) : null;
    $describedBy = $error ? $id.'-error' : ($hint ? $id.'-hint' : null);
@endphp

<x-field :label="$label" :for="$id" :required="$required" :hint="$hint" :error="$error">
    <div class="relative" x-data="{ visible: false }">
        <x-icon name="lock" class="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-muted" />
        <input
            id="{{ $id }}"
            type="password"
            x-bind:type="visible ? 'text' : 'password'"
            @if ($name) name="{{ $name }}" @endif
            @if ($required) required @endif
            @if ($error) aria-invalid="true" @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->class([
                'block min-h-11 w-full rounded-control border bg-surface pr-12 pl-10 text-base text-ink placeholder:text-muted/80',
                'focus:border-brand focus:ring-2 focus:ring-brand/15 focus:outline-none',
                'border-danger' => $error,
                'border-line' => ! $error,
            ]) }}
        >
        <button
            type="button"
            class="absolute top-1/2 right-0.5 grid size-11 -translate-y-1/2 place-items-center rounded-control text-muted hover:text-brand"
            @click="visible = ! visible"
            x-bind:aria-label="visible ? @js(__('Ocultar senha')) : @js(__('Mostrar senha'))"
            x-bind:aria-pressed="visible.toString()"
            aria-label="{{ __('Mostrar senha') }}"
        >
            <x-icon name="eye" class="size-5" x-show="! visible" />
            <x-icon name="eye-slash" class="size-5" x-show="visible" x-cloak />
        </button>
    </div>
</x-field>
