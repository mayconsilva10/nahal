{{-- Recursos reais do aplicativo: nome, o que faz e o ganho para quem usa. --}}
@php
    $features = [
        ['icon' => 'chat', 'title' => __('Atendimento no WhatsApp'), 'text' => __('O assistente responde seus clientes a qualquer hora, usando só o que você ensinou.'), 'benefit' => __('Nenhum cliente fica sem resposta.')],
        ['icon' => 'document', 'title' => __('Orçamentos'), 'text' => __('Monte orçamentos com seus serviços e preços e envie pelo WhatsApp.'), 'benefit' => __('Orçamento pronto em segundos.')],
        ['icon' => 'calendar', 'title' => __('Agenda'), 'text' => __('Os serviços marcados aparecem na agenda, com dia, horário e endereço do cliente.'), 'benefit' => __('Você sabe onde precisa estar a cada dia.')],
        ['icon' => 'clipboard-check', 'title' => __('Ordens de serviço'), 'text' => __('Registre o que foi feito, adicione fotos e marque o serviço como concluído.'), 'benefit' => __('Cada serviço fica no histórico do cliente.')],
        ['icon' => 'users', 'title' => __('Clientes'), 'text' => __('Quem fala com você no WhatsApp vira cliente, com conversas, orçamentos e serviços juntos.'), 'benefit' => __('Você lembra de tudo sobre cada cliente.')],
        ['icon' => 'chart-bar', 'title' => __('Financeiro e relatórios'), 'text' => __('Anote pagamentos e gastos e veja quanto entrou e quanto falta receber no mês.'), 'benefit' => __('Você sabe como o mês está indo.')],
    ];
@endphp

<section id="recursos" aria-labelledby="recursos-titulo" class="scroll-mt-16 py-20 lg:py-28">
    <div class="mx-auto w-full max-w-6xl px-4 lg:px-8">
        @include('partials.landing.heading', [
            'id' => 'recursos-titulo',
            'eyebrow' => __('Recursos'),
            'heading' => __('Tudo o que seu negócio precisa, num lugar só'),
            'lead' => __('Do primeiro "oi" no WhatsApp até o pagamento do serviço.'),
        ])

        <ul class="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($features as $index => $feature)
                <li x-data="landingReveal" style="transition-delay: {{ ($index % 3) * 90 }}ms" class="group flex flex-col gap-3 rounded-card border border-line bg-surface p-6 transition-shadow hover:shadow-float">
                    <span class="grid size-11 place-items-center rounded-control bg-brand text-white">
                        <x-icon :name="$feature['icon']" class="size-5" />
                    </span>
                    <span class="text-lg font-semibold text-ink">{{ $feature['title'] }}</span>
                    <span class="text-sm text-muted">{{ $feature['text'] }}</span>
                    <span class="mt-auto flex items-center gap-2 border-t border-line pt-3 text-sm font-medium text-success">
                        <x-icon name="check-circle" class="size-5" />
                        {{ $feature['benefit'] }}
                    </span>
                </li>
            @endforeach
        </ul>
    </div>
</section>
