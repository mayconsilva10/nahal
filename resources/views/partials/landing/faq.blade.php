{{-- Perguntas frequentes: as dúvidas que seguram o teste grátis, em <details> (funciona sem JavaScript e no teclado). --}}
@php
    $questions = [
        ['question' => __('Preciso entender de tecnologia?'), 'answer' => __('Não. Você ensina o assistente conversando, por texto ou áudio. Se você sabe usar o WhatsApp, sabe usar o NahalFlow.')],
        ['question' => __('O assistente pode inventar preços?'), 'answer' => __('Não. Ele só usa o que você ensinou. Quando não sabe alguma coisa, avisa o cliente que vai confirmar e chama você.')],
        ['question' => __('Posso responder meus clientes eu mesmo?'), 'answer' => __('Pode. Todas as conversas ficam no NahalFlow e você responde quando quiser. Também pode deixar o assistente só sugerir as respostas.')],
        ['question' => __('Como funciona o teste grátis?'), 'answer' => __('Você usa tudo por :days dias, sem cadastrar cartão. Depois, decide se quer continuar.', ['days' => $trialDays])],
        ['question' => __('Posso cancelar quando quiser?'), 'answer' => __('Sim. Não tem fidelidade. Você cancela pelo próprio aplicativo, em poucos toques.')],
    ];
@endphp

<section id="perguntas" aria-labelledby="perguntas-titulo" class="scroll-mt-16 border-t border-line bg-surface py-20 lg:py-28">
    <div class="mx-auto w-full max-w-3xl px-4 lg:px-8">
        @include('partials.landing.heading', [
            'id' => 'perguntas-titulo',
            'heading' => __('Perguntas frequentes'),
        ])

        <div class="mt-10 divide-y divide-line border-y border-line">
            @foreach ($questions as $item)
                <details class="group">
                    <summary class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-4 py-4 text-left text-base font-semibold text-ink [&::-webkit-details-marker]:hidden">
                        {{ $item['question'] }}
                        <x-icon name="plus" class="size-5 text-muted transition-transform group-open:rotate-45 motion-reduce:transition-none" />
                    </summary>
                    <p class="pb-5 text-base text-muted">{{ $item['answer'] }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>
