{{-- Botão de microfone. Estados: idle (pronto), recording (gravando), processing (processando). --}}
@props(['state' => 'idle', 'label' => null])

@php
    $labels = [
        'idle' => __('Toque para falar'),
        'recording' => __('Ouvindo... toque para parar'),
        'processing' => __('Entendendo o que você disse...'),
    ];
    $label ??= $labels[$state] ?? $labels['idle'];
@endphp

<div class="flex flex-col items-center gap-3" data-mic-state="{{ $state }}">
    <div class="flex h-10 items-center gap-1" aria-hidden="true">
        @foreach ([0.5, 0.8, 1, 0.7, 0.9, 0.6, 1, 0.8, 0.5] as $index => $height)
            <span
                @class(['w-1 rounded-full', 'bg-success animate-wave' => $state === 'recording', 'bg-line' => $state !== 'recording'])
                style="height: {{ $height * 100 }}%; animation-delay: {{ $index * 90 }}ms"
            ></span>
        @endforeach
    </div>

    <button
        type="button"
        aria-label="{{ $label }}"
        aria-pressed="{{ $state === 'recording' ? 'true' : 'false' }}"
        @disabled($state === 'processing')
        {{ $attributes->class([
            'relative grid size-20 place-items-center rounded-full text-white shadow-float transition-colors',
            'bg-brand hover:bg-brand-hover' => $state === 'idle',
            'bg-danger' => $state === 'recording',
            'cursor-wait bg-brand/70' => $state === 'processing',
        ]) }}
    >
        @if ($state === 'recording')
            <span class="absolute inset-0 animate-pulse-ring rounded-full bg-danger"></span>
        @endif

        @if ($state === 'processing')
            <svg class="size-8 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity="0.3" stroke-width="2.5" />
                <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" />
            </svg>
        @else
            <x-icon :name="$state === 'recording' ? 'stop' : 'microphone'" class="relative size-9" />
        @endif
    </button>

    <p class="text-sm font-medium text-ink" aria-live="polite">{{ $label }}</p>
</div>
