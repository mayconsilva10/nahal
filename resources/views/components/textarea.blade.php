@props(['label' => null, 'name' => null, 'id' => null, 'hint' => null, 'required' => false, 'error' => null, 'rows' => 3])

@php
    $field = $name ?? $attributes->wire('model')->value();
    $id ??= $field ? 'campo-'.str_replace(['.', '_'], '-', $field) : null;
    $error ??= $field ? $errors->first($field) : null;
    $describedBy = $error ? $id.'-error' : ($hint ? $id.'-hint' : null);
@endphp

<x-field :label="$label" :for="$id" :required="$required" :hint="$hint" :error="$error">
    <textarea
        id="{{ $id }}"
        rows="{{ $rows }}"
        @if ($name) name="{{ $name }}" @endif
        @if ($required) required @endif
        @if ($error) aria-invalid="true" @endif
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->class([
            'block w-full rounded-control border bg-surface px-3.5 py-2.5 text-base text-ink placeholder:text-muted/80',
            'focus:border-brand focus:ring-2 focus:ring-brand/15 focus:outline-none',
            'border-danger' => $error,
            'border-line' => ! $error,
        ]) }}
    >{{ $slot }}</textarea>
</x-field>
