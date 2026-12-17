{{-- Rodapé com os links das páginas legais (telas de entrada, cadastro, páginas legais e landing page).
     `$legalLocale` (opcional) abre as páginas nesse idioma. --}}
@php
    $legalParameters = isset($legalLocale) ? ['idioma' => $legalLocale] : [];
@endphp

<nav aria-label="{{ __('Páginas legais') }}" class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1 text-xs text-muted">
    <a href="{{ route('termos', $legalParameters) }}" class="inline-flex min-h-11 items-center underline-offset-4 hover:text-ink hover:underline">{{ __('Termos de uso') }}</a>
    <span aria-hidden="true">·</span>
    <a href="{{ route('privacidade', $legalParameters) }}" class="inline-flex min-h-11 items-center underline-offset-4 hover:text-ink hover:underline">{{ __('Política de privacidade') }}</a>
</nav>
