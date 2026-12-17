{{-- Landing page pública (/ em português e /es em espanhol). Narrativa: hero com conversa de WhatsApp que alterna entre
     tipos de negócio → para quem é → problema → como funciona → recursos → você no controle → demonstração do painel →
     preço → perguntas → chamada final. Seções em resources/views/partials/landing; animações em resources/js/landing.js
     e no fim de resources/css/app.css (só CSS e Alpine, respeitando prefers-reduced-motion). --}}
@php
    $htmlLang = str_replace('_', '-', $locale);
    $title = __('Assistente de WhatsApp para prestadores de serviço');
    $description = __('O assistente responde seus clientes no WhatsApp, faz orçamentos e marca na agenda. Teste grátis por :days dias, sem cartão.', ['days' => $trialDays]);
    $ogLocales = ['pt_BR' => 'pt_BR', 'es' => 'es_ES'];
    $trialLabel = __('Testar grátis por :days dias', ['days' => $trialDays]);

    $navigation = [
        ['href' => '#como-funciona', 'label' => __('Como funciona')],
        ['href' => '#recursos', 'label' => __('Recursos')],
        ['href' => '#preco', 'label' => __('Preço')],
        ['href' => '#perguntas', 'label' => __('Perguntas')],
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ $htmlLang }}" class="scroll-smooth motion-reduce:scroll-auto">
<head>
    @include('partials.head', ['title' => $title, 'description' => $description])

    <link rel="canonical" href="{{ $alternates[$locale] }}">
    @foreach ($alternates as $alternateLocale => $alternateUrl)
        <link rel="alternate" hreflang="{{ str_replace('_', '-', $alternateLocale) }}" href="{{ $alternateUrl }}">
    @endforeach
    <link rel="alternate" hreflang="x-default" href="{{ $alternates['pt_BR'] }}">

    <meta property="og:type" content="website">
    <meta property="og:site_name" content="NahalFlow">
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
    <a href="#conteudo" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-control focus:bg-surface focus:px-4 focus:py-2 focus:shadow-float">{{ __('Pular para o conteúdo') }}</a>

    {{-- Topo fixo: logo, seções da página, "Entrar" e botão de teste --}}
    <header class="sticky top-0 z-40 border-b border-line/70 bg-background/85 pt-[env(safe-area-inset-top)] backdrop-blur">
        <div class="mx-auto flex h-16 w-full max-w-6xl items-center justify-between gap-3 px-4 lg:px-8">
            <a href="{{ $alternates[$locale] }}" aria-label="{{ __('Ir para o início') }}">
                <x-logo />
            </a>
            <nav aria-label="{{ __('Seções da página') }}" class="hidden items-center gap-1 lg:flex">
                @foreach ($navigation as $item)
                    <a href="{{ $item['href'] }}" class="rounded-control px-3 py-2 text-sm font-medium whitespace-nowrap text-muted transition-colors hover:text-ink">{{ $item['label'] }}</a>
                @endforeach
            </nav>
            <div class="flex items-center gap-1 sm:gap-2">
                <x-button :href="route('entrar')" variant="ghost" size="sm">{{ __('Entrar') }}</x-button>
                <x-button :href="route('cadastro')" size="sm" class="hidden sm:inline-flex">{{ __('Testar grátis') }}</x-button>
            </div>
        </div>
    </header>

    <main id="conteudo">
        @include('partials.landing.hero')
        @include('partials.landing.problem')
        @include('partials.landing.how-it-works')
        @include('partials.landing.features')
        @include('partials.landing.control')
        @include('partials.landing.demo')
        @include('partials.landing.pricing')
        @include('partials.landing.faq')
        @include('partials.landing.final-cta')
    </main>

    {{-- Rodapé: idioma e páginas legais --}}
    <footer class="border-t border-line">
        <div class="mx-auto flex w-full max-w-6xl flex-col items-center gap-4 px-4 pt-8 pb-[calc(2rem+env(safe-area-inset-bottom))] md:flex-row md:justify-between lg:px-8">
            <div class="flex flex-col items-center gap-1 md:items-start">
                <x-logo />
                <p class="text-xs text-muted">© {{ now()->year }} NahalFlow</p>
            </div>
            <div class="flex flex-col items-center gap-1 md:items-end">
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
            </div>
        </div>
    </footer>
    @livewireScripts
</body>
</html>
