{{-- Pagamentos do admin: total recebido no mês por moeda, falhas de pagamento e todas as cobranças, com link para o Stripe. --}}
@use('App\Enums\ChargeStatus')
@use('App\Support\Admin\StripeDashboard')
@use('App\Support\Formatter')

@php
    $formatAmount = fn (int $cents, string $currency): string => Formatter::subscriptionPrice($cents / 100, strtoupper($currency), 'BR');
    $monthLabel = ucfirst($month->locale('pt_BR')->translatedFormat('F \d\e Y'));
@endphp

<x-layouts::admin title="Pagamentos">
    <a href="{{ route('admin.inicio') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-muted hover:text-ink">
        <x-icon name="chevron-left" class="size-4" /> Início
    </a>
    <div class="mt-2 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-ink">Pagamentos</h1>
            <p class="mt-1 text-muted">Cobranças do plano feitas pelo Stripe.</p>
            <a href="{{ route('admin.custos.index', ['mes' => $month->format('Y-m')]) }}" class="mt-2 inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline" data-link-custos>
                Ver custos e margem <x-icon name="chevron-right" class="size-4" />
            </a>
        </div>

        <nav class="flex items-center gap-1 rounded-control border border-line bg-surface p-1" aria-label="Mês">
            <a href="{{ route('admin.pagamentos.index', ['mes' => $previousMonth]) }}" class="grid size-10 place-items-center rounded-full text-brand hover:bg-brand-soft" aria-label="Mês anterior" data-mes-anterior>
                <x-icon name="chevron-left" class="size-5" />
            </a>
            <p class="min-w-36 text-center font-semibold text-ink" data-mes>{{ $monthLabel }}</p>
            @if ($nextMonth)
                <a href="{{ route('admin.pagamentos.index', ['mes' => $nextMonth]) }}" class="grid size-10 place-items-center rounded-full text-brand hover:bg-brand-soft" aria-label="Próximo mês" data-proximo-mes>
                    <x-icon name="chevron-right" class="size-5" />
                </a>
            @else
                <span class="size-10" aria-hidden="true"></span>
            @endif
        </nav>
    </div>

    @if (StripeDashboard::isTestMode())
        <p class="mt-4 rounded-control bg-brand-soft px-4 py-2 text-sm text-brand">Stripe em modo de teste: os links abrem o painel de teste.</p>
    @endif

    <section class="mt-6" aria-labelledby="recebido">
        <h2 id="recebido" class="text-lg font-bold text-ink">Recebido no mês</h2>
        <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-3">
            @forelse ($receivedByCurrency as $total)
                <x-card data-admin-total="{{ strtoupper($total->currency) }}">
                    <p class="text-sm font-semibold text-muted">{{ strtoupper($total->currency) }}</p>
                    <p class="mt-1 text-2xl font-bold text-ink tabular-nums">{{ $formatAmount((int) $total->total, $total->currency) }}</p>
                    <p class="text-sm text-muted">{{ $total->charges }} {{ (int) $total->charges === 1 ? 'cobrança paga' : 'cobranças pagas' }}</p>
                </x-card>
            @empty
                <x-card class="sm:col-span-3">
                    <p class="text-center text-muted">Nenhum pagamento recebido neste mês.</p>
                </x-card>
            @endforelse
        </div>
    </section>

    <section class="mt-8" aria-labelledby="falhas">
        <h2 id="falhas" class="text-lg font-bold text-ink">Falhas de pagamento <span class="text-muted">({{ $failures->count() }})</span></h2>
        <x-card class="mt-3" :padding="false">
            @forelse ($failures as $failure)
                <div class="flex flex-col gap-1 border-b border-line px-4 py-3 last:border-b-0 sm:flex-row sm:items-center sm:justify-between" data-admin-failure="{{ $failure->id }}">
                    <div class="min-w-0">
                        <a href="{{ route('admin.clientes.show', $failure->organization_id) }}" class="truncate font-semibold text-ink hover:underline">{{ $failure->organization?->name }}</a>
                        <p class="text-sm text-muted">{{ $failure->charged_at->format('d/m/Y H:i') }}</p>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="font-semibold text-danger tabular-nums">{{ $formatAmount($failure->amount, $failure->currency) }}</span>
                        <a href="{{ StripeDashboard::invoiceUrl($failure->stripe_invoice_id) }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline">
                            Ver no Stripe <x-icon name="link" class="size-4" />
                        </a>
                    </div>
                </div>
            @empty
                <p class="px-4 py-6 text-center text-muted">Nenhuma falha de pagamento neste mês.</p>
            @endforelse
        </x-card>
    </section>

    <section class="mt-8" aria-labelledby="cobrancas">
        <h2 id="cobrancas" class="text-lg font-bold text-ink">Todas as cobranças <span class="text-muted">({{ $charges->total() }})</span></h2>
        <x-card class="mt-3" :padding="false">
            @forelse ($charges as $charge)
                <div class="flex flex-col gap-2 border-b border-line px-4 py-3 last:border-b-0 lg:flex-row lg:items-center lg:gap-4" data-admin-charge="{{ $charge->id }}">
                    <div class="min-w-0 lg:flex-1">
                        <a href="{{ route('admin.clientes.show', $charge->organization_id) }}" class="truncate font-semibold text-ink hover:underline">{{ $charge->organization?->name }}</a>
                        <p class="text-sm text-muted">{{ $charge->charged_at->format('d/m/Y H:i') }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3 lg:justify-end">
                        @if ($charge->status === ChargeStatus::Paid)
                            <x-badge tone="success">Pago</x-badge>
                        @else
                            <x-badge tone="danger">Recusado</x-badge>
                        @endif
                        <span class="min-w-24 font-semibold text-ink tabular-nums lg:text-right">{{ $formatAmount($charge->amount, $charge->currency) }}</span>
                        @if ($charge->discount_amount > 0)
                            <span class="text-xs text-muted">desconto {{ $formatAmount($charge->discount_amount, $charge->currency) }}</span>
                        @endif
                        @if ($charge->coupon)
                            <x-badge tone="neutral" data-admin-charge-coupon="{{ $charge->coupon->code }}">Cupom {{ $charge->coupon->code }}</x-badge>
                        @endif
                        <a href="{{ StripeDashboard::invoiceUrl($charge->stripe_invoice_id) }}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline">
                            Ver no Stripe <x-icon name="link" class="size-4" />
                        </a>
                    </div>
                </div>
            @empty
                <p class="px-4 py-6 text-center text-muted">Nenhuma cobrança neste mês.</p>
            @endforelse
        </x-card>
    </section>

    @if ($charges->hasPages())
        <nav class="mt-4 flex items-center justify-between gap-3" aria-label="Páginas">
            @if ($charges->onFirstPage())
                <span></span>
            @else
                <x-button :href="$charges->previousPageUrl()" variant="secondary" size="sm" icon="chevron-left">Anterior</x-button>
            @endif
            <span class="text-sm text-muted">Página {{ $charges->currentPage() }} de {{ $charges->lastPage() }}</span>
            @if ($charges->hasMorePages())
                <x-button :href="$charges->nextPageUrl()" variant="secondary" size="sm" icon-right="chevron-right">Próxima</x-button>
            @else
                <span></span>
            @endif
        </nav>
    @endif
</x-layouts::admin>
