{{-- Preço com teste grátis, na moeda da página (espanhol: escolha do país). --}}
@php
    $firstCountry = array_key_first($prices);

    $included = [
        __('Assistente no WhatsApp'),
        __('Orçamentos'),
        __('Agenda'),
        __('Ordens de serviço'),
        __('Financeiro e relatórios'),
        __('Até :limit conversas por mês', ['limit' => $conversationLimit]),
    ];
@endphp

<section id="preco" aria-labelledby="preco-titulo" class="scroll-mt-16 py-20 lg:py-28" x-data="{ country: @js($firstCountry) }">
    <div class="mx-auto w-full max-w-6xl px-4 lg:px-8">
        @include('partials.landing.heading', [
            'id' => 'preco-titulo',
            'eyebrow' => __('Preço'),
            'heading' => __('Um plano só, com tudo incluso'),
            'lead' => __('Teste tudo de graça. Se gostar, continue pelo preço abaixo.'),
        ])

        <div class="mx-auto mt-12 max-w-md rounded-3xl border border-line bg-surface p-6 shadow-float lg:p-8" x-data="landingReveal">
            @if (count($prices) > 1)
                <fieldset>
                    <legend class="text-sm font-semibold text-ink">{{ __('Onde você trabalha?') }}</legend>
                    <div class="mt-2 grid grid-cols-3 gap-1 rounded-full bg-background p-1">
                        @foreach ($prices as $code => $country)
                            <label class="relative">
                                <input type="radio" name="pais" value="{{ $code }}" x-model="country" class="peer sr-only" @checked($code === $firstCountry)>
                                <span class="flex min-h-11 cursor-pointer items-center justify-center rounded-full px-2 text-sm font-semibold text-muted transition peer-checked:bg-brand peer-checked:text-white peer-focus-visible:ring-2 peer-focus-visible:ring-brand">{{ $country['name'] }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endif

            <div class="mt-6 text-center">
                @foreach ($prices as $code => $country)
                    <p data-price="{{ $code }}" x-show="country === @js($code)" @if ($code !== $firstCountry) x-cloak @endif>
                        <span class="text-5xl font-bold tracking-tight text-ink">{{ $country['price'] }}</span>
                        <span class="text-lg text-muted">{{ __('/mês') }}</span>
                    </p>
                @endforeach
                <p class="mt-2 text-base font-semibold text-success">{{ __(':days dias grátis. Sem cartão.', ['days' => $trialDays]) }}</p>
            </div>

            <ul class="mt-6 flex flex-col gap-3 border-t border-line pt-6">
                @foreach ($included as $item)
                    <li class="flex items-center gap-3 text-base text-ink">
                        <x-icon name="check-circle" class="size-6 text-success" />
                        {{ $item }}
                    </li>
                @endforeach
            </ul>

            <x-button :href="route('cadastro')" size="lg" block class="mt-6">{{ $trialLabel }}</x-button>
            <p class="mt-3 text-center text-sm text-muted">{{ __('Comece hoje. Cancele quando quiser.') }}</p>
        </div>
    </div>
</section>
