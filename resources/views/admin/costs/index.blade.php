{{-- Custos do admin: consumo de IA e templates do WhatsApp por organização no mês, custo estimado (config) e margem. --}}
@use('App\Support\Formatter')

@php
    $formatMoney = fn (float $amount): string => Formatter::subscriptionPrice($amount, $currency, 'BR');
    $formatNumber = fn (int $value): string => number_format($value, 0, ',', '.');
    $formatUnitCost = fn (float $amount): string => rtrim(rtrim(number_format($amount, 4, ',', '.'), '0'), ',');
    $monthLabel = ucfirst($month->locale('pt_BR')->translatedFormat('F \d\e Y'));
    $summary = [
        ['label' => 'Custo estimado', 'value' => $formatMoney($totals['cost']), 'key' => 'custo', 'tone' => 'text-ink'],
        ['label' => 'Recebido', 'value' => $formatMoney($totals['received']), 'key' => 'recebido', 'tone' => 'text-ink'],
        ['label' => 'Margem', 'value' => $formatMoney($totals['margin']), 'key' => 'margem', 'tone' => $totals['margin'] < 0 ? 'text-danger' : 'text-success'],
    ];
@endphp

<x-layouts::admin title="Custos">
    <a href="{{ route('admin.pagamentos.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-muted hover:text-ink">
        <x-icon name="chevron-left" class="size-4" /> Pagamentos
    </a>
    <div class="mt-2 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-ink">Custos</h1>
            <p class="mt-1 text-muted">IA e mensagens prontas do WhatsApp por cliente, com a margem do mês.</p>
        </div>

        <nav class="flex items-center gap-1 rounded-control border border-line bg-surface p-1" aria-label="Mês">
            <a href="{{ route('admin.custos.index', ['mes' => $previousMonth]) }}" class="grid size-10 place-items-center rounded-full text-brand hover:bg-brand-soft" aria-label="Mês anterior" data-mes-anterior>
                <x-icon name="chevron-left" class="size-5" />
            </a>
            <p class="min-w-36 text-center font-semibold text-ink" data-mes>{{ $monthLabel }}</p>
            @if ($nextMonth)
                <a href="{{ route('admin.custos.index', ['mes' => $nextMonth]) }}" class="grid size-10 place-items-center rounded-full text-brand hover:bg-brand-soft" aria-label="Próximo mês" data-proximo-mes>
                    <x-icon name="chevron-right" class="size-5" />
                </a>
            @else
                <span class="size-10" aria-hidden="true"></span>
            @endif
        </nav>
    </div>

    <section class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-3" aria-label="Resumo do mês">
        @foreach ($summary as $item)
            <x-card data-admin-resumo="{{ $item['key'] }}">
                <p class="text-sm font-semibold text-muted">{{ $item['label'] }}</p>
                <p class="mt-1 text-2xl font-bold tabular-nums {{ $item['tone'] }}">{{ $item['value'] }}</p>
            </x-card>
        @endforeach
    </section>

    <p class="mt-3 text-sm text-muted" data-admin-custo-unitario>
        Estimativa em {{ $currency }}: {{ $currency }} {{ $formatUnitCost($unitCosts['ai_call']) }} por chamada de IA e
        {{ $currency }} {{ $formatUnitCost($unitCosts['whatsapp_template']) }} por template. O recebido em outras moedas é convertido pela cotação da configuração.
    </p>

    <section class="mt-8" aria-labelledby="por-cliente">
        <h2 id="por-cliente" class="text-lg font-bold text-ink">Por cliente <span class="text-muted">({{ $rows->count() }})</span></h2>
        <x-card class="mt-3" :padding="false">
            @forelse ($rows as $row)
                <div class="flex flex-col gap-2 border-b border-line px-4 py-3 last:border-b-0 lg:flex-row lg:items-center lg:gap-4" data-admin-custo="{{ $row['organization']->id }}">
                    <div class="min-w-0 lg:flex-1">
                        <a href="{{ route('admin.clientes.show', $row['organization']->id) }}" class="truncate font-semibold text-ink hover:underline">{{ $row['organization']->name }}</a>
                        <p class="text-sm text-muted">
                            {{ $formatNumber($row['ai_calls']) }} {{ $row['ai_calls'] === 1 ? 'chamada de IA' : 'chamadas de IA' }}
                            ({{ $formatNumber($row['ai_tokens']) }} tokens) ·
                            {{ $formatNumber($row['templates']) }} {{ $row['templates'] === 1 ? 'template' : 'templates' }}
                        </p>
                    </div>
                    <dl class="grid grid-cols-3 gap-3 text-sm lg:w-96">
                        <div>
                            <dt class="text-muted">Custo</dt>
                            <dd class="font-semibold text-ink tabular-nums">{{ $formatMoney($row['cost']) }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted">Recebido</dt>
                            <dd class="font-semibold text-ink tabular-nums">{{ $formatMoney($row['received']) }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted">Margem</dt>
                            <dd class="font-semibold tabular-nums {{ $row['margin'] < 0 ? 'text-danger' : 'text-success' }}">{{ $formatMoney($row['margin']) }}</dd>
                        </div>
                    </dl>
                </div>
            @empty
                <p class="px-4 py-6 text-center text-muted">Nenhum custo nem pagamento neste mês.</p>
            @endforelse
        </x-card>
    </section>
</x-layouts::admin>
