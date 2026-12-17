<?php

use App\Support\Agenda\AppointmentBooker;
use App\Support\Demo\AppointmentRepository;
use App\Support\Demo\ClientRepository;
use App\Support\Demo\ServiceOrderRepository;
use App\Support\ServiceOrderWorkflow;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Detalhe do compromisso (§7.6): data e horário, cliente, serviço, endereço, observações e situação
 * (confirmar, concluir, remarcar ou cancelar).
 *
 * Quando o assistente marcou, remarcou ou desmarcou pelo WhatsApp, mostra o que ele fez e a frase do cliente,
 * com "Está certo" e "Desfazer".
 */
new class extends Component
{
    public int $appointmentId;

    public ?string $notice = null;

    /**
     * Ao marcar o atendimento como feito, concluir também a ordem de serviço ligada.
     */
    public bool $completeServiceOrder = true;

    public function mount(int $appointment): void
    {
        app(AppointmentRepository::class)->findOrFail($appointment);

        $this->appointmentId = $appointment;
        $this->notice = session('appointment_notice');
    }

    public function confirm(AppointmentRepository $appointments): void
    {
        $this->applyAction($appointments, 'confirm', __('Compromisso confirmado com o cliente.'));
    }

    /**
     * Marca o atendimento como feito. Se houver ordem de serviço aberta ligada, ela é concluída junto
     * (ou fica "Em andamento", se o prestador disser que o serviço continua).
     */
    public function complete(ServiceOrderWorkflow $workflow): void
    {
        if (! $this->can('complete')) {
            return;
        }

        $this->refresh($workflow->completeAppointment($this->appointmentId, $this->completeServiceOrder));
    }

    /**
     * Cancela o compromisso. Se houver ordem de serviço ligada, ela volta a esperar uma data.
     */
    public function cancel(AppointmentRepository $appointments, ServiceOrderRepository $serviceOrders): void
    {
        if (! $this->can('cancel')) {
            return;
        }

        $appointments->changeStatus($this->appointmentId, 'cancel');
        $orderId = $this->appointment['service_order_id'] ?? null;
        $notice = __('Compromisso cancelado. O horário ficou livre.');

        if ($orderId && $serviceOrders->find($orderId) !== null && $serviceOrders->find($orderId)['status'] === 'Agendado') {
            $serviceOrders->unschedule($orderId);
            $notice .= ' '.__('A ordem de serviço #:id voltou para “Aguardando execução”.', ['id' => $orderId]);
        }

        $this->refresh($notice);
    }

    /**
     * O prestador conferiu o que o assistente fez na agenda.
     */
    public function confirmAssistantAction(AppointmentRepository $appointments): void
    {
        if (! AppointmentRepository::awaitsReview($this->appointment)) {
            return;
        }

        $appointments->confirmAssistantAction($this->appointmentId);
        $this->refresh(__('Pronto, conferido.'));
    }

    /**
     * O assistente entendeu errado: desfaz a marcação, a remarcação ou a desmarcação.
     */
    public function undoAssistantAction(AppointmentBooker $booker): void
    {
        if (! AppointmentRepository::awaitsReview($this->appointment)) {
            return;
        }

        $this->refresh($booker->undo($this->appointmentId));
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function appointment(): array
    {
        return app(AppointmentRepository::class)->findOrFail($this->appointmentId);
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function client(): ?array
    {
        return $this->appointment['client_id'] === null ? null : app(ClientRepository::class)->find((int) $this->appointment['client_id']);
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function serviceOrder(): ?array
    {
        $id = $this->appointment['service_order_id'] ?? null;

        return $id ? app(ServiceOrderRepository::class)->find($id) : null;
    }

    /**
     * Ordem de serviço ligada que ainda não terminou (para perguntar se ela também foi concluída).
     *
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function openServiceOrder(): ?array
    {
        return app(ServiceOrderWorkflow::class)->linkedOpenOrder($this->appointment);
    }

    /**
     * Compromissos que se chocam com este (só para compromissos ativos).
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function conflicts(): Collection
    {
        $appointment = $this->appointment;

        if (in_array($appointment['status'], ['Cancelado', 'Concluído'], true)) {
            return collect();
        }

        return app(AppointmentRepository::class)->conflictsFor($appointment['starts_at'], (int) $appointment['duration_minutes'], $appointment['id']);
    }

    public function can(string $action): bool
    {
        return in_array($action, AppointmentRepository::availableActions($this->appointment), true);
    }

    public function render(): mixed
    {
        return $this->view()->title(__('Compromisso de :client', ['client' => $this->appointment['client_name']]));
    }

    private function applyAction(AppointmentRepository $appointments, string $action, string $notice): void
    {
        if (! $this->can($action)) {
            return;
        }

        $appointments->changeStatus($this->appointmentId, $action);
        $this->refresh($notice);
    }

    private function refresh(string $notice): void
    {
        unset($this->appointment, $this->serviceOrder, $this->openServiceOrder, $this->conflicts);
        $this->notice = $notice;
    }
};
?>

@php
    $appointment = $this->appointment;
    $client = $this->client;
    $endsAt = \App\Support\Demo\AppointmentRepository::endsAt($appointment);
    $actions = \App\Support\Demo\AppointmentRepository::availableActions($appointment);
    $phoneWaId = $client ? \App\Support\Phone::waId($client['phone']) : null;
@endphp

<div>
    <x-page-header :title="__('Compromisso')" :subtitle="ucfirst(\App\Support\Formatter::weekday($appointment['starts_at'])).', '.\App\Support\Formatter::date($appointment['starts_at'])" :back="route('agenda.index', ['dia' => $appointment['starts_at']->toDateString()])" />

    @if ($notice)
        <p class="mb-4 flex items-start gap-2 rounded-control bg-success-soft px-3 py-2 text-sm text-success" role="status">
            <x-icon name="check-circle" class="mt-0.5 size-4 shrink-0" />
            {{ $notice }}
        </p>
    @endif

    @if (\App\Support\Demo\AppointmentRepository::awaitsReview($appointment))
        <x-card class="mb-4 border border-info/30 bg-info-soft/40" data-revisar-ia>
            <div class="flex items-start gap-3">
                <span class="grid size-10 shrink-0 place-items-center rounded-full bg-info-soft text-info"><x-icon name="sparkles" class="size-5" /></span>
                <div class="min-w-0 flex-1">
                    <p class="font-semibold text-ink">{{ \App\Support\Agenda\AppointmentBooker::describeAction($appointment) }}</p>
                    @if (! empty($appointment['assistant_evidence']))
                        <p class="mt-0.5 text-sm text-ink">{{ __(':name escreveu: “:text”', ['name' => strtok($appointment['client_name'], ' '), 'text' => $appointment['assistant_evidence']]) }}</p>
                    @endif
                    <p class="mt-1 text-sm text-muted">{{ __('Está certo? Se o assistente entendeu errado, desfaça e avise o cliente.') }}</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <x-button size="sm" icon="check" wire:click="confirmAssistantAction" wire:loading.attr="disabled" data-confirmar-ia>{{ __('Está certo') }}</x-button>
                        <x-button size="sm" variant="secondary" icon="arrow-path" wire:click="undoAssistantAction" wire:loading.attr="disabled" data-desfazer-ia>{{ __('Desfazer') }}</x-button>
                        @if (! empty($appointment['conversation_id']))
                            <x-button size="sm" variant="ghost" icon="chat" :href="route('mensagens.show', $appointment['conversation_id'])">{{ __('Ver conversa') }}</x-button>
                        @endif
                    </div>
                </div>
            </div>
        </x-card>
    @endif

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start lg:gap-6">
        <div class="min-w-0 space-y-4">
            <x-card class="space-y-4">
                <div class="flex items-start gap-3">
                    <span class="grid size-12 shrink-0 place-items-center rounded-full bg-brand-soft text-brand"><x-icon name="calendar" /></span>
                    <div class="min-w-0 flex-1">
                        <p class="text-xl font-bold whitespace-nowrap text-ink sm:text-2xl" data-horario>{{ \App\Support\Formatter::time($appointment['starts_at']) }} – {{ \App\Support\Formatter::time($endsAt) }}</p>
                        <p class="text-sm text-muted">{{ \App\Support\Formatter::date($appointment['starts_at']) }} · {{ \App\Support\Demo\AppointmentRepository::durationLabel((int) $appointment['duration_minutes']) }}</p>
                        <span class="mt-1 block sm:hidden"><x-badge>{{ __($appointment['status']) }}</x-badge></span>
                        @if (! empty($appointment['booked_by_assistant']))
                            <span class="mt-1 inline-block"><x-badge tone="info" icon="sparkles" data-marcado-ia>{{ __('Marcado pelo assistente') }}</x-badge></span>
                        @endif
                    </div>
                    <span class="hidden shrink-0 sm:block"><x-badge data-situacao>{{ __($appointment['status']) }}</x-badge></span>
                </div>

                @if ($this->conflicts->isNotEmpty())
                    <div class="rounded-control bg-warning-soft px-3 py-2 text-sm text-warning-strong" role="note" data-conflito-horario>
                        <p class="flex items-start gap-2 font-semibold"><x-icon name="alert" class="mt-0.5 size-4 shrink-0" /> {{ __('Horário em conflito') }}</p>
                        @foreach ($this->conflicts as $conflict)
                            <p class="mt-1">{{ __('Bate com :service (:client) das :start às :end.', ['service' => $conflict['service'], 'client' => $conflict['client_name'], 'start' => \App\Support\Formatter::time($conflict['starts_at']), 'end' => \App\Support\Formatter::time(\App\Support\Demo\AppointmentRepository::endsAt($conflict))]) }}</p>
                        @endforeach
                    </div>
                @endif

                <dl class="divide-y divide-line">
                    <div class="flex gap-3 py-3">
                        <x-icon name="wrench" class="mt-0.5 size-5 shrink-0 text-muted" />
                        <div>
                            <dt class="text-xs text-muted">{{ __('Serviço') }}</dt>
                            <dd class="font-semibold text-ink">{{ $appointment['service'] }}</dd>
                        </div>
                    </div>
                    <div class="flex gap-3 py-3">
                        <x-icon name="map-pin" class="mt-0.5 size-5 shrink-0 text-muted" />
                        <div>
                            <dt class="text-xs text-muted">{{ __('Endereço') }}</dt>
                            <dd class="font-semibold text-ink">{{ $appointment['address'] ?: __('A combinar com o cliente') }}</dd>
                        </div>
                    </div>
                    <div class="flex gap-3 py-3">
                        <x-icon name="document" class="mt-0.5 size-5 shrink-0 text-muted" />
                        <div>
                            <dt class="text-xs text-muted">{{ __('Observações') }}</dt>
                            <dd @class(['text-ink' => $appointment['notes'], 'text-muted' => ! $appointment['notes']])>{{ $appointment['notes'] ?: __('Nenhuma observação.') }}</dd>
                        </div>
                    </div>
                </dl>
            </x-card>

            {{-- Cliente --}}
            <x-card :padding="false">
                @php($clientUrl = $client ? route('clientes.show', $client['id']) : null)
                <a @if ($clientUrl) href="{{ $clientUrl }}" @endif class="flex items-center gap-3 p-4 hover:bg-background" data-cliente>
                    <x-avatar :name="$appointment['client_name']" />
                    <span class="min-w-0 flex-1">
                        <span class="block text-xs text-muted">{{ __('Cliente') }}</span>
                        <span class="block truncate font-semibold text-ink">{{ $appointment['client_name'] }}</span>
                        @if ($client)
                            <span class="block truncate text-sm text-muted">{{ $client['phone'] }}</span>
                        @endif
                    </span>
                    @if ($clientUrl)
                        <x-icon name="chevron-right" class="size-5 text-muted" />
                    @endif
                </a>
                @if ($phoneWaId)
                    <div class="grid grid-cols-2 gap-2 border-t border-line p-3">
                        <x-button variant="secondary" :href="\App\Support\Phone::callLink($phoneWaId)" icon="phone">{{ __('Ligar') }}</x-button>
                        <a href="{{ \App\Support\Phone::whatsAppLink($phoneWaId) }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-control bg-success-soft px-4 text-sm font-semibold text-success hover:bg-success/15" data-atalho="whatsapp">
                            <x-icon name="whatsapp" class="size-5" /> WhatsApp
                        </a>
                    </div>
                @endif
            </x-card>

            @if ($this->serviceOrder)
                <x-card :padding="false">
                    <a href="{{ route('ordens-de-servico.show', $this->serviceOrder['id']) }}" class="flex items-center gap-3 p-4 hover:bg-background" data-ordem-servico>
                        <span class="grid size-11 shrink-0 place-items-center rounded-full bg-success-soft text-success"><x-icon name="clipboard-check" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-semibold text-ink">{{ __('Ordem de serviço #:id', ['id' => $this->serviceOrder['id']]) }}</span>
                            <span class="block truncate text-sm text-muted">{{ $this->serviceOrder['service'] }}</span>
                        </span>
                        <x-badge>{{ __($this->serviceOrder['status']) }}</x-badge>
                    </a>
                </x-card>
            @endif
        </div>

        {{-- Situação e ações --}}
        <div class="lg:sticky lg:top-6">
            <x-card class="space-y-3" data-acoes>
                <h2 class="font-semibold text-ink">{{ __('O que fazer agora') }}</h2>
                <p class="text-sm text-muted">
                    @switch($appointment['status'])
                        @case('Agendado')
                            {{ __('Combine com o cliente e marque como confirmado.') }}
                            @break
                        @case('Confirmado')
                            {{ __('Cliente confirmou.') }} {{ in_array('complete', $actions, true) ? __('Depois do atendimento, marque como feito.') : __('É só ir no dia e horário marcados.') }}
                            @break
                        @case('Concluído')
                            {{ __('Atendimento feito. Ele fica no histórico do cliente.') }}
                            @break
                        @default
                            {{ __('Compromisso cancelado. Se o cliente quiser outro dia, remarque.') }}
                    @endswitch
                </p>

                @if (in_array('confirm', $actions, true))
                    <x-button size="lg" block icon="check" wire:click="confirm" wire:loading.attr="disabled" wire:target="confirm">{{ __('Cliente confirmou') }}</x-button>
                @endif
                @if (in_array('complete', $actions, true))
                    <x-button :variant="in_array('confirm', $actions, true) ? 'secondary' : 'primary'" :size="in_array('confirm', $actions, true) ? 'md' : 'lg'" block icon="check-circle" x-on:click="$dispatch('open-modal', 'concluir-compromisso')">{{ __('Atendimento feito') }}</x-button>
                @endif
                @if (in_array('reschedule', $actions, true))
                    <x-button :variant="$appointment['status'] === 'Cancelado' ? 'primary' : 'secondary'" :size="$appointment['status'] === 'Cancelado' ? 'lg' : 'md'" block icon="calendar" :href="route('agenda.edit', $appointment['id'])">{{ __('Remarcar') }}</x-button>
                @endif
                @if (in_array('cancel', $actions, true))
                    <x-button variant="ghost" size="sm" block icon="x" x-on:click="$dispatch('open-modal', 'cancelar-compromisso')">{{ __('Cancelar compromisso') }}</x-button>
                @endif
            </x-card>
        </div>
    </div>

    <x-modal name="concluir-compromisso" :title="__('O atendimento foi feito?')" :description="__(':service para :client.', ['service' => $appointment['service'], 'client' => $appointment['client_name']])" icon="check-circle" variant="success" :confirm-label="__('Sim, foi feito')" :cancel-label="__('Voltar')" confirm-action="complete">
        @if ($this->openServiceOrder)
            <label class="flex min-h-11 cursor-pointer items-start gap-3 rounded-control border border-line p-3" data-concluir-ordem>
                <input type="checkbox" wire:model="completeServiceOrder" class="mt-0.5 size-5 shrink-0 rounded border-line accent-brand">
                <span class="text-sm">
                    <span class="block font-semibold text-ink">{{ __('O serviço terminou') }}</span>
                    <span class="block text-muted">{{ __('Conclui também a ordem de serviço #:id. Desmarque se ainda falta voltar lá.', ['id' => $this->openServiceOrder['id']]) }}</span>
                </span>
            </label>
        @endif
    </x-modal>

    <x-modal name="cancelar-compromisso" :title="__('Cancelar este compromisso?')" :description="__('O horário das :time fica livre. Avise :name pelo WhatsApp.', ['time' => \App\Support\Formatter::time($appointment['starts_at']), 'name' => strtok($appointment['client_name'], ' ')])" icon="alert" variant="danger" :confirm-label="__('Cancelar compromisso')" :cancel-label="__('Voltar')" confirm-action="cancel" />
</div>
