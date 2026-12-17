{{-- Primeira dobra: o que é, para quem é e os botões principais. À direita, a conversa de WhatsApp que alterna entre
     tipos de negócio (Alpine "landingSegments"); sem JavaScript ou com movimento reduzido fica parada e completa. --}}
@php
    $segments = [
        [
            'label' => __('Ar-condicionado'),
            'icon' => 'snowflake',
            'business' => __('Clima Frio Refrigeração'),
            'contact' => 'Juliana',
            'time' => '21:47',
            'messages' => [
                ['client', __('Oi! Vocês limpam ar-condicionado?')],
                ['assistant', __('Olá! Limpamos sim. Já te mando o orçamento. Qual dia fica bom para você?')],
                ['client', __('Pode ser sábado de manhã?')],
                ['assistant', __('Combinado! Sábado às 9h está marcado.')],
            ],
            'event' => ['calendar', __('Serviço marcado na agenda')],
        ],
        [
            'label' => __('Eletricista'),
            'icon' => 'bolt',
            'business' => __('Silva Elétrica'),
            'contact' => 'Marcos',
            'time' => '23:14',
            'messages' => [
                ['client', __('Boa noite! O disjuntor aqui de casa fica desarmando. Vocês atendem amanhã?')],
                ['assistant', __('Boa noite, Marcos! Atendemos sim. Amanhã às 8h tem horário livre. Posso marcar?')],
                ['client', __('Pode marcar, por favor.')],
                ['assistant', __('Marcado! Amanhã às 8h o eletricista vai até você.')],
            ],
            'event' => ['calendar', __('Serviço marcado na agenda')],
        ],
        [
            'label' => __('Encanador'),
            'icon' => 'wrench',
            'business' => __('Hidro Fix Encanamentos'),
            'contact' => 'Carla',
            'time' => '14:02',
            'messages' => [
                ['client', __('Oi, a pia da cozinha está vazando. Quanto fica o conserto?')],
                ['assistant', __('Oi, Carla! O valor depende de uma avaliação no local. Posso marcar uma visita amanhã às 14h?')],
                ['client', __('Pode sim, obrigada!')],
                ['assistant', __('Visita marcada! Até amanhã.')],
            ],
            'event' => ['calendar', __('Visita marcada na agenda')],
        ],
        [
            'label' => __('Diarista'),
            'icon' => 'home',
            'business' => __('Casa Limpa'),
            'contact' => 'Fernanda',
            'time' => '08:31',
            'messages' => [
                ['client', __('Olá! Quanto custa uma faxina num apartamento de 2 quartos?')],
                ['assistant', __('Olá, Fernanda! Acabei de enviar o orçamento da faxina completa aqui na conversa.')],
                ['client', __('Recebi! Tem horário na sexta?')],
                ['assistant', __('Tem sim! Sexta às 8h está reservado para você.')],
            ],
            'event' => ['document', __('Orçamento enviado')],
        ],
        [
            'label' => __('Informática'),
            'icon' => 'computer-desktop',
            'business' => __('TecNet Informática'),
            'contact' => 'Ricardo',
            'time' => '10:05',
            'messages' => [
                ['client', __('Meu notebook não liga mais. Vocês consertam?')],
                ['assistant', __('Oi, Ricardo! Consertamos sim. Podemos buscar na sua casa amanhã às 10h. Fica bom?')],
                ['client', __('Fica ótimo!')],
                ['assistant', __('Combinado! Amanhã às 10h passamos aí.')],
            ],
            'event' => ['calendar', __('Serviço marcado na agenda')],
        ],
        [
            'label' => __('Chaveiro'),
            'icon' => 'key',
            'business' => __('Chaves Express'),
            'contact' => 'Paula',
            'time' => '19:40',
            'messages' => [
                ['client', __('Fiquei trancada para fora de casa! Vocês vêm agora?')],
                ['assistant', __('Calma, Paula! Já avisei o chaveiro e ele vai te ligar em instantes.')],
            ],
            'event' => ['bell', __('Urgente: o assistente chamou você')],
        ],
        [
            'label' => __('Advogado'),
            'icon' => 'briefcase',
            'business' => __('Souza Advocacia'),
            'contact' => 'Roberto',
            'time' => '18:22',
            'messages' => [
                ['client', __('Boa tarde! Fui demitido e não recebi meus direitos. Vocês atendem esse caso?')],
                ['assistant', __('Boa tarde, Roberto! Atendemos sim. A doutora pode conversar com você na quinta às 15h. Posso marcar?')],
                ['client', __('Pode marcar, obrigado!')],
                ['assistant', __('Consulta marcada! Quinta às 15h. Traga sua carteira de trabalho.')],
            ],
            'event' => ['calendar', __('Consulta marcada na agenda')],
        ],
    ];

    $roles = array_map(fn (array $segment): array => array_column($segment['messages'], 0), $segments);

    $trades = [
        __('Técnicos de ar-condicionado'),
        __('Eletricistas'),
        __('Encanadores'),
        __('Diaristas'),
        __('Chaveiros'),
        __('Técnicos de informática'),
        __('Advogados'),
        __('Pintores'),
        __('Jardineiros'),
    ];

    $guarantees = [
        __('Sem cartão de crédito'),
        __('Usa o seu número de WhatsApp'),
        __('Cancele quando quiser'),
    ];
@endphp

<section aria-labelledby="titulo-principal" class="overflow-hidden">
    <div class="mx-auto grid w-full max-w-6xl grid-cols-1 items-start gap-12 px-4 pt-12 pb-16 lg:grid-cols-[1.1fr_1fr] lg:gap-16 lg:px-8 lg:pt-12 lg:pb-20">
        <div class="hero-in flex flex-col items-center gap-6 text-center lg:items-start lg:pt-6 lg:text-left">
            <p class="inline-flex items-center gap-2 rounded-full border border-line bg-surface px-3 py-1 text-sm font-medium text-muted shadow-card">
                <span class="grid size-5 place-items-center rounded-full bg-success text-white"><x-icon name="whatsapp" class="size-3" /></span>
                {{ __('Assistente de WhatsApp com inteligência artificial') }}
            </p>
            <h1 id="titulo-principal" class="text-4xl leading-[1.08] font-bold tracking-tight text-ink text-balance sm:text-5xl xl:text-[3.5rem]">{{ __('Seu WhatsApp atendendo clientes sozinho.') }}</h1>
            <p class="max-w-xl text-lg text-muted text-pretty lg:text-xl">{{ __('O assistente responde seus clientes na hora, faz o orçamento e marca o serviço na sua agenda. Tudo no seu WhatsApp, enquanto você trabalha.') }}</p>

            <div class="flex w-full flex-col items-center gap-3 sm:w-auto sm:flex-row lg:items-start">
                <x-button :href="route('cadastro')" size="lg" icon-right="arrow-right" class="w-full sm:w-auto">{{ $trialLabel }}</x-button>
                <x-button href="#como-funciona" variant="secondary" size="lg" class="w-full sm:w-auto">{{ __('Ver como funciona') }}</x-button>
            </div>

            <ul class="flex flex-wrap justify-center gap-x-5 gap-y-2 text-sm text-muted lg:justify-start">
                @foreach ($guarantees as $guarantee)
                    <li class="flex items-center gap-1.5">
                        <x-icon name="check" class="size-4 text-success" />
                        {{ $guarantee }}
                    </li>
                @endforeach
            </ul>

            @if ($salesWhatsappUrl)
                <a href="{{ $salesWhatsappUrl }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-success underline-offset-4 hover:underline">
                    <x-icon name="whatsapp" class="size-5" />
                    {{ __('Prefere conversar antes? Fale com a gente no WhatsApp') }}
                </a>
            @endif
        </div>

        {{-- Conversa de exemplo que alterna entre tipos de negócio --}}
        <div class="hero-in-late mx-auto flex w-full max-w-sm flex-col gap-4" x-data="landingSegments(@js($roles))" @pointerenter="$event.pointerType === 'mouse' && hover(true)" @pointerleave="hover(false)" @focusin="$event.target.matches(':focus-visible') && hover(true)" @focusout="hover(false)">
            <div class="overflow-hidden rounded-3xl border border-line bg-surface shadow-float" role="img" aria-label="{{ __('Exemplo de conversa do assistente no WhatsApp') }}">
                <div class="grid">
                    @foreach ($segments as $index => $segment)
                        <div
                            class="flex flex-col [grid-area:1/1]"
                            x-show="current === {{ $index }}"
                            x-transition:enter="transition-opacity duration-500 ease-out"
                            x-transition:enter-start="opacity-0"
                            x-transition:leave="transition-opacity duration-300 ease-in"
                            x-transition:leave-end="opacity-0"
                            @if ($index > 0) x-cloak @endif
                            data-segment="{{ $index }}"
                        >
                            <div class="flex items-center gap-3 bg-brand px-4 py-3 text-white">
                                <span class="grid size-10 shrink-0 place-items-center rounded-full bg-white/15 text-sm font-semibold">{{ mb_substr($segment['contact'], 0, 1) }}</span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-semibold">{{ $segment['contact'] }}</span>
                                    <span class="block truncate text-xs text-white/70">{{ $segment['business'] }}</span>
                                </span>
                                <span class="flex shrink-0 items-center gap-1 rounded-full bg-success px-2 py-1 text-[0.6875rem] font-semibold">
                                    <x-icon name="sparkles" class="size-3.5" />
                                    {{ __('Assistente ativo') }}
                                </span>
                            </div>

                            <div class="chat-wallpaper flex min-h-[26rem] flex-col gap-2.5 px-3 py-4 text-sm" aria-hidden="true">
                                <span class="mx-auto rounded-md bg-surface/90 px-2 py-0.5 text-[0.6875rem] font-medium text-muted shadow-card">{{ __('Hoje') }}</span>
                                @foreach ($segment['messages'] as $position => [$role, $text])
                                    <p
                                        x-show="current !== {{ $index }} || shown > {{ $position }}"
                                        @if ($index > 0) x-cloak @endif
                                        @class([
                                            'chat-bubble-in max-w-[82%] rounded-xl px-3 pt-1.5 pb-1 text-ink shadow-card',
                                            'rounded-tl-sm bg-surface' => $role === 'client',
                                            'ml-auto rounded-tr-sm bg-[#dff3e8]' => $role === 'assistant',
                                        ])
                                    >
                                        {{ $text }}
                                        <span class="mt-0.5 flex items-center justify-end gap-1 text-[0.6875rem] text-muted">
                                            {{ $segment['time'] }}
                                            @if ($role === 'assistant')
                                                <svg class="size-3.5 text-info" viewBox="0 0 16 11" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m1 6 3 3 6-7.5M7 8.5l.5.5 6-7.5" /></svg>
                                            @endif
                                        </span>
                                    </p>
                                @endforeach
                                <p x-show="current === {{ $index }} && typing" x-cloak class="chat-bubble-in ml-auto flex w-fit items-center gap-1 rounded-xl rounded-tr-sm bg-[#dff3e8] px-3 py-3 shadow-card">
                                    <span class="typing-dot size-2 rounded-full bg-success"></span>
                                    <span class="typing-dot size-2 rounded-full bg-success"></span>
                                    <span class="typing-dot size-2 rounded-full bg-success"></span>
                                </p>
                                <span
                                    x-show="current !== {{ $index }} || shown > {{ count($segment['messages']) }}"
                                    @if ($index > 0) x-cloak @endif
                                    class="chat-bubble-in mx-auto mt-1 flex w-fit items-center gap-2 rounded-full bg-surface px-3 py-1.5 text-xs font-semibold text-brand shadow-card"
                                >
                                    <x-icon :name="$segment['event'][0]" class="size-4 text-success" />
                                    {{ $segment['event'][1] }}
                                </span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div role="group" aria-label="{{ __('Escolha um tipo de negócio') }}" class="-mx-4 flex snap-x gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none] sm:mx-0 sm:flex-wrap sm:justify-center sm:overflow-visible sm:px-0">
                @foreach ($segments as $index => $segment)
                    <button
                        type="button"
                        @click="select({{ $index }})"
                        :aria-pressed="(current === {{ $index }}).toString()"
                        aria-pressed="{{ $index === 0 ? 'true' : 'false' }}"
                        class="segment-chip flex min-h-9 shrink-0 snap-start items-center gap-1.5 rounded-full border px-3 text-[0.8125rem] font-medium transition-colors"
                        :class="current === {{ $index }} ? 'border-brand bg-brand text-white' : 'border-line bg-surface text-muted hover:text-ink'"
                    >
                        <x-icon :name="$segment['icon']" class="size-4" />
                        {{ $segment['label'] }}
                    </button>
                @endforeach
            </div>

            <button type="button" x-show="!reduced" x-cloak @click="toggle()" class="mx-auto inline-flex min-h-9 items-center gap-1.5 rounded-full px-3 text-xs font-medium text-muted transition-colors hover:text-ink">
                <x-icon name="pause" class="size-4" x-show="!stopped" />
                <x-icon name="play" class="size-4" x-show="stopped" x-cloak />
                <span x-text="stopped ? @js(__('Continuar demonstração')) : @js(__('Pausar demonstração'))">{{ __('Pausar demonstração') }}</span>
            </button>
        </div>
    </div>

    {{-- Para quem é --}}
    <div class="border-y border-line bg-surface">
        <div class="mx-auto flex w-full max-w-6xl flex-col items-center gap-3 px-4 py-6 lg:flex-row lg:gap-6 lg:px-8">
            <p class="shrink-0 text-sm font-semibold text-ink">{{ __('Feito para quem presta serviço') }}</p>
            <ul class="flex flex-wrap justify-center gap-x-4 gap-y-1.5 text-sm text-muted lg:justify-start">
                @foreach ($trades as $trade)
                    <li>{{ $trade }}</li>
                @endforeach
            </ul>
        </div>
    </div>
</section>
