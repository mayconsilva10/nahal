{{-- Layout da área administrativa: só português, fora dos buscadores (meta robots + cabeçalho X-Robots-Tag no middleware). --}}
@props(['title' => null])

<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ filled($title) ? $title.' · ' : '' }}Admin · ServiceFlow</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-dvh">
    @auth
        <header class="border-b border-line bg-surface">
            <div class="mx-auto flex w-full max-w-6xl items-center justify-between gap-3 px-4 py-3 lg:px-8">
                <a href="{{ route('admin.inicio') }}" class="flex items-center gap-2">
                    <x-logo />
                    <span class="rounded-full bg-brand-soft px-2.5 py-0.5 text-xs font-semibold text-brand">Admin</span>
                </a>
                <form method="POST" action="{{ route('admin.sair') }}">
                    @csrf
                    <x-button type="submit" variant="ghost" size="sm" icon="logout">Sair</x-button>
                </form>
            </div>
        </header>
    @endauth

    <main id="conteudo" class="mx-auto w-full max-w-6xl px-4 py-6 lg:px-8 lg:py-10">
        {{ $slot }}
    </main>
</body>
</html>
