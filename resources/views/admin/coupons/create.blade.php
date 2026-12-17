{{-- Novo cupom no admin (também "Criar parecido", já preenchido a partir de outro cupom, sem o código). Sem JS: os campos
     de porcentagem/valor fixo e de meses aparecem conforme a opção marcada (seletor CSS :has). --}}
@use('App\Enums\CouponDiscountType')
@use('App\Enums\CouponDuration')

@php
    $type = old('tipo', $template?->discount_type->value ?? CouponDiscountType::Percent->value);
    $duration = old('duracao', $template?->duration->value ?? CouponDuration::Once->value);
    $amount = fn (string $currency) => old('valor_'.$currency, isset($template?->amounts_off[$currency]) ? $template->amounts_off[$currency] / 100 : null);
@endphp

<x-layouts::admin :title="$template ? 'Criar parecido' : 'Novo cupom'">
    <a href="{{ route('admin.cupons.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-muted hover:text-ink">
        <x-icon name="chevron-left" class="size-4" /> Cupons
    </a>
    <h1 class="mt-2 text-2xl font-bold text-ink">{{ $template ? 'Criar parecido com '.$template->code : 'Novo cupom' }}</h1>
    <p class="mt-1 text-muted">Depois de salvo, só dá para desativar ou reativar o cupom.</p>

    @if (session('admin_error') || $errors->any())
        <p class="mt-4 rounded-control bg-danger-soft px-4 py-3 font-semibold text-danger" role="alert">{{ session('admin_error') ?? $errors->first() }}</p>
    @endif

    <x-card class="mt-6 max-w-2xl">
        <form method="POST" action="{{ route('admin.cupons.store') }}" class="group/form flex flex-col gap-5">
            @csrf

            <x-input label="Código" name="codigo" :value="old('codigo')" icon="tag" placeholder="AMIGO20" maxlength="40" autocomplete="off" class="font-mono uppercase" hint="Letras e números, sem espaço. O cliente digita este código." required />

            <fieldset>
                <legend class="text-sm font-semibold text-ink">Tipo de desconto</legend>
                <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-2">
                    @foreach (CouponDiscountType::cases() as $option)
                        <label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-control border border-line px-3 has-[:checked]:border-brand has-[:checked]:bg-brand-soft">
                            <input type="radio" name="tipo" id="tipo-{{ $option->value }}" value="{{ $option->value }}" class="size-5 text-brand" @checked($type === $option->value)>
                            <span class="font-semibold text-ink">{{ $option->label() }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="group-has-[#tipo-fixed:checked]/form:hidden">
                <x-input label="Porcentagem de desconto (1 a 100)" name="porcentagem" type="number" min="1" max="100" step="1" :value="old('porcentagem', $template?->percent_off ?? 20)" />
            </div>

            <fieldset class="hidden group-has-[#tipo-fixed:checked]/form:block">
                <legend class="text-sm font-semibold text-ink">Desconto em cada moeda</legend>
                <div class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-3">
                    @foreach ($currencies as $currency)
                        <x-input :label="$currency" :name="'valor_'.$currency" type="number" min="0.01" step="0.01" :value="$amount($currency)" />
                    @endforeach
                </div>
            </fieldset>

            <fieldset>
                <legend class="text-sm font-semibold text-ink">Por quanto tempo o desconto vale</legend>
                <div class="mt-2 grid grid-cols-1 gap-2 sm:grid-cols-3">
                    @foreach (CouponDuration::cases() as $option)
                        <label class="flex min-h-11 cursor-pointer items-center gap-2 rounded-control border border-line px-3 has-[:checked]:border-brand has-[:checked]:bg-brand-soft">
                            <input type="radio" name="duracao" id="duracao-{{ $option->value }}" value="{{ $option->value }}" class="size-5 text-brand" @checked($duration === $option->value)>
                            <span class="font-semibold text-ink">{{ $option->label() }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="hidden group-has-[#duracao-repeating:checked]/form:block">
                <x-input label="Quantos meses?" name="meses" type="number" min="1" :max="$maxMonths" step="1" :value="old('meses', $template?->duration_in_months ?? 3)" />
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <x-input label="Limite de usos (opcional)" name="limite" type="number" min="1" step="1" :value="old('limite', $template?->max_redemptions)" hint="Vazio = sem limite." />
                <x-input label="Válido até (opcional)" name="validade" type="date" :min="now('America/Sao_Paulo')->toDateString()" :value="old('validade')" hint="Vazio = sem data para acabar." />
            </div>

            <x-textarea label="Observação interna (opcional)" name="observacao" maxlength="500" placeholder="Ex.: parceria com a loja do João">{{ old('observacao', $template?->notes) }}</x-textarea>

            <x-button type="submit" icon="check" block>Criar cupom</x-button>
        </form>
    </x-card>
</x-layouts::admin>
