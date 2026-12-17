{{-- Como funciona: 4 passos que acendem em sequência (Alpine "landingSteps"), ligados por uma linha no computador. --}}
@php
    $steps = [
        ['icon' => 'whatsapp', 'title' => __('Crie sua conta e conecte seu WhatsApp'), 'text' => __('Use o número que seus clientes já conhecem. Leva poucos minutos.')],
        ['icon' => 'microphone', 'title' => __('Ensine o assistente falando'), 'text' => __('Conte o que você faz, quanto cobra e como trabalha. Pode ser por áudio, como numa conversa.')],
        ['icon' => 'chat', 'title' => __('Ele atende seus clientes'), 'text' => __('Responde dúvidas, envia orçamentos e marca os serviços na sua agenda.')],
        ['icon' => 'check-circle', 'title' => __('Você acompanha e decide'), 'text' => __('Veja tudo pelo celular. O que for especial, como desconto ou reclamação, ele passa para você.')],
    ];
@endphp

<section id="como-funciona" aria-labelledby="como-funciona-titulo" class="scroll-mt-16 border-y border-line bg-surface py-20 lg:py-28">
    <div class="mx-auto w-full max-w-6xl px-4 lg:px-8">
        @include('partials.landing.heading', [
            'id' => 'como-funciona-titulo',
            'eyebrow' => __('Simples de começar'),
            'heading' => __('Como funciona'),
            'lead' => __('Em poucos minutos o assistente já está atendendo no seu WhatsApp.'),
        ])

        <ol class="relative mt-14 grid gap-8 md:grid-cols-2 lg:grid-cols-4 lg:gap-6" x-data="landingSteps({{ count($steps) }})">
            <span class="absolute top-6 right-[12.5%] left-[12.5%] hidden h-px bg-line lg:block" aria-hidden="true"></span>
            @foreach ($steps as $index => $step)
                <li class="relative flex flex-col items-center gap-3 text-center transition duration-500 ease-out motion-reduce:transition-none" :class="lit > {{ $index }} ? '' : 'translate-y-4 opacity-0'">
                    <span class="relative grid size-12 place-items-center rounded-full bg-brand text-white ring-8 ring-surface transition delay-200 duration-500 motion-reduce:transition-none" :class="lit > {{ $index }} ? '' : 'scale-50'">
                        <x-icon :name="$step['icon']" class="size-5" />
                    </span>
                    <span class="text-xs font-semibold tracking-wide text-muted uppercase">{{ __('Passo :number', ['number' => $index + 1]) }}</span>
                    <span class="text-base font-semibold text-ink text-balance">{{ $step['title'] }}</span>
                    <span class="max-w-xs text-sm text-muted text-pretty">{{ $step['text'] }}</span>
                </li>
            @endforeach
        </ol>
    </div>
</section>
