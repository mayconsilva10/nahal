{{-- Ficha do cliente no admin: dados, plano, uso do ciclo, usuários, ações (com confirmação) e o histórico de ações. --}}
@use('App\Enums\PlanStatus')
@use('App\Support\Localization')

@php
    $pauseReason = $organization->planPauseReason();
    $date = fn ($value) => $value?->timezone('America/Sao_Paulo')->format('d/m/Y H:i') ?? '—';
    $details = [
        'País' => (Localization::country($organization->country)['name'] ?? $organization->country).' ('.$organization->country.')',
        'Idioma' => $organization->assistant_locale,
        'Moeda' => $organization->currency,
        'Fuso' => $organization->timezone,
        'E-mail' => $organization->email ?: '—',
        'Telefone' => $organization->phone ?: '—',
        'Cadastro' => $date($organization->created_at),
        'Cliente no Stripe' => $organization->stripe_id ?: '—',
    ];
@endphp

<x-layouts::admin :title="$organization->name">
    <a href="{{ route('admin.clientes.index') }}" class="inline-flex items-center gap-1 text-sm font-semibold text-muted hover:text-ink">
        <x-icon name="chevron-left" class="size-4" /> Clientes
    </a>
    <h1 class="mt-2 text-2xl font-bold text-ink">{{ $organization->name }}</h1>

    @if (session('admin_status'))
        <p class="mt-4 rounded-control bg-success-soft px-4 py-3 font-semibold text-success" role="status">{{ session('admin_status') }}</p>
    @endif
    @if (session('admin_error') || $errors->any())
        <p class="mt-4 rounded-control bg-danger-soft px-4 py-3 font-semibold text-danger" role="alert">{{ session('admin_error') ?? $errors->first() }}</p>
    @endif

    <div class="mt-6 grid grid-cols-1 gap-4 lg:grid-cols-3">
        <x-card class="lg:col-span-2">
            <h2 class="text-lg font-bold text-ink">Plano</h2>
            <div class="mt-3 flex flex-wrap items-center gap-2">
                @if ($pauseReason !== null)
                    <x-badge tone="danger">Pausado</x-badge>
                    <span class="text-sm text-muted">{{ $pauseReason->adminLabel() }}@if ($organization->plan_paused_at) desde {{ $date($organization->plan_paused_at) }}@endif</span>
                @elseif ($organization->plan_status === PlanStatus::Trial)
                    <x-badge tone="info">Teste grátis</x-badge>
                    <span class="text-sm text-muted">{{ $organization->trialDaysLeft() }} {{ $organization->trialDaysLeft() === 1 ? 'dia' : 'dias' }} · termina em {{ $date($organization->trial_ends_at) }}</span>
                @else
                    <x-badge tone="success">Ativo</x-badge>
                @endif
            </div>

            <dl class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                <div class="rounded-control bg-background p-3">
                    <dt class="text-sm text-muted">Conversas do ciclo</dt>
                    <dd @class(['text-lg font-bold', 'text-danger' => $conversationCount > $conversationLimit, 'text-ink' => $conversationCount <= $conversationLimit])>{{ $conversationCount }}/{{ $conversationLimit }}</dd>
                </div>
                <div class="rounded-control bg-background p-3">
                    <dt class="text-sm text-muted">Ciclo termina em</dt>
                    <dd class="text-lg font-bold text-ink">{{ $date($cycleEndsAt) }}</dd>
                </div>
            </dl>

            <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                @foreach ($details as $label => $value)
                    <div class="flex justify-between gap-3 border-b border-line py-1.5">
                        <dt class="text-muted">{{ $label }}</dt>
                        <dd class="truncate text-right font-semibold text-ink">{{ $value }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-card>

        <x-card>
            <h2 class="text-lg font-bold text-ink">Ações</h2>
            <div class="mt-3 flex flex-col gap-4">
                @if ($actions->canExtendTrial($organization))
                    <form method="POST" action="{{ route('admin.clientes.estender-teste', $organization) }}" class="flex flex-col gap-3 rounded-control border border-line p-3" data-admin-action="extend-trial">
                        @csrf
                        <x-input label="Estender o teste em quantos dias?" name="dias" type="number" min="1" :max="$maxExtraTrialDays" value="7" icon="clock" />
                        <label class="flex items-center gap-2 text-sm text-ink">
                            <input type="checkbox" name="confirmar" value="1" class="size-5 rounded border-line text-brand" required>
                            Sim, quero estender o teste
                        </label>
                        <x-button type="submit" icon="clock" block>Estender teste</x-button>
                    </form>
                @endif

                @if ($actions->canPause($organization))
                    <form method="POST" action="{{ route('admin.clientes.pausar', $organization) }}" class="flex flex-col gap-3 rounded-control border border-line p-3" data-admin-action="pause">
                        @csrf
                        <p class="text-sm text-muted">O assistente para de responder no WhatsApp. Os dados ficam guardados e o Stripe não muda.</p>
                        <label class="flex items-center gap-2 text-sm text-ink">
                            <input type="checkbox" name="confirmar" value="1" class="size-5 rounded border-line text-danger" required>
                            Sim, quero pausar
                        </label>
                        <x-button type="submit" variant="danger" icon="pause" block>Pausar assistente</x-button>
                    </form>
                @endif

                @if ($organization->plan_status === PlanStatus::Paused)
                    @if ($actions->canReactivate($organization))
                        <form method="POST" action="{{ route('admin.clientes.reativar', $organization) }}" class="flex flex-col gap-3 rounded-control border border-line p-3" data-admin-action="reactivate">
                            @csrf
                            <p class="text-sm text-muted">Volta ao {{ $actions->hasLiveSubscription($organization) ? 'plano pago' : 'teste grátis' }}.</p>
                            <label class="flex items-center gap-2 text-sm text-ink">
                                <input type="checkbox" name="confirmar" value="1" class="size-5 rounded border-line text-brand" required>
                                Sim, quero reativar
                            </label>
                            <x-button type="submit" variant="secondary" icon="arrow-path" block>Reativar assistente</x-button>
                        </form>
                    @else
                        <p class="text-sm text-muted">Para reativar, estenda o teste (o cliente não tem plano pago).</p>
                    @endif
                @endif
            </div>
        </x-card>
    </div>

    <section class="mt-8 grid grid-cols-1 gap-4 lg:grid-cols-2">
        <div>
            <h2 class="text-lg font-bold text-ink">Usuários</h2>
            <x-card class="mt-3" :padding="false">
                @forelse ($organization->users as $user)
                    <div class="border-b border-line px-4 py-3 last:border-b-0">
                        <p class="font-semibold text-ink">{{ $user->name }}</p>
                        <p class="truncate text-sm text-muted">{{ $user->email }} · {{ $user->locale }}</p>
                    </div>
                @empty
                    <p class="px-4 py-6 text-center text-muted">Nenhum usuário.</p>
                @endforelse
            </x-card>
        </div>

        <div>
            <h2 class="text-lg font-bold text-ink">Ações registradas</h2>
            <x-card class="mt-3" :padding="false">
                @forelse ($logs as $log)
                    <div class="flex flex-col gap-0.5 border-b border-line px-4 py-3 last:border-b-0 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <p class="font-semibold text-ink">{{ $log->action }}</p>
                            <p class="truncate text-sm text-muted">{{ $log->user?->email ?? 'Sistema' }}</p>
                        </div>
                        <p class="shrink-0 text-sm text-muted">{{ $date($log->created_at) }}</p>
                    </div>
                @empty
                    <p class="px-4 py-6 text-center text-muted">Nenhuma ação neste cliente.</p>
                @endforelse
            </x-card>
        </div>
    </section>
</x-layouts::admin>
