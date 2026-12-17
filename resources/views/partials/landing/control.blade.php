{{-- Você no controle: os modos reais do assistente (Mais › Assistente) e as garantias de como ele trabalha. --}}
@php
    $modes = [
        ['icon' => 'eye', 'title' => __('Você revisa antes'), 'text' => __('Ele escreve a resposta e você confere antes de mandar. Bom para começar.'), 'badge' => null],
        ['icon' => 'sparkles', 'title' => __('Ele responde sozinho'), 'text' => __('Responde na hora o que já sabe. O que for especial, ele passa para você.'), 'badge' => __('Recomendado')],
    ];

    $assurances = [
        __('Nunca inventa preço: usa só o que você ensinou'),
        __('Desconto e reclamação sempre passam por você'),
        __('Você pode responder qualquer conversa quando quiser'),
        __('Funciona no celular, sem instalar nada'),
    ];
@endphp

<section aria-labelledby="controle" class="bg-brand py-20 text-white lg:py-28">
    <div class="mx-auto grid w-full max-w-6xl items-center gap-12 px-4 lg:grid-cols-2 lg:gap-16 lg:px-8">
        <div class="flex flex-col gap-6">
            <p class="text-sm font-semibold text-[#7fd4a8]">{{ __('Você no controle') }}</p>
            <h2 id="controle" class="text-3xl font-bold tracking-tight text-balance lg:text-4xl">{{ __('O assistente trabalha do seu jeito') }}</h2>
            <p class="text-lg text-white/70 text-pretty">{{ __('Você escolhe quanto ele faz sozinho. E pode mudar quando quiser.') }}</p>
            <ul class="flex flex-col gap-3">
                @foreach ($assurances as $assurance)
                    <li class="flex items-start gap-3 text-base">
                        <x-icon name="check-circle" class="mt-0.5 size-5 text-[#7fd4a8]" />
                        {{ $assurance }}
                    </li>
                @endforeach
            </ul>
        </div>

        <ul class="flex flex-col gap-4">
            @foreach ($modes as $index => $mode)
                <li x-data="landingReveal" style="transition-delay: {{ $index * 120 }}ms" class="flex items-start gap-4 rounded-card border border-white/10 bg-white/5 p-6">
                    <span class="grid size-11 shrink-0 place-items-center rounded-control bg-white text-brand">
                        <x-icon :name="$mode['icon']" class="size-5" />
                    </span>
                    <span class="flex flex-col gap-1">
                        <span class="flex flex-wrap items-center gap-2 text-lg font-semibold">
                            {{ $mode['title'] }}
                            @if ($mode['badge'])
                                <span class="rounded-full bg-success px-2 py-0.5 text-xs font-semibold">{{ $mode['badge'] }}</span>
                            @endif
                        </span>
                        <span class="text-sm text-white/70">{{ $mode['text'] }}</span>
                    </span>
                </li>
            @endforeach
        </ul>
    </div>
</section>
