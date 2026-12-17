{{--
    Campo de WhatsApp no formato do país: máscara e exemplo vêm de `config/serviceflow.php` (ver App\Support\Phone).
    - country: país fixo (sem ele, o da organização atual).
    - country-model: propriedade do Livewire com o país escolhido na mesma tela; a máscara e o exemplo acompanham a escolha.
    - international: aceita também o número completo começando com "+" (cliente de outro país).
    Os demais atributos (wire:model, label, hint, required, autocomplete...) vão para o campo de texto.
--}}
@props(['country' => null, 'countryModel' => null, 'international' => false])

@php
    use App\Support\Localization;
    use App\Support\Phone;
    use Illuminate\Support\Js;

    if ($countryModel) {
        $codes = array_keys(Localization::countries());
        $masks = collect($codes)->map(fn (string $code): string => $code.': '.Phone::maskExpression($code))->implode(', ');
        $examples = collect($codes)->mapWithKeys(fn (string $code): array => [$code => Phone::example($code)]);
        $selected = '$wire.'.$countryModel;
        $mask = "({ {$masks} })[{$selected}] ?? '".str_repeat('9', 15)."'";
        $placeholderAttribute = ['x-bind:placeholder' => Js::from($examples).'['.$selected."] ?? ''"];
    } else {
        $mask = Phone::maskExpression($country);
        $placeholderAttribute = ['placeholder' => Phone::example($country)];
    }

    if ($international) {
        $mask = "\$input.startsWith('+') ? '+".str_repeat('9', 15)."' : ({$mask})";
    }
@endphp

<x-input type="tel" icon="phone" inputmode="numeric" {{ $attributes->merge(['x-mask:dynamic' => $mask, ...$placeholderAttribute]) }} />
