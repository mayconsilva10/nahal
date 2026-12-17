<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#292D32">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="description" content="{{ $description ?? __('Seu assistente para atender clientes, fazer orçamentos e organizar os serviços do dia.') }}">

<title>{{ filled($title ?? null) ? __($title).' · ' : '' }}ServiceFlow</title>

{{-- PWA: instalação na tela inicial --}}
<link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
<link rel="icon" href="{{ asset('icons/icon.svg') }}" type="image/svg+xml">
<link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
<meta name="application-name" content="ServiceFlow">
<meta name="apple-mobile-web-app-title" content="ServiceFlow">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">

<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet">

@vite(['resources/css/app.css', 'resources/js/app.js'])
@livewireStyles
