{{-- Chamada final: reforça a proposta e leva ao teste grátis (e ao WhatsApp comercial, se configurado). --}}
<section aria-labelledby="chamada-final" class="px-4 py-20 lg:px-8 lg:py-28">
    <div x-data="landingReveal" class="mx-auto flex w-full max-w-6xl flex-col items-center gap-5 rounded-3xl bg-brand px-6 py-14 text-center text-white shadow-float lg:py-20">
        <h2 id="chamada-final" class="max-w-2xl text-3xl font-bold tracking-tight text-balance lg:text-5xl">{{ __('Pronto para ter mais tempo?') }}</h2>
        <p class="max-w-xl text-lg text-white/70 text-pretty">{{ __('Teste grátis por :days dias e veja o assistente atendendo seus clientes enquanto você trabalha.', ['days' => $trialDays]) }}</p>
        <div class="mt-2 flex w-full flex-col items-center justify-center gap-3 sm:w-auto sm:flex-row">
            <a href="{{ route('cadastro') }}" class="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-control bg-white px-6 text-base font-semibold text-brand shadow-card hover:bg-brand-soft sm:w-auto">
                {{ $trialLabel }}
                <x-icon name="arrow-right" class="size-5" />
            </a>
            @if ($salesWhatsappUrl)
                <a href="{{ $salesWhatsappUrl }}" target="_blank" rel="noopener" class="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-control border border-white/25 px-6 text-base font-semibold text-white hover:bg-white/10 sm:w-auto">
                    <x-icon name="whatsapp" class="size-5" />
                    {{ __('Falar no WhatsApp') }}
                </a>
            @endif
        </div>
        <p class="text-sm text-white/60">{{ __('Sem cartão de crédito. Cancele quando quiser.') }}</p>
    </div>
</section>
