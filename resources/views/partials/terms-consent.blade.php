{{-- Aviso de aceitação com links para os Termos e a Política (abrem em outra aba para não perder o que foi preenchido). --}}
@php
    $linkClass = 'font-semibold text-brand underline underline-offset-2 hover:text-ink';
    $termsLink = '<a href="'.e(route('termos')).'" target="_blank" rel="noopener" class="'.$linkClass.'">'.e(__('Termos de uso')).'</a>';
    $privacyLink = '<a href="'.e(route('privacidade')).'" target="_blank" rel="noopener" class="'.$linkClass.'">'.e(__('Política de privacidade')).'</a>';
@endphp
<p class="text-center text-xs leading-relaxed text-muted">{!! __($message, ['terms' => $termsLink, 'privacy' => $privacyLink]) !!}</p>
