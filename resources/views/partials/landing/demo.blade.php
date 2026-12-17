{{-- Demonstração: maquete da tela inicial do aplicativo (conversas, agenda de hoje e o mês), só ilustrativa. --}}
@php
    $menu = [
        ['icon' => 'home', 'label' => __('Início')],
        ['icon' => 'chat', 'label' => __('Conversas')],
        ['icon' => 'calendar', 'label' => __('Agenda')],
        ['icon' => 'document', 'label' => __('Orçamentos')],
        ['icon' => 'banknotes', 'label' => __('Financeiro')],
    ];

    $conversations = [
        ['name' => 'Juliana', 'text' => __('Combinado! Sábado às 9h está marcado.'), 'time' => '21:47'],
        ['name' => 'Marcos', 'text' => __('Marcado! Amanhã às 8h o eletricista vai até você.'), 'time' => '23:14'],
        ['name' => 'Carla', 'text' => __('Visita marcada! Até amanhã.'), 'time' => '14:02'],
    ];

    $agenda = [
        ['time' => '09:00', 'service' => __('Limpeza de split'), 'client' => 'Juliana'],
        ['time' => '14:00', 'service' => __('Visita técnica'), 'client' => 'Carla'],
        ['time' => '16:30', 'service' => __('Instalação de tomada'), 'client' => 'Marcos'],
    ];

    $months = [40, 55, 48, 70, 62, 85];

    $highlights = [
        ['icon' => 'chat', 'text' => __('Veja cada conversa e o que o assistente respondeu.')],
        ['icon' => 'calendar', 'text' => __('Saiba o que tem para fazer hoje, com horário e cliente.')],
        ['icon' => 'chart-bar', 'text' => __('Acompanhe quanto entrou e quantos serviços você fez.')],
    ];
@endphp

<section id="demonstracao" aria-labelledby="demonstracao-titulo" class="scroll-mt-16 border-y border-line bg-surface py-20 lg:py-28">
    <div class="mx-auto w-full max-w-6xl px-4 lg:px-8">
        @include('partials.landing.heading', [
            'id' => 'demonstracao-titulo',
            'eyebrow' => __('Por dentro do NahalFlow'),
            'heading' => __('Seu dia organizado numa tela só'),
            'lead' => __('Ao abrir o NahalFlow, você vê as conversas, os serviços de hoje e como está o mês.'),
        ])

        <div x-data="landingReveal" class="mt-12 overflow-hidden rounded-2xl border border-line bg-background shadow-float" role="img" aria-label="{{ __('Exemplo da tela inicial do NahalFlow') }}">
            <div class="flex items-center gap-1.5 border-b border-line bg-surface px-4 py-3" aria-hidden="true">
                <span class="size-2.5 rounded-full bg-line"></span>
                <span class="size-2.5 rounded-full bg-line"></span>
                <span class="size-2.5 rounded-full bg-line"></span>
            </div>
            <div class="flex" aria-hidden="true">
                <div class="hidden w-48 shrink-0 flex-col gap-1 border-r border-line bg-surface p-3 md:flex">
                    <x-logo class="mb-3 px-2" />
                    @foreach ($menu as $index => $item)
                        <span @class(['flex items-center gap-2.5 rounded-control px-2 py-2 text-sm', 'bg-brand-soft font-semibold text-ink' => $index === 0, 'text-muted' => $index !== 0])>
                            <x-icon :name="$item['icon']" class="size-4" />
                            {{ $item['label'] }}
                        </span>
                    @endforeach
                </div>

                <div class="flex min-w-0 flex-1 flex-col gap-4 p-4 lg:p-6">
                    <div>
                        <p class="text-lg font-bold text-ink">{{ __('Bom dia') }}!</p>
                        <p class="text-sm text-muted">{{ __('Aqui está o resumo do seu negócio.') }}</p>
                    </div>

                    <div class="grid gap-4 lg:grid-cols-3">
                        {{-- Conversas --}}
                        <div class="rounded-card bg-surface p-4 shadow-card">
                            <p class="flex items-center gap-2 text-sm font-semibold text-ink"><x-icon name="chat" class="size-4" />{{ __('Conversas') }}</p>
                            <ul class="mt-3 flex flex-col divide-y divide-line">
                                @foreach ($conversations as $conversation)
                                    <li class="flex items-start gap-3 py-2.5">
                                        <span class="grid size-8 shrink-0 place-items-center rounded-full bg-brand-soft text-xs font-semibold text-ink">{{ mb_substr($conversation['name'], 0, 1) }}</span>
                                        <span class="min-w-0 flex-1">
                                            <span class="flex items-center justify-between gap-2 text-sm font-semibold text-ink">{{ $conversation['name'] }}<span class="text-xs font-normal text-muted">{{ $conversation['time'] }}</span></span>
                                            <span class="block truncate text-xs text-muted">{{ $conversation['text'] }}</span>
                                            <span class="mt-1 inline-flex items-center gap-1 rounded-full bg-success-soft px-1.5 py-0.5 text-[0.625rem] font-semibold text-success"><x-icon name="sparkles" class="size-3" />{{ __('Respondido pelo assistente') }}</span>
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>

                        {{-- Agenda de hoje --}}
                        <div class="rounded-card bg-surface p-4 shadow-card">
                            <p class="flex items-center gap-2 text-sm font-semibold text-ink"><x-icon name="calendar" class="size-4" />{{ __('Hoje na agenda') }}</p>
                            <ul class="mt-3 flex flex-col gap-2">
                                @foreach ($agenda as $appointment)
                                    <li class="flex items-center gap-3 rounded-control border border-line px-3 py-2.5">
                                        <span class="text-sm font-semibold text-ink tabular-nums">{{ $appointment['time'] }}</span>
                                        <span class="h-8 w-px bg-line"></span>
                                        <span class="min-w-0">
                                            <span class="block truncate text-sm font-medium text-ink">{{ $appointment['service'] }}</span>
                                            <span class="block truncate text-xs text-muted">{{ $appointment['client'] }}</span>
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>

                        {{-- O mês --}}
                        <div class="flex flex-col rounded-card bg-surface p-4 shadow-card">
                            <p class="flex items-center gap-2 text-sm font-semibold text-ink"><x-icon name="chart-bar" class="size-4" />{{ __('Este mês') }}</p>
                            <div class="mt-3 grid grid-cols-2 gap-2">
                                <span class="rounded-control bg-background px-3 py-2">
                                    <span class="block text-2xl font-bold text-ink tabular-nums">24</span>
                                    <span class="block text-xs text-muted">{{ __('Serviços feitos') }}</span>
                                </span>
                                <span class="rounded-control bg-background px-3 py-2">
                                    <span class="block text-2xl font-bold text-ink tabular-nums">31</span>
                                    <span class="block text-xs text-muted">{{ __('Orçamentos enviados') }}</span>
                                </span>
                            </div>
                            <p class="mt-4 text-xs text-muted">{{ __('Quanto entrou em cada mês') }}</p>
                            <div class="mt-2 flex h-20 items-end gap-2">
                                @foreach ($months as $index => $height)
                                    <span @class(['flex-1 rounded-t', 'bg-success' => $loop->last, 'bg-brand-soft' => ! $loop->last]) style="height: {{ $height }}%"></span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <ul class="mt-10 grid gap-6 md:grid-cols-3">
            @foreach ($highlights as $highlight)
                <li class="flex items-start gap-3 text-sm text-muted">
                    <x-icon :name="$highlight['icon']" class="mt-0.5 size-5 text-ink" />
                    {{ $highlight['text'] }}
                </li>
            @endforeach
        </ul>
    </div>
</section>
