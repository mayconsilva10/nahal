@props(['name'])

@php
    $hasSize = str_contains((string) $attributes->get('class'), 'size-');
@endphp

<svg {{ $attributes->class(['size-6' => ! $hasSize, 'shrink-0']) }} xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" focusable="false" data-icon="{{ $name }}">
    @foreach (\App\Support\Icons::paths($name) as $path)
        <path stroke-linecap="round" stroke-linejoin="round" d="{{ $path }}" />
    @endforeach
</svg>
