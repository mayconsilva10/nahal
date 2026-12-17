{{-- Envoltório de campo de formulário: rótulo, dica e mensagem de erro. --}}
@props(['label' => null, 'for' => null, 'required' => false, 'hint' => null, 'error' => null])

<div {{ $attributes->class('flex flex-col gap-1.5') }}>
    @if ($label)
        <label for="{{ $for }}" class="text-sm font-semibold text-ink">
            {{ $label }}
            @if ($required)<span class="text-danger" aria-hidden="true">*</span>@endif
        </label>
    @endif

    {{ $slot }}

    @if ($error)
        <p id="{{ $for }}-error" class="flex items-center gap-1 text-sm text-danger">
            <x-icon name="alert" class="size-4" />
            {{ $error }}
        </p>
    @elseif ($hint)
        <p id="{{ $for }}-hint" class="text-sm text-muted">{{ $hint }}</p>
    @endif
</div>
