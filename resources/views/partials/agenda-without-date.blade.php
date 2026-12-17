{{-- Agenda: ordens de serviço aprovadas que ainda esperam uma data. Recebe $orders. --}}
<aside aria-labelledby="titulo-sem-data" class="space-y-2" data-sem-data>
    <h2 id="titulo-sem-data" class="flex items-center gap-2 text-sm font-semibold text-ink">
        <x-icon name="clipboard-check" class="size-5 text-warning-strong" />
        {{ __('Serviços aprovados sem data') }}
        @if ($orders->isNotEmpty())
            <x-badge tone="warning">{{ $orders->count() }}</x-badge>
        @endif
    </h2>

    @forelse ($orders as $order)
        <x-card class="space-y-2" wire:key="sem-data-{{ $order['id'] }}" data-ordem-sem-data="{{ $order['id'] }}">
            <div class="min-w-0">
                <p class="font-semibold text-ink">{{ $order['service'] }}</p>
                <p class="truncate text-sm text-muted">{{ $order['client_name'] }} · <a href="{{ route('ordens-de-servico.show', $order['id']) }}" class="font-semibold text-brand underline">{{ __('OS #:id', ['id' => $order['id']]) }}</a></p>
            </div>
            <x-button variant="secondary" size="sm" block :href="route('agenda.create', ['ordem' => $order['id']])" icon="calendar">{{ __('Agendar') }}</x-button>
        </x-card>
    @empty
        <p class="rounded-card bg-surface p-4 text-sm text-muted shadow-card">{{ __('Nenhum serviço esperando data. Quando um orçamento for aprovado, ele aparece aqui para você agendar.') }}</p>
    @endforelse
</aside>
