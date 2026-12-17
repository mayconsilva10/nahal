{{-- Layout das áreas internas: sidebar recolhível no desktop e barra de navegação inferior no celular; Mensagens ocupa a tela toda. --}}
@props(['title' => null])

@use('App\Support\Navigation')
@inject('businessRepository', 'App\Support\Demo\BusinessRepository')
@inject('conversationRepository', 'App\Support\ConversationInbox')

@php
    $profile = $businessRepository->profile();
    $unreadMessages = $conversationRepository->unreadTotal();
    $isFullScreen = request()->routeIs('mensagens.*');
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title])
    <script>
        (() => {
            const preference = localStorage.getItem('sf-sidebar');
            if (preference === 'collapsed' || (preference === null && window.innerWidth < 1280)) {
                document.documentElement.classList.add('sidebar-collapsed');
            }
        })();
    </script>
</head>
<body class="min-h-dvh">
    <a href="#conteudo" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-control focus:bg-brand focus:px-4 focus:py-2 focus:text-white">{{ __('Pular para o conteúdo') }}</a>

    {{-- Sidebar (desktop): recolhível para só ícones; começa recolhida em telas menores que 1280px --}}
    <aside
        class="fixed inset-y-0 left-0 z-30 hidden w-64 flex-col border-r border-line bg-surface transition-[width] duration-200 lg:flex lg:sidebar-collapsed:w-20"
        x-data="{ collapsed: document.documentElement.classList.contains('sidebar-collapsed') }"
        data-sidebar
    >
        <div class="flex h-20 items-center justify-between gap-2 pr-3 pl-6 lg:sidebar-collapsed:h-auto lg:sidebar-collapsed:flex-col lg:sidebar-collapsed:justify-center lg:sidebar-collapsed:gap-3 lg:sidebar-collapsed:px-0 lg:sidebar-collapsed:py-4">
            <a href="{{ route('inicio') }}" aria-label="ServiceFlow - {{ __('Início') }}">
                <span class="lg:sidebar-collapsed:hidden"><x-logo /></span>
                <span class="hidden lg:sidebar-collapsed:block"><x-logo :show-name="false" /></span>
            </a>
            <button
                type="button"
                class="flex size-9 shrink-0 items-center justify-center rounded-control text-muted transition-colors hover:bg-brand-soft hover:text-brand"
                x-on:click="collapsed = ! collapsed; document.documentElement.classList.toggle('sidebar-collapsed', collapsed); localStorage.setItem('sf-sidebar', collapsed ? 'collapsed' : 'expanded')"
                x-bind:aria-expanded="(! collapsed).toString()"
                x-bind:title="collapsed ? @js(__('Expandir menu')) : @js(__('Recolher menu'))"
                title="{{ __('Recolher menu') }}"
                data-sidebar-toggle
            >
                <x-icon name="chevron-left" class="size-5 transition-transform lg:sidebar-collapsed:rotate-180" />
                <span class="sr-only" x-text="collapsed ? @js(__('Expandir menu')) : @js(__('Recolher menu'))">{{ __('Recolher menu') }}</span>
            </button>
        </div>

        <nav aria-label="{{ __('Navegação principal') }}" class="flex-1 overflow-x-hidden overflow-y-auto px-3 py-2 [scrollbar-width:thin]">
            <ul class="flex flex-col gap-1">
                @foreach (Navigation::items() as $item)
                    @php($isActive = Navigation::isActive($item))
                    <li>
                        <a
                            href="{{ route($item['route']) }}"
                            @if ($isActive) aria-current="page" @endif
                            title="{{ $item['label'] }}"
                            @class([
                                'relative flex min-h-11 items-center gap-3 rounded-control px-3 text-sm font-medium transition-colors lg:sidebar-collapsed:justify-center lg:sidebar-collapsed:px-0',
                                'bg-brand text-white' => $isActive,
                                'text-muted hover:bg-brand-soft hover:text-brand' => ! $isActive,
                            ])
                        >
                            <x-icon :name="$item['icon']" class="size-5" />
                            <span class="flex-1 truncate lg:sidebar-collapsed:sr-only">{{ $item['label'] }}</span>
                            @if ($item['key'] === 'mensagens' && $unreadMessages > 0)
                                <span class="rounded-full bg-success px-2 py-0.5 text-xs font-bold text-white lg:sidebar-collapsed:absolute lg:sidebar-collapsed:top-1 lg:sidebar-collapsed:right-2 lg:sidebar-collapsed:px-1.5 lg:sidebar-collapsed:text-[10px]">
                                    {{ $unreadMessages }}<span class="sr-only"> {{ __('não lidas') }}</span>
                                </span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>

        {{-- Quem está usando: foto, nome e o botão de sair na mesma linha --}}
        <div class="flex items-center gap-3 border-t border-line p-3 pl-4 lg:sidebar-collapsed:flex-col lg:sidebar-collapsed:gap-2 lg:sidebar-collapsed:px-0">
            <x-avatar :name="$profile['owner_name']" size="sm" title="{{ $profile['owner_name'] }} · {{ $profile['business_name'] }}" />
            <div class="min-w-0 flex-1 lg:sidebar-collapsed:hidden">
                <p class="truncate text-sm font-semibold text-ink">{{ $profile['owner_name'] }}</p>
                <p class="truncate text-xs text-muted">{{ $profile['business_name'] }}</p>
            </div>
            <form method="POST" action="{{ route('sair') }}" class="shrink-0">
                @csrf
                <button
                    type="submit"
                    class="flex size-9 items-center justify-center rounded-control text-muted transition-colors hover:bg-danger-soft hover:text-danger"
                    title="{{ __('Sair da conta') }}"
                    data-sign-out
                >
                    <x-icon name="logout" class="size-5" />
                    <span class="sr-only">{{ __('Sair da conta') }}</span>
                </button>
            </form>
        </div>
    </aside>

    <div @class([
        'transition-[padding] duration-200 lg:pl-64 lg:sidebar-collapsed:pl-20',
        'lg:flex lg:h-dvh lg:flex-col' => $isFullScreen,
    ])>
        @unless (request()->routeIs('meu-plano'))
            @include('partials.plan-paused-banner')
        @endunless

        <main id="conteudo" @class([
            'w-full',
            'px-4 pb-[calc(6rem+env(safe-area-inset-bottom))] lg:min-h-0 lg:flex-1 lg:p-0' => $isFullScreen,
            'mx-auto max-w-5xl px-4 pb-[calc(6rem+env(safe-area-inset-bottom))] lg:px-8 lg:pb-12' => ! $isFullScreen,
        ])>
            {{ $slot }}
        </main>
    </div>

    {{-- Barra de navegação inferior (celular) --}}
    <nav aria-label="{{ __('Navegação principal') }}" class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-surface/95 pb-[env(safe-area-inset-bottom)] backdrop-blur lg:hidden">
        <ul class="mx-auto grid max-w-lg grid-cols-5">
            @foreach (Navigation::mobileItems() as $item)
                @php($isActive = Navigation::isActive($item))
                <li>
                    <a
                        href="{{ route($item['route']) }}"
                        @if ($isActive) aria-current="page" @endif
                        @class([
                            'relative flex min-h-16 flex-col items-center justify-center gap-1 text-[11px]',
                            'font-semibold text-brand' => $isActive,
                            'font-medium text-muted' => ! $isActive,
                        ])
                    >
                        <span @class(['grid h-7 w-12 place-items-center rounded-full transition-colors', 'bg-brand text-white' => $isActive])>
                            <x-icon :name="$item['icon']" class="size-5" />
                        </span>
                        {{ $item['short_label'] }}
                        @if ($item['key'] === 'mensagens' && $unreadMessages > 0)
                            <span class="absolute top-1.5 left-1/2 ml-3 grid h-4 min-w-4 place-items-center rounded-full bg-success px-1 text-[10px] font-bold text-white">
                                {{ $unreadMessages }}<span class="sr-only"> {{ __('não lidas') }}</span>
                            </span>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
    </nav>

    @livewireScripts
    @include('partials.pwa')
</body>
</html>
