{{-- Página legal (Política de privacidade ou Termos de uso): texto do idioma escolhido, data no topo e troca de idioma. --}}
@use('App\Support\Localization')

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="min-h-dvh">
    <div class="mx-auto flex min-h-dvh w-full max-w-3xl flex-col px-4 pt-6 pb-[calc(1.5rem+env(safe-area-inset-bottom))] lg:px-8 lg:py-10">
        <header class="flex items-center justify-between gap-3">
            <a href="{{ url('/') }}" aria-label="{{ __('Ir para o início') }}">
                <x-logo />
            </a>

            <nav aria-label="{{ __('Idioma') }}" class="flex gap-1 rounded-full bg-surface p-1 shadow-card">
                @foreach (Localization::locales() as $code => $name)
                    <a
                        href="{{ route($document === 'privacy' ? 'privacidade' : 'termos', ['idioma' => $code]) }}"
                        hreflang="{{ str_replace('_', '-', $code) }}"
                        lang="{{ str_replace('_', '-', $code) }}"
                        @if ($code === $locale) aria-current="page" @endif
                        @class([
                            'inline-flex min-h-10 items-center rounded-full px-4 text-sm font-semibold transition',
                            'bg-brand text-white' => $code === $locale,
                            'text-muted hover:text-ink' => $code !== $locale,
                        ])
                    >{{ $name }}</a>
                @endforeach
            </nav>
        </header>

        <main id="conteudo" class="mt-8 flex-1">
            <h1 class="text-3xl leading-tight font-bold tracking-tight text-ink lg:text-4xl">{{ __($title) }}</h1>
            <p class="mt-2 text-sm text-muted">{{ __('Última atualização: :date', ['date' => $updatedAt]) }}</p>

            <article @class([
                'mt-8 rounded-card bg-surface p-5 text-base leading-relaxed text-ink shadow-card lg:p-8',
                '[&_h2]:mt-8 [&_h2]:mb-3 [&_h2]:text-xl [&_h2]:font-bold [&>h2:first-child]:mt-0',
                '[&_h3]:mt-5 [&_h3]:mb-2 [&_h3]:text-base [&_h3]:font-semibold',
                '[&_p]:mt-3 [&_ul]:mt-3 [&_ul]:list-disc [&_ul]:space-y-1.5 [&_ul]:pl-5',
                '[&_a]:font-semibold [&_a]:text-brand [&_a]:underline [&_a]:underline-offset-4',
                '[&_mark]:rounded [&_mark]:bg-warning/30 [&_mark]:px-1 [&_mark]:text-ink',
            ])>
                @include($content)
            </article>

            <p class="mt-6 text-xs text-muted">{{ __('Versão :version', ['version' => $version]) }}</p>
        </main>

        <footer class="mt-8">
            @include('partials.legal-links')
        </footer>
    </div>
</body>
</html>
