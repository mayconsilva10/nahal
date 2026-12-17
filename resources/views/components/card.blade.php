@props(['href' => null, 'padding' => true])

@php
    $classes = 'block rounded-card bg-surface shadow-card'.($padding ? ' p-4 lg:p-5' : '').($href ? ' transition-shadow hover:shadow-float' : '');
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <div {{ $attributes->class($classes) }}>{{ $slot }}</div>
@endif
