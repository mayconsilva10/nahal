@props(['label' => null, 'name' => null, 'id' => null, 'hint' => null, 'icon' => null, 'required' => false, 'error' => null])

@php
    $field = $name ?? $attributes->wire('model')->value();
    $id ??= $field ? 'campo-'.str_replace(['.', '_'], '-', $field) : null;
    $error ??= $field ? $errors->first($field) : null;
    $describedBy = $error ? $id.'-error' : ($hint ? $id.'-hint' : null);
@endphp

<x-field :label="$label" :for="$id" :required="$required" :hint="$hint" :error="$error">
    <div class="relative">
        @if ($icon)
            <x-icon :name="$icon" class="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-muted" />
        @endif
        <input
            id="{{ $id }}"
            @if ($name) name="{{ $name }}" @endif
            @if ($required) required @endif
            @if ($error) aria-invalid="true" @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->merge(['type' => 'text'])->class([
                'block min-h-11 w-full rounded-control border bg-surface px-3.5 text-base text-ink placeholder:text-muted/80',
                'focus:border-brand focus:ring-2 focus:ring-brand/15 focus:outline-none',
                'pl-10' => $icon,
                'border-danger' => $error,
                'border-line' => ! $error,
            ]) }}
        >
    </div>
</x-field>
