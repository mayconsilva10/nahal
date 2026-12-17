{{-- O problema: a rotina de quem presta serviço e atende o WhatsApp sozinho. --}}
@php
    $problems = [
        ['icon' => 'chat', 'title' => __('Cliente esperando resposta'), 'text' => __('Quem demora a responder perde o serviço para o próximo da lista.')],
        ['icon' => 'document', 'title' => __('Orçamento fica para a noite'), 'text' => __('Depois de um dia inteiro de trabalho, ainda falta montar e enviar orçamentos.')],
        ['icon' => 'calendar', 'title' => __('Agenda na cabeça ou no papel'), 'text' => __('Horário esquecido, dois clientes no mesmo horário e aquele retorno que ficou para trás.')],
        ['icon' => 'banknotes', 'title' => __('Dinheiro sem controle'), 'text' => __('No fim do mês, fica difícil saber quem já pagou e quanto falta receber.')],
    ];
@endphp

<section aria-labelledby="problema" class="py-20 lg:py-28">
    <div class="mx-auto w-full max-w-6xl px-4 lg:px-8">
        @include('partials.landing.heading', [
            'id' => 'problema',
            'eyebrow' => __('O problema'),
            'heading' => __('Enquanto você trabalha, o WhatsApp não para'),
            'lead' => __('Você está no meio de um serviço, o celular toca e não dá para responder. Quem presta serviço conhece bem essa rotina.'),
        ])

        <ul class="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($problems as $index => $problem)
                <li x-data="landingReveal" style="transition-delay: {{ $index * 90 }}ms" class="flex flex-col gap-3 rounded-card border border-line bg-surface p-6">
                    <span class="grid size-10 place-items-center rounded-control bg-danger-soft text-danger">
                        <x-icon :name="$problem['icon']" class="size-5" />
                    </span>
                    <span class="text-base font-semibold text-ink">{{ $problem['title'] }}</span>
                    <span class="text-sm text-muted">{{ $problem['text'] }}</span>
                </li>
            @endforeach
        </ul>

        <p class="mt-10 text-center text-lg font-semibold text-ink">{{ __('O NahalFlow cuida dessa parte para você.') }}</p>
    </div>
</section>
