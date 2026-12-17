@props(['showName' => true, 'inverted' => false])

<span {{ $attributes->class('inline-flex items-center gap-2') }}>
    <svg class="size-8 shrink-0" viewBox="0 0 32 32" aria-hidden="true" focusable="false">
        <rect width="32" height="32" rx="9" @class(['fill-white' => $inverted, 'fill-brand' => ! $inverted]) />
        <path d="M18.5 5 8 18h7l-2 9 11-14h-7.5l2-8Z" @class(['fill-brand' => $inverted, 'fill-white' => ! $inverted]) />
    </svg>
    @if ($showName)
        <span @class(['text-lg font-bold tracking-tight', 'text-white' => $inverted, 'text-brand' => ! $inverted])>ServiceFlow</span>
    @else
        <span class="sr-only">ServiceFlow</span>
    @endif
</span>
