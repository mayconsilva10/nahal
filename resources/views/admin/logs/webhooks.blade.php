{{-- Falhas de webhooks: avisos do Stripe e do WhatsApp recusados ou que deram erro, com filtro por origem e período. --}}
<x-layouts::admin title="Logs · Falhas de webhooks">
    @include('admin.logs._tabs')

    <form method="GET" action="{{ route('admin.logs.webhooks') }}" class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_auto_auto_auto] lg:items-end" role="search">
        <x-select label="Origem" name="origem" :options="['stripe' => 'Stripe', 'whatsapp' => 'WhatsApp']" placeholder="Todas" :value="$source" />
        <x-input label="De" name="de" type="date" :value="$from" />
        <x-input label="Até" name="ate" type="date" :value="$until" />
        <x-button type="submit" icon="search">Filtrar</x-button>
    </form>

    @if ($errors->any())
        <p class="mt-4 rounded-control bg-danger-soft px-4 py-3 font-semibold text-danger" role="alert">{{ $errors->first() }}</p>
    @endif

    <p class="mt-4 text-sm text-muted">{{ $failures->total() }} {{ $failures->total() === 1 ? 'falha' : 'falhas' }}</p>

    <x-card class="mt-3" :padding="false">
        @forelse ($failures as $failure)
            <div class="flex flex-col gap-1 border-b border-line px-4 py-3 last:border-b-0 sm:flex-row sm:items-start sm:justify-between sm:gap-4" data-admin-webhook-failure="{{ $failure->source }}">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <x-badge :tone="$failure->source === 'stripe' ? 'info' : 'success'">{{ $failure->source === 'stripe' ? 'Stripe' : 'WhatsApp' }}</x-badge>
                        @if ($failure->event_type)
                            <span class="font-mono text-sm text-ink">{{ $failure->event_type }}</span>
                        @endif
                        @if ($failure->event_id)
                            <span class="font-mono text-xs text-muted">{{ $failure->event_id }}</span>
                        @endif
                    </div>
                    <p class="mt-1 break-words text-sm text-ink">{{ $failure->reason }}</p>
                    @if ($failure->payload)
                        <details class="mt-1">
                            <summary class="cursor-pointer text-sm font-semibold text-brand">Conteúdo recebido</summary>
                            <pre class="mt-2 max-h-60 overflow-auto rounded-control bg-background p-3 text-xs text-ink">{{ \Illuminate\Support\Str::limit($failure->payload, 5000) }}</pre>
                        </details>
                    @endif
                </div>
                <p class="shrink-0 text-sm text-muted">{{ $failure->created_at->format('d/m/Y H:i') }}</p>
            </div>
        @empty
            <p class="px-4 py-8 text-center text-muted">Nenhuma falha de webhook.</p>
        @endforelse
    </x-card>

    @include('admin.logs._pagination', ['paginator' => $failures])
</x-layouts::admin>
