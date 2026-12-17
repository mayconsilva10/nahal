{{-- Landing page pública (/ em português e /es em espanhol): frase forte, conversa de exemplo, benefícios,
     como funciona, preço com teste grátis e botão final. Animações (Etapa 23) em resources/js/landing.js e no fim de
     resources/css/app.css: só CSS e Alpine, respeitando prefers-reduced-motion. --}}
@php
    $htmlLang = str_replace('_', '-', $locale);
    $title = __('Assistente de WhatsApp para prestadores de serviço');
    $description = __('O assistente responde seus clientes no WhatsApp, faz orçamentos e marca na agenda. Teste grátis por :days dias, sem cartão.', ['days' => $trialDays]);
    $ogLocales = ['pt_BR' => 'pt_BR', 'es' => 'es_ES'];
    $firstCountry = array_key_first($prices);

    $benefits = [
        ['icon' => 'chat', 'title' => __('Responde na hora'), 'text' => __('Seus clientes recebem resposta até de madrugada.')],
        ['icon' => 'document', 'title' => __('Orçamento em segundos'), 'text' => __('O assistente monta o orçamento e envia pelo WhatsApp.')],
        ['icon' => 'calendar', 'title' => __('Agenda e dinheiro em ordem'), 'text' => __('Serviços marcados e pagamentos anotados num lugar só.')],
    ];

    $steps = [
        ['title' => __('Crie sua conta'), 'text' => __('Leva menos de 2 minutos.')],
        ['title' => __('Conecte seu WhatsApp'), 'text' => __('Use o número que seus clientes já conhecem.')],
        ['title' => __('Ensine seu assistente'), 'text' => __('Conte o que você faz e quanto cobra. Pronto!')],
    ];

    $chat = [
        __('Oi! Vocês limpam ar-condicionado?'),
        __('Olá! Limpamos sim. Já te mando o orçamento. Qual dia fica bom para você?'),
        __('Pode ser sábado de manhã?'),
        __('Combinado! Sábado às 9h está marcado.'),
    ];

    $included = [
        __('Assistente no WhatsApp'),
        __('Orçamentos'),
        __('Agenda'),
        __('Financeiro'),
        __('Até :limit conversas por mês', ['limit' => $conversationLimit]),
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ $htmlLang }}">
<head>
    @include('partials.head', ['title' => $title, 'description' => $description])

    <link rel="canonical" href="{{ $alternates[$locale] }}">
    @foreach ($alternates as $alternateLocale => $alternateUrl)
        <link rel="alternate" hreflang="{{ str_replace('_', '-', $alternateLocale) }}" href="{{ $alternateUrl }}">
    @endforeach
    <link rel="alternate" hreflang="x-default" href="{{ $alternates['pt_BR'] }}">

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="ServiceFlow">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ $alternates[$locale] }}">
    <meta property="og:image" content="{{ asset('icons/icon-512.png') }}">
    <meta property="og:locale" content="{{ $ogLocales[$locale] ?? $locale }}">
    @foreach ($ogLocales as $ogLocale => $ogValue)
        @if ($ogLocale !== $locale)
            <meta property="og:locale:alternate" content="{{ $ogValue }}">
        @endif
    @endforeach
    <meta name="twitter:card" content="summary">
</head>
<body class="min-h-dvh">
    <div class="mx-auto flex min-h-dvh w-full max-w-6xl flex-col px-4 pt-4 pb-[calc(1.5rem+env(safe-area-inset-bottom))] lg:px-8 lg:pt-6">
        {{-- Topo: logo e "Entrar" --}}
        <header class="flex items-center justify-between gap-3">
            <a href="{{ $alternates[$locale] }}" aria-label="{{ __('Ir para o início') }}">
                <x-logo />
            </a>
            <x-button :href="route('entrar')" variant="ghost">{{ __('Entrar') }}</x-button>
        </header>

        <main id="conteudo" class="flex flex-col gap-16 py-10 lg:gap-24 lg:py-16">
            {{-- (1) Frase forte e botão principal --}}
            <section class="grid items-center gap-10 lg:grid-cols-2 lg:gap-14">
                <div class="hero-in flex flex-col gap-5 text-center lg:text-left">
                    <h1 class="text-4xl leading-tight font-bold tracking-tight text-ink lg:text-5xl">{{ __('Seu WhatsApp atendendo clientes sozinho.') }}</h1>
                    <p class="text-lg text-muted">{{ __('O assistente responde, faz o orçamento e marca o serviço na agenda. Você só trabalha.') }}</p>
                    <div class="flex flex-col items-center gap-2 lg:items-start">
                        <x-button :href="route('cadastro')" size="lg" icon-right="arrow-right" class="w-full sm:w-auto">{{ __('Testar grátis por :days dias', ['days' => $trialDays]) }}</x-button>
                        <p class="text-sm text-muted">{{ __('Sem cartão de crédito.') }}</p>
                    </div>
                </div>

                {{-- (2) Conversa de exemplo no WhatsApp --}}
                <div class="hero-in-late mx-auto w-full max-w-sm" role="img" aria-label="{{ __('Exemplo de conversa do assistente no WhatsApp') }}">
                    <div class="overflow-hidden rounded-[1.75rem] bg-surface shadow-float">
                        <div class="flex items-center gap-3 bg-brand px-4 py-3 text-white">
                            <span class="grid size-10 place-items-center rounded-full bg-success">
                                <x-icon name="whatsapp" class="size-5" />
                            </span>
                            <span>
                                <span class="block text-sm font-semibold">{{ __('Seu negócio') }}</span>
                                <span class="block text-xs text-white/75">{{ __('Respondido pelo assistente') }}</span>
                            </span>
                        </div>
                        <div class="flex min-h-[21rem] flex-col gap-3 bg-background px-4 py-5 text-sm" aria-hidden="true" x-data="landingChat({{ count($chat) + 1 }})">
                            @foreach ($chat as $index => $message)
                                <p
                                    x-show="shown > {{ $index }}" x-cloak
                                    @class([
                                        'chat-bubble-in max-w-[80%] rounded-2xl px-3 py-2 text-ink',
                                        'rounded-tl-sm bg-surface shadow-card' => $index % 2 === 0,
                                        'ml-auto rounded-tr-sm bg-success/15' => $index % 2 === 1,
                                    ])
                                >{{ $message }}</p>
                            @endforeach
                            <p x-show="typing" x-cloak class="chat-bubble-in ml-auto flex w-fit items-center gap-1 rounded-2xl rounded-tr-sm bg-success/15 px-3 py-3" data-typing>
                                <span class="typing-dot size-2 rounded-full bg-success"></span>
                                <span class="typing-dot size-2 rounded-full bg-success"></span>
                                <span class="typing-dot size-2 rounded-full bg-success"></span>
                            </p>
                            <span x-show="shown > {{ count($chat) }}" x-cloak class="chat-bubble-in mx-auto flex w-fit items-center gap-2 rounded-full bg-surface px-3 py-1.5 text-xs font-semibold text-brand shadow-card">
                                <x-icon name="calendar" class="size-4" />
                                {{ __('Serviço marcado na agenda') }}
                            </span>
                        </div>
                    </div>
                </div>
            </section>

            {{-- (3) Três benefícios --}}
            <section aria-labelledby="beneficios">
                <h2 id="beneficios" class="text-center text-3xl font-bold tracking-tight text-ink">{{ __('Mais tempo para trabalhar') }}</h2>
                <ul class="mt-8 grid gap-4 md:grid-cols-3">
                    @foreach ($benefits as $index => $benefit)
                        <li x-data="landingReveal" style="transition-delay: {{ $index * 120 }}ms" class="flex items-start gap-4 rounded-card bg-surface p-5 shadow-card">
                            <span class="grid size-12 shrink-0 place-items-center rounded-control bg-brand-soft text-brand">
                                <x-icon :name="$benefit['icon']" class="size-6" />
                            </span>
                            <span>
                                <span class="block text-base font-semibold text-ink">{{ $benefit['title'] }}</span>
                                <span class="mt-1 block text-sm text-muted">{{ $benefit['text'] }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
            </section>

            {{-- (4) Como funciona em 3 passos --}}
            <section aria-labelledby="como-funciona">
                <h2 id="como-funciona" class="text-center text-3xl font-bold tracking-tight text-ink">{{ __('Como funciona') }}</h2>
                <ol class="mt-8 grid gap-4 md:grid-cols-3" x-data="landingSteps({{ count($steps) }})">
                    @foreach ($steps as $index => $step)
                        <li class="flex items-start gap-4 rounded-card bg-surface p-5 shadow-card transition duration-500 ease-out motion-reduce:transition-none" :class="lit > {{ $index }} ? '' : 'translate-y-4 opacity-0'">
                            <span class="grid size-12 shrink-0 place-items-center rounded-full text-lg font-bold bg-brand text-white transition delay-200 duration-500 motion-reduce:transition-none" :class="lit > {{ $index }} ? '' : 'scale-50'">{{ $index + 1 }}</span>
                            <span>
                                <span class="block text-base font-semibold text-ink">{{ $step['title'] }}</span>
                                <span class="mt-1 block text-sm text-muted">{{ $step['text'] }}</span>
                            </span>
                        </li>
                    @endforeach
                </ol>
            </section>

            {{-- (5) Preço com teste grátis, na moeda da página (espanhol: escolha do país) --}}
            <section aria-labelledby="preco" class="mx-auto w-full max-w-md" x-data="{ country: @js($firstCountry) }">
                <h2 id="preco" class="text-center text-3xl font-bold tracking-tight text-ink">{{ __('Um plano só, com tudo incluso') }}</h2>

                <div class="mt-8 rounded-[1.75rem] bg-surface p-6 shadow-float lg:p-8" x-data="landingReveal">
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

                    <ul class="mt-6 flex flex-col gap-3">
                        @foreach ($included as $item)
                            <li class="flex items-center gap-3 text-base text-ink">
                                <x-icon name="check-circle" class="size-6 text-success" />
                                {{ $item }}
                            </li>
                        @endforeach
                    </ul>

                    <x-button :href="route('cadastro')" size="lg" block class="mt-6">{{ __('Testar grátis por :days dias', ['days' => $trialDays]) }}</x-button>
                </div>
            </section>

            {{-- (6) Botão final --}}
            <section x-data="landingReveal" class="rounded-[1.75rem] bg-brand px-6 py-10 text-center text-white shadow-float lg:py-14">
                <h2 class="text-3xl font-bold tracking-tight">{{ __('Pronto para ter mais tempo?') }}</h2>
                <p class="mt-3 text-base text-white/75">{{ __('Comece hoje. Cancele quando quiser.') }}</p>
                <a href="{{ route('cadastro') }}" class="mt-6 inline-flex min-h-12 items-center justify-center gap-2 rounded-control bg-white px-6 text-base font-semibold text-brand shadow-card hover:bg-brand-soft">
                    {{ __('Testar grátis por :days dias', ['days' => $trialDays]) }}
                    <x-icon name="arrow-right" class="size-5" />
                </a>
            </section>
        </main>

        {{-- Rodapé: idioma e páginas legais --}}
        <footer class="mt-auto flex flex-col items-center gap-2 border-t border-line pt-6">
            <nav aria-label="{{ __('Idioma') }}" class="flex gap-4 text-sm">
                @foreach (\App\Support\Localization::locales() as $code => $name)
                    <a
                        href="{{ $alternates[$code] }}"
                        hreflang="{{ str_replace('_', '-', $code) }}"
                        lang="{{ str_replace('_', '-', $code) }}"
                        @if ($code === $locale) aria-current="page" @endif
                        @class([
                            'inline-flex min-h-11 items-center underline-offset-4',
                            'font-semibold text-ink' => $code === $locale,
                            'text-muted hover:text-ink hover:underline' => $code !== $locale,
                        ])
                    >{{ $name }}</a>
                @endforeach
            </nav>
            @include('partials.legal-links', ['legalLocale' => $locale])
            <p class="text-xs text-muted">© {{ now()->year }} ServiceFlow</p>
        </footer>
    </div>
    @livewireScripts
</body>
</html>
