{{-- Pedidos dos titulares (LGPD/RGPD): "Baixar meus dados" e "Apagar minha conta", com filtro por tipo e período. --}}
<x-layouts::admin title="Logs · Pedidos de dados">
    @include('admin.logs._tabs')

    <p class="mt-4 text-sm text-muted">Os dois pedidos são atendidos na hora, pelo próprio cliente. Esta lista é a prova de cada pedido.</p>

    <form method="GET" action="{{ route('admin.logs.pedidos') }}" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_auto_auto_auto] lg:items-end" role="search">
        <x-select label="Tipo" name="tipo" :options="['baixar' => 'Baixou os dados', 'apagar' => 'Apagou a conta']" placeholder="Todos" :value="$type" />
        <x-input label="De" name="de" type="date" :value="$from" />
        <x-input label="Até" name="ate" type="date" :value="$until" />
        <x-button type="submit" icon="search">Filtrar</x-button>
    </form>

    @if ($errors->any())
        <p class="mt-4 rounded-control bg-danger-soft px-4 py-3 font-semibold text-danger" role="alert">{{ $errors->first() }}</p>
    @endif

    <p class="mt-4 text-sm text-muted">{{ $requests->total() }} {{ $requests->total() === 1 ? 'pedido' : 'pedidos' }}</p>

    <x-card class="mt-3" :padding="false">
        @forelse ($requests as $dataRequest)
            @php
                $isDeletion = $dataRequest->action === 'privacy.account_deleted';
                $organization = $dataRequest->target;
                $organizationName = $organization?->name ?? ($dataRequest->data['organization_name'] ?? 'Cliente #'.$dataRequest->target_id);
                $requester = $dataRequest->user?->email ?? ($dataRequest->data['requested_by'] ?? null);
            @endphp
            <div class="flex flex-col gap-1 border-b border-line px-4 py-3 last:border-b-0 sm:flex-row sm:items-start sm:justify-between sm:gap-4" data-admin-data-request="{{ $isDeletion ? 'apagar' : 'baixar' }}">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <x-badge :tone="$isDeletion ? 'danger' : 'info'">{{ $isDeletion ? 'Apagou a conta' : 'Baixou os dados' }}</x-badge>
                        @if ($organization)
                            <a href="{{ route('admin.clientes.show', $organization->getKey()) }}" class="truncate font-semibold text-ink hover:underline">{{ $organizationName }}</a>
                        @else
                            <span class="truncate font-semibold text-ink">{{ $organizationName }}</span>
                        @endif
                    </div>
                    <p class="mt-1 truncate text-sm text-muted">
                        {{ $requester ?? 'Pessoa não identificada' }}@if ($dataRequest->ip_address) · {{ $dataRequest->ip_address }}@endif
                    </p>
                    @if ($isDeletion)
                        <p class="mt-1 text-sm text-ink">
                            Tudo foi apagado. {{ $dataRequest->data['users_deleted'] ?? 0 }} {{ ($dataRequest->data['users_deleted'] ?? 0) === 1 ? 'usuário' : 'usuários' }},
                            {{ $dataRequest->data['subscriptions_cancelled'] ?? 0 }} {{ ($dataRequest->data['subscriptions_cancelled'] ?? 0) === 1 ? 'plano cancelado' : 'planos cancelados' }} no Stripe.
                        </p>
                    @endif
                </div>
                <p class="shrink-0 text-sm text-muted">{{ $dataRequest->created_at->format('d/m/Y H:i') }}</p>
            </div>
        @empty
            <p class="px-4 py-8 text-center text-muted">Nenhum pedido encontrado.</p>
        @endforelse
    </x-card>

    @include('admin.logs._pagination', ['paginator' => $requests])
</x-layouts::admin>
