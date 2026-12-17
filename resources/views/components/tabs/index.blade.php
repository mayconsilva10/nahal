@props(['label' => null])

<div {{ $attributes->class('-mx-1 flex gap-2 overflow-x-auto px-1 pb-1') }} role="tablist" @if ($label) aria-label="{{ $label }}" @endif>
    {{ $slot }}
</div>
