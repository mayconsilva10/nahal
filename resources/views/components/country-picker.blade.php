{{-- Escolha do país do negócio: botões grandes com bandeira e nome. Use com wire:model (código do país). --}}
@props(['label' => null, 'error' => null])

@php
    use App\Support\Localization;

    $field = $attributes->wire('model')->value();
    $error ??= $field ? $errors->first($field) : null;
@endphp

<fieldset {{ $attributes->whereDoesntStartWith('wire:model')->class('flex flex-col gap-1.5') }}>
    <legend class="mb-1.5 text-sm font-semibold text-ink">{{ $label ?? __('Em qual país você trabalha?') }}</legend>

    <div class="grid grid-cols-2 gap-3">
        @foreach (Localization::countries() as $code => $country)
            <label wire:key="pais-{{ $code }}" class="flex min-h-14 cursor-pointer items-center gap-3 rounded-card border-2 border-line bg-surface px-4 py-3 font-semibold text-ink transition-colors hover:border-brand has-checked:border-brand has-checked:bg-brand-soft has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-brand">
                <input type="radio" value="{{ $code }}" {{ $attributes->whereStartsWith('wire:model') }} class="sr-only">
                <x-flag :country="$code" class="h-5 w-7.5" />
                <span>{{ __($country['name']) }}</span>
            </label>
        @endforeach
    </div>

    @if ($error)
        <p class="flex items-center gap-1 text-sm text-danger">
            <x-icon name="alert" class="size-4" />
            {{ $error }}
        </p>
    @endif
</fieldset>
