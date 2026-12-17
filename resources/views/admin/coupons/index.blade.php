{{-- Cupons do admin: lista com busca, situação, usos e validade; desativar/reativar (com confirmação) e "Criar parecido". --}}
<x-layouts::admin title="Cupons">
    <a href="{{ route('admin.inicio') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-muted hover:text-ink">
        <x-icon name="chevron-left" class="size-4" /> Início
    </a>
    <div class="mt-2 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold text-ink">Cupons</h1>
            <p class="mt-1 text-muted">{{ $coupons->total() }} {{ $coupons->total() === 1 ? 'cupom' : 'cupons' }}</p>
        </div>
        <x-button :href="route('admin.cupons.create')" icon="plus">Novo cupom</x-button>
    </div>

    @if (session('admin_status'))
        <p class="mt-4 rounded-control bg-success-soft px-4 py-3 font-semibold text-success" role="status">{{ session('admin_status') }}</p>
    @endif
    @if (session('admin_error') || $errors->any())
        <p class="mt-4 rounded-control bg-danger-soft px-4 py-3 font-semibold text-danger" role="alert">{{ session('admin_error') ?? $errors->first() }}</p>
    @endif

    <p class="mt-4 flex items-start gap-2 rounded-control bg-info-soft px-4 py-3 text-sm text-ink">
        <x-icon name="info" class="mt-0.5 size-5 text-info" />
        <span>Depois de criado, o desconto, a duração, o limite e a validade de um cupom não mudam (regra do Stripe). Para mudar, desative o cupom e use "Criar parecido".</span>
    </p>

    <form method="GET" action="{{ route('admin.cupons.index') }}" class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-[1fr_auto] sm:items-end" role="search">
        <x-input label="Buscar" name="busca" :value="$search" icon="search" placeholder="Código ou observação" />
        <x-button type="submit" icon="search">Buscar</x-button>
    </form>

    <x-card class="mt-6" :padding="false">
        @forelse ($coupons as $coupon)
            <div class="flex flex-col gap-3 border-b border-line px-4 py-4 last:border-b-0 lg:flex-row lg:items-center lg:gap-4" data-admin-coupon="{{ $coupon->code }}">
                <div class="min-w-0 lg:flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="font-mono text-lg font-bold text-ink">{{ $coupon->code }}</p>
                        @if (! $coupon->active)
                            <x-badge tone="neutral">Desativado</x-badge>
                        @elseif ($coupon->isExpired())
                            <x-badge tone="danger">Vencido</x-badge>
                        @elseif ($coupon->isExhausted())
                            <x-badge tone="warning">Esgotado</x-badge>
                        @else
                            <x-badge tone="success">Ativo</x-badge>
                        @endif
                    </div>
                    @if ($coupon->notes)
                        <p class="mt-0.5 truncate text-sm text-muted">{{ $coupon->notes }}</p>
                    @endif
                    <label class="mt-2 block text-xs text-muted">
                        Link para enviar ao cliente
                        <input type="text" readonly value="{{ url('/').'/?cupom='.$coupon->code }}" onfocus="this.select()" class="mt-0.5 block min-h-9 w-full rounded-control border border-line bg-background px-2 font-mono text-sm text-ink" data-admin-coupon-link>
                    </label>
                </div>
                <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm sm:grid-cols-4 lg:w-[34rem]">
                    <div><dt class="text-muted">Desconto</dt><dd class="font-semibold text-ink">{{ $coupon->discountLabel() }}</dd></div>
                    <div><dt class="text-muted">Duração</dt><dd class="font-semibold text-ink">{{ $coupon->durationLabel() }}</dd></div>
                    <div><dt class="text-muted">Usos</dt><dd class="font-semibold text-ink">{{ $coupon->usageLabel() }}</dd></div>
                    <div><dt class="text-muted">Válido até</dt><dd class="font-semibold text-ink">{{ $coupon->expires_at?->timezone('America/Sao_Paulo')->format('d/m/Y') ?? 'Sem validade' }}</dd></div>
                </dl>
                <div class="flex flex-wrap items-start gap-2 lg:w-56 lg:justify-end">
                    <x-button :href="route('admin.cupons.create', ['parecido' => $coupon->id])" variant="secondary" size="sm" icon="plus">Criar parecido</x-button>
                    <details class="group">
                        <summary class="inline-flex min-h-9 cursor-pointer list-none items-center rounded-control px-3 text-sm font-semibold text-brand hover:bg-brand-soft">
                            {{ $coupon->active ? 'Desativar' : 'Reativar' }}
                        </summary>
                        <form method="POST" action="{{ route($coupon->active ? 'admin.cupons.desativar' : 'admin.cupons.reativar', $coupon) }}" class="mt-2 flex flex-col gap-2 rounded-control border border-line bg-surface p-3" data-admin-action="{{ $coupon->active ? 'deactivate' : 'activate' }}">
                            @csrf
                            <label class="flex items-center gap-2 text-sm text-ink">
                                <input type="checkbox" name="confirmar" value="1" class="size-5 rounded border-line text-brand" required>
                                {{ $coupon->active ? 'Sim, desativar '.$coupon->code : 'Sim, reativar '.$coupon->code }}
                            </label>
                            <x-button type="submit" size="sm" :variant="$coupon->active ? 'danger' : 'primary'">{{ $coupon->active ? 'Desativar' : 'Reativar' }}</x-button>
                        </form>
                    </details>
                </div>
            </div>
        @empty
            <div class="px-4 py-8 text-center">
                <p class="text-muted">{{ $search !== '' ? 'Nenhum cupom encontrado.' : 'Nenhum cupom criado ainda.' }}</p>
                @if ($search === '')
                    <x-button :href="route('admin.cupons.create')" icon="plus" class="mt-3">Criar o primeiro cupom</x-button>
                @endif
            </div>
        @endforelse
    </x-card>

    @if ($coupons->hasPages())
        <nav class="mt-4 flex items-center justify-between gap-3" aria-label="Páginas">
            @if ($coupons->onFirstPage())
                <span></span>
            @else
                <x-button :href="$coupons->previousPageUrl()" variant="secondary" size="sm" icon="chevron-left">Anterior</x-button>
            @endif
            <span class="text-sm text-muted">Página {{ $coupons->currentPage() }} de {{ $coupons->lastPage() }}</span>
            @if ($coupons->hasMorePages())
                <x-button :href="$coupons->nextPageUrl()" variant="secondary" size="sm" icon-right="chevron-right">Próxima</x-button>
            @else
                <span></span>
            @endif
        </nav>
    @endif
</x-layouts::admin>
