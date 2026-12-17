{{-- Layout das telas de entrada e onboarding (sem navegação). "logo" mostra a marca no topo; "wide" libera mais largura no desktop. --}}
@props(['title' => null, 'logo' => true, 'wide' => false])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="min-h-dvh">
    <div @class([
        'mx-auto flex min-h-dvh w-full flex-col px-4 pt-6 pb-[calc(1.5rem+env(safe-area-inset-bottom))] lg:justify-center lg:py-10',
        'max-w-md lg:max-w-lg' => ! $wide,
        'max-w-md lg:max-w-6xl lg:px-8' => $wide,
    ])>
        @if ($logo)
            <div class="mb-6 flex justify-center lg:mb-10">
                <x-logo />
            </div>
        @endif

        <main id="conteudo" class="flex flex-1 flex-col lg:flex-none">
            {{ $slot }}
        </main>

        <footer class="mt-6">
            @include('partials.legal-links')
        </footer>
    </div>

    @livewireScripts
    @include('partials.pwa')
</body>
</html>
