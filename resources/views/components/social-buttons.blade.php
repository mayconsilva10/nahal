{{--
    Botões grandes de login social no topo das telas de entrada. Só aparecem os provedores com credencial no .env.
    Seguem as regras de marca de cada empresa, em ordem fixa:
    Google (fundo branco, borda #747775, texto #1F1F1F, "G" colorido oficial),
    Facebook (fundo #1877F2, texto branco, "f" oficial em branco),
    Apple (fundo preto, texto branco, maçã oficial em branco; "Continuar com a Apple").
--}}
@props(['divider' => __('ou use seu e-mail')])

@php
    $providers = \App\Support\Auth\SocialProviders::enabled();
@endphp

@if ($providers !== [])
    <div {{ $attributes->class('flex flex-col gap-3') }}>
        @foreach ($providers as $provider)
            @if ($provider === 'google')
                <a
                    href="{{ route('entrar.social', 'google') }}"
                    class="inline-flex min-h-12 w-full items-center justify-center gap-3 rounded-control border border-[#747775] bg-white px-5 text-base font-medium text-[#1F1F1F] transition-colors select-none hover:bg-[#F2F2F2] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                    data-social-provider="google"
                >
                    <svg class="size-5 shrink-0" viewBox="0 0 48 48" aria-hidden="true">
                        <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
                        <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>
                        <path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>
                        <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
                    </svg>
                    <span>{{ __('Continuar com o Google') }}</span>
                </a>
            @elseif ($provider === 'facebook')
                <a
                    href="{{ route('entrar.social', 'facebook') }}"
                    class="inline-flex min-h-12 w-full items-center justify-center gap-3 rounded-control bg-[#1877F2] px-5 text-base font-medium text-white transition-colors select-none hover:bg-[#166FE5] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                    data-social-provider="facebook"
                >
                    <svg class="size-5 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                        <path fill="#FFFFFF" d="M24 12.073C24 5.405 18.627 0 12 0S0 5.405 0 12.073C0 18.1 4.388 23.094 10.125 24v-8.437H7.078v-3.49h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.49h-2.796V24C19.612 23.094 24 18.1 24 12.073z"/>
                    </svg>
                    <span>{{ __('Continuar com o Facebook') }}</span>
                </a>
            @elseif ($provider === 'apple')
                <a
                    href="{{ route('entrar.social', 'apple') }}"
                    class="inline-flex min-h-12 w-full items-center justify-center gap-3 rounded-control bg-black px-5 text-base font-medium text-white transition-colors select-none hover:bg-[#333333] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
                    data-social-provider="apple"
                >
                    <svg class="size-5 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                        <path fill="#FFFFFF" d="M12.152 6.896c-.948 0-2.415-1.078-3.96-1.04-2.04.027-3.91 1.183-4.961 3.014-2.117 3.675-.546 9.103 1.519 12.09 1.013 1.454 2.208 3.09 3.792 3.039 1.52-.065 2.09-.987 3.935-.987 1.831 0 2.35.987 3.96.948 1.637-.026 2.676-1.48 3.676-2.948 1.156-1.688 1.636-3.325 1.662-3.415-.039-.013-3.182-1.221-3.22-4.857-.026-3.04 2.48-4.494 2.597-4.559-1.429-2.09-3.623-2.324-4.39-2.376-2-.156-3.675 1.09-4.61 1.09zM15.53 3.83c.843-1.012 1.4-2.427 1.245-3.83-1.207.052-2.662.805-3.532 1.818-.78.896-1.454 2.338-1.273 3.714 1.338.104 2.715-.688 3.559-1.701"/>
                    </svg>
                    <span>{{ __('Continuar com a Apple') }}</span>
                </a>
            @endif
        @endforeach

        @if (filled($divider))
            <div class="my-2 flex items-center gap-3 text-sm text-muted" role="separator">
                <span class="h-px flex-1 bg-line"></span>
                <span>{{ $divider }}</span>
                <span class="h-px flex-1 bg-line"></span>
            </div>
        @endif
    </div>
@endif
