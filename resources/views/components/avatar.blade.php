{{-- Avatar redondo: foto (ex.: a do Google/Facebook) quando houver; senão, as iniciais do nome. --}}
@props(['name', 'size' => 'md', 'src' => null])

@php
    $palette = ['bg-info-soft text-info', 'bg-success-soft text-success', 'bg-warning-soft text-warning-strong', 'bg-brand-soft text-brand', 'bg-danger-soft text-danger'];
    $colors = $palette[crc32($name) % count($palette)];
    $sizes = ['sm' => 'size-9 text-xs', 'md' => 'size-11 text-sm', 'lg' => 'size-14 text-base'];
@endphp

@if (filled($src))
    <img
        src="{{ $src }}"
        alt=""
        loading="lazy"
        referrerpolicy="no-referrer"
        {{ $attributes->class(['shrink-0 rounded-full bg-line object-cover', $sizes[$size] ?? $sizes['md']]) }}
    >
@else
    <span {{ $attributes->class(['grid shrink-0 place-items-center rounded-full font-bold', $colors, $sizes[$size] ?? $sizes['md']]) }} aria-hidden="true">
        {{ \App\Support\Formatter::initials($name) }}
    </span>
@endif
