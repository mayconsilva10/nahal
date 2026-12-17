<?php

use App\Support\Demo\AppointmentRepository;
use App\Support\Demo\ClientRepository;
use App\Support\Demo\ServiceOrderRepository;
use App\Support\Demo\ServiceRepository;
use App\Support\Formatter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Novo compromisso e remarcação (§7.6): cliente, serviço, data, horário, duração, endereço e observações,
 * com aviso de conflito de horário (e horários livres sugeridos) antes de salvar.
 *
 * Ao criar, aceita ?dia=AAAA-MM-DD, ?cliente= e ?ordem= (agendar uma ordem de serviço aprovada sem data).
 */
new class extends Component
{
    public const OTHER_SERVICE = '__outro';

    public ?int $appointmentId = null;

    public ?int $serviceOrderId = null;

    public string $clientId = '';

    public string $service = '';

    public string $customService = '';

    public string $date = '';

    public string $time = '';

    public int $duration = 60;

    public string $address = '';

    public string $notes = '';

    public bool $allowConflict = false;

    public string $originalStatus = 'Agendado';

    public ?string $originalStartsAt = null;

    public function mount(?int $appointment = null): void
    {
        if ($appointment === null) {
            $this->prefillFromQuery();

            return;
        }

        $record = app(AppointmentRepository::class)->findOrFail($appointment);

        if (! AppointmentRepository::isEditable($record)) {
            session()->flash('appointment_notice', __('Compromisso concluído não pode ser remarcado.'));
            $this->redirectRoute('agenda.show', $appointment);

            return;
        }

        $this->appointmentId = $appointment;
        $this->serviceOrderId = $record['service_order_id'] ?? null;
        $this->originalStatus = $record['status'];
        $this->originalStartsAt = $record['starts_at']->format('Y-m-d H:i');
        $this->clientId = (string) $record['client_id'];
        $this->service = $record['service'];
        $this->date = $record['starts_at']->toDateString();
        $this->time = $record['starts_at']->format('H:i');
        $this->duration = (int) $record['duration_minutes'];
        $this->address = (string) $record['address'];
        $this->notes = (string) ($record['notes'] ?? '');
    }

    public function updatedClientId(): void
    {
        $client = $this->client;
        $this->address = $client === null ? '' : ClientRepository::fullAddress($client);
        $this->resetValidation('clientId');
    }

    public function updatedService(): void
    {
        $catalogService = app(ServiceRepository::class)->active()->firstWhere('name', $this->service);

        if ($catalogService !== null) {
            $this->duration = AppointmentRepository::minutesFromServiceDuration($catalogService['duration']);
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['date', 'time', 'duration'], true)) {
            $this->allowConflict = false;
            $this->resetValidation(['date', 'time']);
        }
    }

    public function useAddress(string $address): void
    {
        $this->address = $address;
    }

    /**
     * Usa um horário livre sugerido.
     */
    public function useSlot(string $time): void
    {
        if (preg_match('/^\d{2}:\d{2}$/', $time)) {
            $this->time = $time;
            $this->allowConflict = false;
            $this->resetValidation(['date', 'time']);
        }
    }

    public function save(AppointmentRepository $appointments, ServiceOrderRepository $serviceOrders): void
    {
        $clients = $this->clients();

        $this->validate(
            [
                'clientId' => ['required', 'integer'],
                'service' => ['required', 'string'],
                'customService' => $this->service === self::OTHER_SERVICE ? ['required', 'string', 'min:3', 'max:120'] : ['nullable'],
                'date' => ['required', 'date_format:Y-m-d'],
                'time' => ['required', 'date_format:H:i'],
                'duration' => ['required', 'in:'.implode(',', array_keys(AppointmentRepository::DURATIONS))],
                'address' => ['nullable', 'string', 'max:160'],
                'notes' => ['nullable', 'string', 'max:500'],
            ],
            [
                'clientId.required' => __('Escolha o cliente do atendimento.'),
                'service.required' => __('Escolha o serviço.'),
                'customService.required' => __('Escreva qual é o serviço.'),
                'date.required' => __('Escolha o dia.'),
                'date.date_format' => __('Escolha um dia válido.'),
                'time.required' => __('Escolha o horário.'),
                'time.date_format' => __('Use o formato 08:30.'),
            ],
            [
                'clientId' => __('cliente'),
                'service' => __('serviço'),
                'customService' => __('serviço'),
                'date' => __('dia'),
                'time' => __('horário'),
                'duration' => __('duração'),
                'address' => __('endereço'),
                'notes' => __('observações'),
            ],
        );

        $client = $clients->find((int) $this->clientId);

        if ($client === null) {
            $this->addError('clientId', __('Cliente não encontrado. Escolha outro.'));

            return;
        }

        $startsAt = $this->startsAt;
        $changedTime = $this->originalStartsAt !== $startsAt->format('Y-m-d H:i');

        if ($changedTime && $startsAt->lessThan(\App\Support\Localization::now())) {
            $this->addError('time', __('Esse horário já passou. Escolha um dia e horário a partir de agora.'));

            return;
        }

        $needsFreeTime = $this->appointmentId === null || $changedTime || $this->originalStatus === 'Cancelado';

        if ($needsFreeTime && $this->conflicts->isNotEmpty() && ! $this->allowConflict) {
            $this->addError('time', __('Esse horário já está ocupado. Escolha um horário livre ou marque "Agendar mesmo assim".'));

            return;
        }

        $status = match (true) {
            $this->appointmentId === null, $this->originalStatus === 'Cancelado' => 'Agendado',
            $this->originalStatus === 'Confirmado' && $changedTime => 'Agendado',
            default => $this->originalStatus,
        };

        $record = [
            'client_id' => $client['id'],
            'client_name' => $client['name'],
            'service' => $this->serviceName(),
            'address' => trim($this->address) === '' ? null : trim($this->address),
            'starts_at' => $startsAt->toMutable(),
            'duration_minutes' => $this->duration,
            'status' => $status,
            'notes' => trim($this->notes) === '' ? null : trim($this->notes),
            'service_order_id' => $this->serviceOrderId,
        ];

        if ($this->appointmentId !== null) {
            $record['id'] = $this->appointmentId;
        }

        $saved = $appointments->save($record);

        if ($this->serviceOrderId !== null && $serviceOrders->find($this->serviceOrderId) !== null) {
            $serviceOrders->schedule($this->serviceOrderId, $startsAt->toMutable());
        }

        $when = Formatter::dateTime($saved['starts_at']);

        session()->flash('appointment_notice', match (true) {
            $this->appointmentId === null => __('Compromisso marcado para :when. Avise :name pelo WhatsApp.', ['when' => $when, 'name' => strtok($client['name'], ' ')]),
            $this->originalStatus === 'Cancelado' => __('Compromisso remarcado para :when.', ['when' => $when]),
            $this->originalStatus === 'Confirmado' && $changedTime => __('Horário alterado para :when. Confirme de novo com o cliente.', ['when' => $when]),
            default => __('Alterações salvas.'),
        });

        $this->redirectRoute('agenda.show', $saved['id']);
    }

    /**
     * Data e hora escolhidas (nulo enquanto estiverem incompletas ou inválidas).
     */
    #[Computed]
    public function startsAt(): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date) || ! preg_match('/^\d{2}:\d{2}$/', $this->time)) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d H:i', $this->date.' '.$this->time, \App\Support\Localization::organizationTimezone());
        } catch (\Throwable) {
            return null;
        }

        return $date && $date->format('Y-m-d H:i') === $this->date.' '.$this->time ? $date : null;
    }

    /**
     * Compromissos que se chocam com o horário escolhido.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function conflicts(): Collection
    {
        return $this->startsAt === null
            ? collect()
            : app(AppointmentRepository::class)->conflictsFor($this->startsAt, $this->duration, $this->appointmentId);
    }

    /**
     * Horários livres do dia escolhido, para sugerir quando há conflito.
     *
     * @return list<string>
     */
    #[Computed]
    public function freeSlots(): array
    {
        return $this->startsAt === null
            ? []
            : app(AppointmentRepository::class)->freeSlots($this->startsAt->startOfDay(), $this->duration, $this->appointmentId);
    }

    /**
     * Outros compromissos do dia escolhido (para o prestador ver como o dia está).
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function dayAppointments(): Collection
    {
        return $this->startsAt === null
            ? collect()
            : app(AppointmentRepository::class)->forDay($this->startsAt)
                ->reject(fn (array $appointment): bool => $appointment['status'] === 'Cancelado' || $appointment['id'] === $this->appointmentId)
                ->values();
    }

    /**
     * Clientes cadastrados (os reais, com o WhatsApp conectado; os fictícios, na demonstração).
     */
    private function clients(): ClientRepository
    {
        return app(ClientRepository::class);
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function clientOptions(): array
    {
        return $this->clients()->all()
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->mapWithKeys(fn (array $client): array => [(string) $client['id'] => $client['name']])
            ->all();
    }

    /**
     * Serviços ativos do catálogo (mais o serviço atual, se não estiver no catálogo) e "Outro serviço".
     *
     * @return array<string, string>
     */
    #[Computed]
    public function serviceOptions(): array
    {
        $names = app(ServiceRepository::class)->active()->pluck('name');

        if ($this->service !== '' && $this->service !== self::OTHER_SERVICE && ! $names->contains($this->service)) {
            $names->prepend($this->service);
        }

        return $names->mapWithKeys(fn (string $name): array => [$name => $name])->all() + [self::OTHER_SERVICE => __('Outro serviço...')];
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function client(): ?array
    {
        return $this->clientId === '' ? null : $this->clients()->find((int) $this->clientId);
    }

    /**
     * Endereços cadastrados do cliente (principal e outros), para escolher com um toque.
     *
     * @return list<array{label: string, address: string}>
     */
    #[Computed]
    public function clientAddresses(): array
    {
        $client = $this->client;

        if ($client === null) {
            return [];
        }

        return collect([['label' => 'Principal', ...$client], ...($client['other_addresses'] ?? [])])
            ->map(fn (array $place): array => ['label' => (string) ($place['label'] ?: __('Outro endereço')), 'address' => ClientRepository::fullAddress($place)])
            ->filter(fn (array $place): bool => $place['address'] !== '')
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function serviceOrder(): ?array
    {
        return $this->serviceOrderId === null ? null : app(ServiceOrderRepository::class)->find($this->serviceOrderId);
    }

    public function serviceName(): string
    {
        return $this->service === self::OTHER_SERVICE ? trim($this->customService) : $this->service;
    }

    public function render(): mixed
    {
        return $this->view()->title($this->appointmentId === null ? __('Novo compromisso') : __('Remarcar compromisso'));
    }

    private function prefillFromQuery(): void
    {
        $appointments = app(AppointmentRepository::class);
        $orderId = (int) request()->query('ordem', 0);
        $order = $orderId > 0 ? app(ServiceOrderRepository::class)->find($orderId) : null;

        if ($order !== null) {
            $existing = $appointments->forServiceOrder($order['id'])->first();

            if ($existing !== null) {
                session()->flash('appointment_notice', __('Este serviço já está na agenda. Se precisar, remarque por aqui.'));
                $this->redirectRoute('agenda.show', $existing['id']);

                return;
            }

            $this->serviceOrderId = $order['id'];
            $this->clientId = (string) $order['client_id'];
            $this->service = $order['service'];
            $this->address = (string) ($order['address'] ?? '');
            $catalogService = app(ServiceRepository::class)->active()->firstWhere('name', $order['service']);
            $this->duration = AppointmentRepository::minutesFromServiceDuration($catalogService['duration'] ?? null);
        } else {
            $clientId = (int) request()->query('cliente', 0);

            if ($clientId > 0 && ($client = $this->clients()->find($clientId)) !== null) {
                $this->clientId = (string) $clientId;
                $this->address = ClientRepository::fullAddress($client);
                $catalogService = $client['interest'] ? app(ServiceRepository::class)->active()->firstWhere('name', $client['interest']) : null;

                if ($catalogService !== null) {
                    $this->service = $catalogService['name'];
                    $this->duration = AppointmentRepository::minutesFromServiceDuration($catalogService['duration']);
                }
            }
        }

        $day = CarbonImmutable::today(\App\Support\Localization::organizationTimezone());
        $requestedDay = (string) request()->query('dia', '');

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $requestedDay)) {
            try {
                $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $requestedDay, \App\Support\Localization::organizationTimezone());
                $day = $parsed && ! $parsed->lessThan(CarbonImmutable::today(\App\Support\Localization::organizationTimezone())) ? $parsed : $day;
            } catch (\Throwable) {
                // Dia inválido: fica hoje.
            }
        }

        $firstFree = $appointments->freeSlots($day, $this->duration, limit: 1)[0] ?? null;

        if ($firstFree === null && $day->isToday()) {
            $day = $day->addDay();
            $firstFree = $appointments->freeSlots($day, $this->duration, limit: 1)[0] ?? null;
        }

        $this->date = $day->toDateString();
        $this->time = $firstFree ?? '08:00';
    }
};
?>

@php
    $startsAt = $this->startsAt;
    $conflicts = $this->conflicts;
    $order = $this->serviceOrder;
@endphp

<div>
    <x-page-header
        :title="$appointmentId === null ? __('Novo compromisso') : ($originalStatus === 'Cancelado' ? __('Remarcar compromisso') : __('Alterar compromisso'))"
        :subtitle="$appointmentId === null ? __('O ServiceFlow avisa se o horário já estiver ocupado') : __('Compromisso #:id', ['id' => $appointmentId])"
        :back="$appointmentId === null ? route('agenda.index') : route('agenda.show', $appointmentId)"
    />

    @if ($order)
        <p class="mb-4 flex items-start gap-2 rounded-control bg-info-soft px-3 py-2 text-sm text-info" role="note" data-agendando-ordem>
            <x-icon name="clipboard-check" class="mt-0.5 size-4 shrink-0" />
            <span>{{ __('Agendando a ordem de serviço #:id (:service). Ao salvar, ela fica como “Agendado”.', ['id' => $order['id'], 'service' => $order['service']]) }}</span>
        </p>
    @endif

    @if ($originalStatus === 'Confirmado')
        <p class="mb-4 flex items-start gap-2 rounded-control bg-warning-soft px-3 py-2 text-sm text-warning-strong" role="note">
            <x-icon name="info" class="mt-0.5 size-4 shrink-0" />
            {{ __('O cliente já confirmou este horário. Se mudar o dia ou a hora, combine de novo com ele.') }}
        </p>
    @endif

    <form wire:submit="save" novalidate class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start lg:gap-6">
        <div class="min-w-0 space-y-4">
            <x-card class="space-y-4">
                <h2 class="font-semibold text-ink">{{ __('Atendimento') }}</h2>
                <x-select :label="__('Cliente')" wire:model.live="clientId" :options="$this->clientOptions" :placeholder="__('Escolha o cliente')" icon="user" required />
                @if (! $this->client)
                    <p class="-mt-2 text-sm text-muted">{{ __('Cliente novo?') }} <a href="{{ route('clientes.create') }}" class="font-semibold text-brand underline">{{ __('Cadastre primeiro') }}</a> {{ __('e volte aqui.') }}</p>
                @endif

                <x-select :label="__('Serviço')" wire:model.live="service" :options="$this->serviceOptions" :placeholder="__('Escolha o serviço')" icon="wrench" required />
                @if ($service === $this::OTHER_SERVICE)
                    <x-input :label="__('Qual serviço?')" wire:model="customService" :placeholder="__('Ex.: visita para avaliação')" required />
                @endif
            </x-card>

            <x-card class="space-y-4">
                <h2 class="font-semibold text-ink">{{ __('Quando') }}</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input type="date" :label="__('Dia')" wire:model.live="date" :min="\App\Support\Localization::now()->toDateString()" icon="calendar" required />
                    <x-input type="time" :label="__('Horário')" wire:model.live.debounce.400ms="time" step="300" icon="clock" required />
                </div>
                <x-select :label="__('Duração')" wire:model.live="duration" :options="collect(\App\Support\Demo\AppointmentRepository::DURATIONS)->map(fn (string $label): string => __($label))->all()" icon="clock" />

                @if ($startsAt)
                    <p class="text-sm text-muted" data-periodo-escolhido>
                        {{ ucfirst(\App\Support\Formatter::weekday($startsAt)) }}, {{ __(':date, das :start às :end.', ['date' => \App\Support\Formatter::date($startsAt), 'start' => \App\Support\Formatter::time($startsAt), 'end' => \App\Support\Formatter::time($startsAt->addMinutes($duration))]) }}
                    </p>
                @endif

                @if ($startsAt && ! app(\App\Support\Demo\AppointmentRepository::class)->isWithinWorkingHours($startsAt, $duration))
                    <p class="flex items-start gap-2 rounded-control bg-background px-3 py-2 text-sm text-muted" role="note" data-fora-do-expediente>
                        <x-icon name="clock" class="mt-0.5 size-4 shrink-0" />
                        <span>{{ __('Fora do seu horário de trabalho. Pode marcar mesmo assim.') }} <a href="{{ route('agenda.hours') }}" class="font-semibold text-brand underline-offset-2 hover:underline">{{ __('Ver seus horários') }}</a></span>
                    </p>
                @endif

                {{-- Conflito de horário --}}
                @if ($conflicts->isNotEmpty())
                    <div class="space-y-3 rounded-control border border-warning/40 bg-warning-soft/60 p-3" role="alert" data-conflito-horario>
                        <p class="flex items-start gap-2 font-semibold text-warning-strong">
                            <x-icon name="alert" class="mt-0.5 size-5 shrink-0" />
                            {{ trans_choice('Esse horário bate com outro compromisso|Esse horário bate com :count compromissos', $conflicts->count()) }}
                        </p>
                        <ul class="space-y-1 text-sm text-ink">
                            @foreach ($conflicts as $conflict)
                                <li wire:key="conflito-{{ $conflict['id'] }}" data-conflito-com="{{ $conflict['id'] }}">
                                    {{ __('Você já tem :service com :client das :start às :end.', ['service' => $conflict['service'], 'client' => $conflict['client_name'], 'start' => \App\Support\Formatter::time($conflict['starts_at']), 'end' => \App\Support\Formatter::time(\App\Support\Demo\AppointmentRepository::endsAt($conflict))]) }}
                                </li>
                            @endforeach
                        </ul>
                        @if (count($this->freeSlots) > 0)
                            <div>
                                <p class="mb-2 text-sm text-muted">{{ __('Horários livres neste dia:') }}</p>
                                <div class="flex flex-wrap gap-2">
                                    @foreach ($this->freeSlots as $slot)
                                        <x-button variant="secondary" size="sm" wire:click="useSlot('{{ $slot }}')" data-horario-livre="{{ $slot }}">{{ $slot }}</x-button>
                                    @endforeach
                                </div>
                            </div>
                        @else
                            <p class="text-sm text-muted">{{ __('Não há outro horário livre para essa duração neste dia. Tente outro dia.') }}</p>
                        @endif
                        <label class="flex min-h-11 cursor-pointer items-start gap-3 text-sm text-ink">
                            <input type="checkbox" wire:model.live="allowConflict" class="mt-0.5 size-5 shrink-0 rounded border-line accent-brand">
                            <span>{{ __('Agendar mesmo assim (vou atender os dois no mesmo horário).') }}</span>
                        </label>
                    </div>
                @elseif ($startsAt && $startsAt->greaterThan(\App\Support\Localization::now()))
                    <p class="flex items-center gap-2 text-sm text-success" data-horario-livre-ok>
                        <x-icon name="check-circle" class="size-4" /> {{ __('Horário livre na sua agenda.') }}
                    </p>
                @endif
            </x-card>

            <x-card class="space-y-4">
                <h2 class="font-semibold text-ink">{{ __('Onde e observações') }}</h2>
                <x-input :label="__('Endereço do atendimento')" wire:model="address" :placeholder="__('Rua, número e bairro')" icon="map-pin" :hint="__('Deixe em branco se ainda vai combinar.')" />
                @if (count($this->clientAddresses) > 1)
                    <div class="-mt-2 flex flex-wrap gap-2">
                        @foreach ($this->clientAddresses as $clientAddress)
                            <x-button variant="secondary" size="sm" wire:click="useAddress(@js($clientAddress['address']))" wire:key="endereco-{{ $loop->index }}">{{ $clientAddress['label'] }}</x-button>
                        @endforeach
                    </div>
                @endif
                <x-textarea :label="__('Observações (opcional)')" wire:model="notes" rows="3" :placeholder="__('Ex.: levar escada; portão azul; ligar antes de chegar.')" />
            </x-card>
        </div>

        {{-- Resumo do dia e salvar --}}
        <div class="space-y-4 lg:sticky lg:top-6">
            <x-card class="space-y-3" data-dia-escolhido>
                <h2 class="font-semibold text-ink">{{ $startsAt ? __('Seu dia em :date', ['date' => \App\Support\Formatter::date($startsAt)]) : __('Seu dia') }}</h2>
                @if (! $startsAt)
                    <p class="text-sm text-muted">{{ __('Escolha o dia e o horário.') }}</p>
                @elseif ($this->dayAppointments->isEmpty())
                    <p class="text-sm text-muted">{{ __('Nenhum outro compromisso neste dia.') }}</p>
                @else
                    <ul class="space-y-2 text-sm">
                        @foreach ($this->dayAppointments as $other)
                            <li wire:key="dia-{{ $other['id'] }}" class="flex gap-2">
                                <span class="w-24 shrink-0 font-semibold text-ink">{{ \App\Support\Formatter::time($other['starts_at']) }}–{{ \App\Support\Formatter::time(\App\Support\Demo\AppointmentRepository::endsAt($other)) }}</span>
                                <span class="min-w-0 truncate text-muted">{{ $other['service'] }} · {{ $other['client_name'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($errors->isNotEmpty())
                    <p class="text-sm text-danger" role="alert">{{ __('Confira os campos marcados antes de salvar.') }}</p>
                @endif

                <x-button type="submit" size="lg" block wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save">{{ $appointmentId === null ? __('Agendar') : __('Salvar alterações') }}</span>
                    <span wire:loading wire:target="save">{{ __('Salvando...') }}</span>
                </x-button>
                <p class="text-center text-xs text-muted">{{ __('O cliente não recebe nada sozinho: você avisa pelo WhatsApp.') }}</p>
            </x-card>
        </div>
    </form>
</div>
