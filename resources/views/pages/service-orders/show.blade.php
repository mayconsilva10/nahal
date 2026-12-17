<?php

use App\Enums\PaymentMethod;
use App\Support\Demo\AppointmentRepository;
use App\Support\Demo\BusinessRepository;
use App\Support\Demo\PaymentRepository;
use App\Support\Demo\ServiceOrderRepository;
use App\Support\Formatter;
use App\Support\QuoteRecipients;
use App\Support\ServiceOrderPhotos;
use App\Support\ServiceOrderWorkflow;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Detalhe da ordem de serviço (§7.7, mockup tela 9): cliente, serviço, data, endereço, materiais, responsável,
 * descrição, evidências (fotos gravadas no servidor), observações, o caminho da situação até "Concluir serviço"
 * e o pagamento (Pago / Pago em parte / Falta receber), que aceita pagamento em partes.
 */
new class extends Component
{
    use WithFileUploads;

    public int $orderId;

    /**
     * Fotos escolhidas no aparelho, gravadas assim que chegam.
     *
     * @var list<UploadedFile>
     */
    public array $photoUploads = [];

    public ?string $notice = null;

    public string $notes = '';

    public string $completionNotes = '';

    public string $cancelReason = '';

    public bool $showPaymentForm = false;

    public string $paymentAmount = '';

    public string $paymentMethod = 'Pix';

    public string $paymentDate = '';

    /**
     * Confirmação de que o cliente pagou mais do que faltava.
     */
    public bool $confirmOverpayment = false;

    public bool $askOverpaymentConfirmation = false;

    public function mount(int $serviceOrder): void
    {
        $order = app(ServiceOrderRepository::class)->findOrFail($serviceOrder);

        $this->orderId = $serviceOrder;
        $this->notes = (string) $order['notes'];
        $this->notice = session('service_order_notice');
    }

    public function start(ServiceOrderWorkflow $workflow): void
    {
        if (! $this->can('start')) {
            return;
        }

        $workflow->start($this->orderId);
        $this->refresh(__('Serviço iniciado. Tire fotos e conclua quando terminar.'));
    }

    /**
     * Conclui o serviço com as observações finais (vão para o histórico do cliente).
     */
    public function complete(ServiceOrderWorkflow $workflow): void
    {
        if (! $this->can('complete')) {
            return;
        }

        $this->validate(['completionNotes' => ['nullable', 'string', 'max:1000']], attributes: ['completionNotes' => __('como ficou o serviço')]);

        $notice = $workflow->complete($this->orderId, $this->completionNotes);
        $this->completionNotes = '';
        $this->refresh($notice);
    }

    public function cancel(ServiceOrderWorkflow $workflow): void
    {
        if (! $this->can('cancel')) {
            return;
        }

        $this->validate(['cancelReason' => ['nullable', 'string', 'max:300']], attributes: ['cancelReason' => __('motivo')]);

        $notice = $workflow->cancel($this->orderId, $this->cancelReason);
        $this->cancelReason = '';
        $this->refresh($notice);
    }

    public function reopen(ServiceOrderWorkflow $workflow): void
    {
        if (! $this->can('reopen')) {
            return;
        }

        $workflow->reopen($this->orderId);
        $this->refresh(__('Ordem reaberta. Agora é só combinar a data com o cliente.'));
    }

    public function saveNotes(ServiceOrderRepository $serviceOrders): void
    {
        if (! ServiceOrderRepository::acceptsEvidence($this->order)) {
            return;
        }

        $this->validate(['notes' => ['nullable', 'string', 'max:1000']], attributes: ['notes' => __('observações')]);

        $serviceOrders->updateNotes($this->orderId, $this->notes);
        $this->refresh(__('Observações salvas.'));
    }

    /**
     * Grava as fotos escolhidas no aparelho assim que terminam de subir.
     */
    public function updatedPhotoUploads(ServiceOrderRepository $serviceOrders, ServiceOrderPhotos $photos): void
    {
        if (! ServiceOrderRepository::acceptsEvidence($this->order)) {
            $this->photoUploads = [];

            return;
        }

        $this->validate(
            ['photoUploads' => ['array', 'max:10'], 'photoUploads.*' => ['image', 'mimes:jpg,jpeg,png,webp,heic,heif', 'max:'.ServiceOrderPhotos::MAX_KILOBYTES]],
            [
                'photoUploads.max' => __('Envie até 10 fotos de cada vez.'),
                'photoUploads.*.image' => __('Esse arquivo não é uma foto.'),
                'photoUploads.*.mimes' => __('Esse arquivo não é uma foto.'),
                'photoUploads.*.max' => __('A foto é grande demais (máximo de 12 MB).'),
            ],
        );

        foreach ($this->photoUploads as $upload) {
            $label = mb_substr(pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME), 0, 80);
            $serviceOrders->addPhoto($this->orderId, $label, 'upload', $photos->store($this->orderId, $upload));
        }

        $count = count($this->photoUploads);
        $this->photoUploads = [];
        $this->refresh(trans_choice('Foto adicionada.|:count fotos adicionadas.', $count));
    }

    public function removePhoto(ServiceOrderRepository $serviceOrders, int $photoId): void
    {
        if (! ServiceOrderRepository::acceptsEvidence($this->order)) {
            return;
        }

        $serviceOrders->removePhoto($this->orderId, $photoId);
        $this->refresh(__('Foto removida.'));
    }

    /**
     * Abre o formulário já com o que falta, a forma de pagamento padrão do país (Pix no Brasil) e a data de hoje.
     */
    public function openPaymentForm(PaymentRepository $payments): void
    {
        if (! $this->acceptsPayment()) {
            return;
        }

        $remaining = $payments->remaining($this->order);

        $this->paymentAmount = $remaining > 0 ? Formatter::moneyInput($remaining) : '';
        $this->paymentMethod = PaymentMethod::defaultIn()->value;
        $this->paymentDate = now()->toDateString();
        $this->confirmOverpayment = false;
        $this->askOverpaymentConfirmation = false;
        $this->resetErrorBag();
        $this->showPaymentForm = true;
    }

    public function closePaymentForm(): void
    {
        $this->showPaymentForm = false;
        $this->askOverpaymentConfirmation = false;
        $this->resetErrorBag();
    }

    /**
     * Registra o que o cliente pagou. Valor acima do que falta só com confirmação.
     */
    public function registerPayment(PaymentRepository $payments): void
    {
        if (! $this->acceptsPayment()) {
            return;
        }

        $this->validate(
            [
                'paymentAmount' => ['required', 'string', 'max:20'],
                'paymentMethod' => ['required', Rule::in(array_keys(PaymentMethod::options()))],
                'paymentDate' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            ],
            [
                'paymentAmount.required' => __('Diga quanto o cliente pagou.'),
                'paymentDate.before_or_equal' => __('A data não pode ser no futuro.'),
            ],
            ['paymentAmount' => __('valor'), 'paymentMethod' => __('forma de pagamento'), 'paymentDate' => __('data')],
        );

        $amount = Formatter::parseMoney($this->paymentAmount);

        if ($amount === null || $amount <= 0) {
            $this->addError('paymentAmount', $amount === null ? __('Valor inválido. Use o formato 1.250,00.') : __('O valor precisa ser maior que zero.'));

            return;
        }

        $remaining = $payments->remaining($this->order);

        if ($amount > $remaining && ! $this->confirmOverpayment) {
            $this->askOverpaymentConfirmation = true;
            $this->addError('paymentAmount', $remaining > 0
                ? __('É mais do que falta receber (:amount). Confira o valor.', ['amount' => Formatter::money($remaining)])
                : __('Este serviço não tem valor para receber. Confira o valor.'));

            return;
        }

        $payments->register($this->order, $amount, PaymentMethod::from($this->paymentMethod), Carbon::createFromFormat('Y-m-d', $this->paymentDate));

        $this->showPaymentForm = false;
        $this->askOverpaymentConfirmation = false;
        $this->confirmOverpayment = false;

        $stillMissing = $payments->remaining($this->order);
        $this->refresh($stillMissing > 0
            ? __('Pagamento registrado. Ainda falta receber :amount.', ['amount' => Formatter::money($stillMissing)])
            : __('Pagamento registrado. Serviço todo pago.'));
    }

    /**
     * Desfaz um pagamento desta ordem registrado por engano.
     */
    public function removePayment(PaymentRepository $payments, int $paymentId): void
    {
        if (! $this->acceptsPayment() || $this->payments->firstWhere('id', $paymentId) === null) {
            return;
        }

        $payments->remove($paymentId);
        $this->refresh(__('Pagamento desfeito.'));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function payments(): Collection
    {
        return app(PaymentRepository::class)->forServiceOrder($this->orderId);
    }

    /**
     * @return array{paid: float, remaining: float, situation: string}
     */
    #[Computed]
    public function paymentSummary(): array
    {
        $payments = app(PaymentRepository::class);

        return [
            'paid' => $payments->totalPaid($this->orderId),
            'remaining' => $payments->remaining($this->order),
            'situation' => $payments->situation($this->order),
        ];
    }

    public function acceptsPayment(): bool
    {
        return $this->order['status'] !== 'Cancelado';
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function order(): array
    {
        return app(ServiceOrderRepository::class)->findOrFail($this->orderId);
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function client(): ?array
    {
        return $this->order['client_id'] === null ? null : app(QuoteRecipients::class)->find((int) $this->order['client_id']);
    }

    /**
     * Conversa com o cliente no ServiceFlow (para avisar sobre o serviço sem sair do app).
     *
     * @return array{id: int}|null
     */
    #[Computed]
    public function conversation(): ?array
    {
        return $this->order['client_id'] === null ? null : app(QuoteRecipients::class)->conversationFor((int) $this->order['client_id'], null);
    }

    /**
     * Compromisso da agenda que ainda vai acontecer para esta ordem (o mais próximo).
     *
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function appointment(): ?array
    {
        $appointments = app(AppointmentRepository::class)->forServiceOrder($this->orderId);

        return $appointments->whereIn('status', ['Agendado', 'Confirmado'])->first() ?? $appointments->last();
    }

    #[Computed]
    public function responsibleLabel(): string
    {
        return $this->order['responsible'] ?? __(':name (você)', ['name' => app(BusinessRepository::class)->profile()['owner_name']]);
    }

    public function can(string $action): bool
    {
        return in_array($action, ServiceOrderRepository::availableActions($this->order), true);
    }

    public function render(): mixed
    {
        return $this->view()->title(__('Ordem de serviço #:id', ['id' => $this->orderId]));
    }

    private function refresh(string $notice): void
    {
        unset($this->order, $this->appointment, $this->payments, $this->paymentSummary);
        $this->resetErrorBag();
        $this->notice = $notice;
    }
};
?>

@php
    $order = $this->order;
    $client = $this->client;
    $actions = \App\Support\Demo\ServiceOrderRepository::availableActions($order);
    $acceptsEvidence = \App\Support\Demo\ServiceOrderRepository::acceptsEvidence($order);
    $whatsappNumber = $client ? \App\Support\Phone::waId($client['phone']) : null;
    $conversation = $this->conversation;
    $photos = collect($order['photos']);
    $appointment = $this->appointment;
    $clientUrl = $client['url'] ?? null;
    $editable = \App\Support\Demo\ServiceOrderRepository::isEditable($order);
@endphp

<div>
    <x-page-header :title="__('Ordem de serviço')" :subtitle="__('OS #:id', ['id' => $order['id']]).' · '.$order['client_name']" :back="route('ordens-de-servico.index')">
        @if ($editable)
            <x-slot:actions>
                <x-button variant="secondary" size="sm" icon="pencil" :href="route('ordens-de-servico.edit', $order['id'])" data-acao="alterar">{{ __('Alterar') }}</x-button>
            </x-slot:actions>
        @endif
    </x-page-header>

    @if ($notice)
        <p class="mb-4 flex items-start gap-2 rounded-control bg-success-soft px-3 py-2 text-sm text-success" role="status" data-aviso>
            <x-icon name="check-circle" class="mt-0.5 size-4 shrink-0" />
            {{ $notice }}
        </p>
    @endif

    <div class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start lg:gap-x-6">
        {{-- Resumo e cliente --}}
        <div class="min-w-0 space-y-4 lg:col-start-1">
            <x-card class="space-y-1">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="text-lg font-bold text-ink sm:text-xl">{{ $order['service'] }}</h2>
                        <p class="text-sm text-muted">{{ \App\Support\Formatter::money($order['total']) }}</p>
                    </div>
                    <x-badge class="shrink-0" data-situacao>{{ __($order['status']) }}</x-badge>
                </div>

                <dl class="divide-y divide-line">
                    <div class="flex gap-3 py-3">
                        <x-icon name="calendar" class="mt-0.5 size-5 shrink-0 text-muted" />
                        <div class="min-w-0 flex-1">
                            <dt class="text-xs text-muted">{{ __('Data') }}</dt>
                            @if ($order['scheduled_at'])
                                <dd class="font-semibold text-ink" data-data>{{ \App\Support\Formatter::dateTime($order['scheduled_at']) }}</dd>
                            @else
                                <dd class="font-semibold text-warning-strong" data-data>{{ __('Sem data ainda') }}</dd>
                            @endif
                        </div>
                        @if ($appointment)
                            <a href="{{ route('agenda.show', $appointment['id']) }}" class="self-center text-sm font-semibold text-brand underline" data-compromisso>{{ __('Ver na agenda') }}</a>
                        @endif
                    </div>
                    <div class="flex gap-3 py-3">
                        <x-icon name="map-pin" class="mt-0.5 size-5 shrink-0 text-muted" />
                        <div>
                            <dt class="text-xs text-muted">{{ __('Endereço') }}</dt>
                            <dd class="font-semibold text-ink">{{ $order['address'] ?: __('A combinar com o cliente') }}</dd>
                        </div>
                    </div>
                    <div class="flex gap-3 py-3">
                        <x-icon name="user" class="mt-0.5 size-5 shrink-0 text-muted" />
                        <div>
                            <dt class="text-xs text-muted">{{ __('Responsável') }}</dt>
                            <dd class="font-semibold text-ink" data-responsavel>{{ $this->responsibleLabel }}</dd>
                        </div>
                    </div>
                    @if ($order['quote_id'])
                        <div class="flex gap-3 py-3">
                            <x-icon name="document" class="mt-0.5 size-5 shrink-0 text-muted" />
                            <div>
                                <dt class="text-xs text-muted">{{ __('Orçamento') }}</dt>
                                <dd><a href="{{ route('orcamentos.show', $order['quote_id']) }}" class="font-semibold text-brand underline" data-orcamento>{{ __('Orçamento #:id', ['id' => $order['quote_id']]) }}</a></dd>
                            </div>
                        </div>
                    @endif
                </dl>
            </x-card>

            {{-- Cliente (mockup: nome + telefone) --}}
            <x-card :padding="false">
                <div class="flex items-center gap-3 p-4">
                    <a @if ($clientUrl) href="{{ $clientUrl }}" @endif class="flex min-w-0 flex-1 items-center gap-3" data-cliente>
                        <x-avatar :name="$order['client_name']" />
                        <span class="min-w-0">
                            <span class="block text-xs text-muted">{{ __('Cliente') }}</span>
                            <span class="block truncate font-semibold text-ink">{{ $order['client_name'] }}</span>
                            @if ($client)
                                <span class="block truncate text-sm text-muted">{{ $client['phone'] }}</span>
                            @endif
                        </span>
                    </a>
                    @if ($conversation)
                        <a href="{{ route('mensagens.show', $conversation['id']) }}" class="grid size-11 shrink-0 place-items-center rounded-full bg-success-soft text-success hover:bg-success/15" aria-label="{{ __('Abrir conversa com :name', ['name' => $order['client_name']]) }}" data-conversa>
                            <x-icon name="whatsapp" class="size-5" />
                        </a>
                    @elseif ($whatsappNumber)
                        <a href="{{ \App\Support\Phone::whatsAppLink($whatsappNumber) }}" target="_blank" rel="noopener" class="grid size-11 shrink-0 place-items-center rounded-full bg-success-soft text-success hover:bg-success/15" aria-label="{{ __('Conversar no WhatsApp') }}">
                            <x-icon name="whatsapp" class="size-5" />
                        </a>
                    @endif
                    @if ($whatsappNumber)
                        <a href="{{ \App\Support\Phone::callLink($whatsappNumber) }}" class="grid size-11 shrink-0 place-items-center rounded-full bg-brand-soft text-brand hover:bg-brand/10" aria-label="{{ __('Ligar para :name', ['name' => $order['client_name']]) }}">
                            <x-icon name="phone" class="size-5" />
                        </a>
                    @endif
                </div>
            </x-card>
        </div>

        {{-- Situação e ações --}}
        <div class="lg:sticky lg:top-6 lg:col-start-2 lg:row-span-2 lg:row-start-1">
            <x-card class="space-y-3" data-acoes>
                <h2 class="font-semibold text-ink">{{ __('O que fazer agora') }}</h2>
                <p class="text-sm text-muted">
                    @switch($order['status'])
                        @case('Aguardando execução')
                            {{ __('Serviço aprovado. Combine a data com o cliente ou comece agora, se já estiver lá.') }}
                            @break
                        @case('Agendado')
                            @if (in_array('start', $actions, true))
                                {{ __('Marcado para :date. Quando chegar, toque em “Começar serviço”.', ['date' => \App\Support\Formatter::dateTime($order['scheduled_at'])]) }}
                            @else
                                {{ __('Marcado para :date. No dia, é só começar por aqui.', ['date' => \App\Support\Formatter::dateTime($order['scheduled_at'])]) }}
                            @endif
                            @break
                        @case('Em andamento')
                            @if (! $order['started_at'])
                                {{ __('Serviço em andamento. Tire fotos e conclua quando terminar.') }}
                            @elseif ($order['started_at']->isToday())
                                {{ __('Serviço em andamento desde :time. Tire fotos e conclua quando terminar.', ['time' => \App\Support\Formatter::time($order['started_at'])]) }}
                            @else
                                {{ __('Serviço em andamento desde :time de :date. Tire fotos e conclua quando terminar.', ['time' => \App\Support\Formatter::time($order['started_at']), 'date' => \App\Support\Formatter::date($order['started_at'])]) }}
                            @endif
                            @break
                        @case('Concluído')
                            {{ $order['completed_at'] ? __('Concluído em :date. Ficou no histórico do cliente.', ['date' => \App\Support\Formatter::dateTime($order['completed_at'])]) : __('Concluído. Ficou no histórico do cliente.') }}
                            @break
                        @default
                            {{ $order['cancel_reason'] ? __('Ordem cancelada: :reason. Se o cliente quiser o serviço, reabra.', ['reason' => $order['cancel_reason']]) : __('Ordem cancelada. Se o cliente quiser o serviço, reabra.') }}
                    @endswitch
                </p>

                @if (in_array('complete', $actions, true))
                    <x-button size="lg" block icon="check" x-on:click="$dispatch('open-modal', 'concluir-ordem')" data-acao="concluir">{{ __('Concluir serviço') }}</x-button>
                @endif
                @if (in_array('schedule', $actions, true))
                    <x-button size="lg" block icon="calendar" :href="route('agenda.create', ['ordem' => $order['id']])" data-acao="agendar">{{ __('Agendar serviço') }}</x-button>
                @endif
                @if (in_array('start', $actions, true))
                    <x-button :variant="in_array('schedule', $actions, true) ? 'secondary' : 'primary'" :size="in_array('schedule', $actions, true) ? 'md' : 'lg'" block icon="wrench" wire:click="start" wire:loading.attr="disabled" wire:target="start" data-acao="comecar">
                        <span wire:loading.remove wire:target="start">{{ in_array('schedule', $actions, true) ? __('Começar agora') : __('Começar serviço') }}</span>
                        <span wire:loading wire:target="start">{{ __('Começando...') }}</span>
                    </x-button>
                @endif
                @if ($order['status'] === 'Agendado' && $appointment)
                    <x-button variant="secondary" block icon="calendar" :href="route('agenda.edit', $appointment['id'])" data-acao="remarcar">{{ __('Remarcar') }}</x-button>
                @endif
                @if ($order['status'] === 'Concluído' && $clientUrl)
                    <x-button variant="secondary" block icon="user" :href="$clientUrl" data-acao="historico">{{ __('Ver histórico do cliente') }}</x-button>
                @endif
                @if (in_array('reopen', $actions, true))
                    <x-button size="lg" block icon="arrow-path" wire:click="reopen" wire:loading.attr="disabled" wire:target="reopen" data-acao="reabrir">{{ __('Reabrir ordem') }}</x-button>
                @endif
                @if (in_array('cancel', $actions, true))
                    <x-button variant="ghost" size="sm" block icon="x" x-on:click="$dispatch('open-modal', 'cancelar-ordem')" data-acao="cancelar">{{ __('Cancelar ordem de serviço') }}</x-button>
                @endif
            </x-card>
        </div>

        {{-- Detalhes do trabalho --}}
        <div class="min-w-0 space-y-4 lg:col-start-1">
            {{-- Pagamento --}}
            @if ($this->acceptsPayment())
                @php
                    $summary = $this->paymentSummary;
                    $paymentTone = match ($summary['situation']) {
                        \App\Support\Demo\PaymentRepository::PAID => 'success',
                        \App\Support\Demo\PaymentRepository::PARTIALLY_PAID => 'warning',
                        default => 'danger',
                    };
                @endphp
                <x-card class="space-y-3" data-pagamento>
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="font-semibold text-ink">{{ __('Pagamento') }}</h2>
                        <x-badge :tone="$paymentTone" data-situacao-pagamento>{{ __($summary['situation']) }}</x-badge>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="rounded-control bg-success-soft px-3 py-2">
                            <p class="text-xs text-success">{{ __('Já recebi') }}</p>
                            <p class="text-lg font-bold text-success" data-recebido>{{ \App\Support\Formatter::money($summary['paid']) }}</p>
                        </div>
                        <div @class(['rounded-control px-3 py-2', 'bg-warning-soft' => $summary['remaining'] > 0, 'bg-background' => $summary['remaining'] <= 0])>
                            <p @class(['text-xs', 'text-warning-strong' => $summary['remaining'] > 0, 'text-muted' => $summary['remaining'] <= 0])>{{ __('Falta receber') }}</p>
                            <p @class(['text-lg font-bold', 'text-warning-strong' => $summary['remaining'] > 0, 'text-muted' => $summary['remaining'] <= 0]) data-falta>{{ \App\Support\Formatter::money($summary['remaining']) }}</p>
                        </div>
                    </div>

                    @if ($showPaymentForm)
                        <form wire:submit="registerPayment" class="space-y-3 border-t border-line pt-3" data-form-pagamento>
                            <x-input
                                :label="__('Quanto o cliente pagou? (:currency)', ['currency' => \App\Support\Formatter::currencySymbol()])"
                                wire:model="paymentAmount"
                                inputmode="decimal"
                                :placeholder="\App\Support\Formatter::moneyInput(0)"
                                x-mask:dynamic="{{ \App\Support\Formatter::moneyMask() }}"
                                required
                                data-valor-pagamento
                            />
                            @if ($askOverpaymentConfirmation)
                                <label class="flex min-h-11 items-center gap-3 rounded-control bg-warning-soft px-3 py-2 text-sm text-ink">
                                    <input type="checkbox" wire:model="confirmOverpayment" class="size-5 rounded border-line text-brand focus:ring-brand" data-confirmar-a-mais>
                                    {{ __('O cliente pagou esse valor mesmo') }}
                                </label>
                            @endif
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <x-select :label="__('Como pagou?')" wire:model="paymentMethod" :options="\App\Enums\PaymentMethod::options()" required />
                                <x-input type="date" :label="__('Quando?')" wire:model="paymentDate" :max="now()->toDateString()" required />
                            </div>
                            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                                <x-button variant="secondary" wire:click="closePaymentForm">{{ __('Voltar') }}</x-button>
                                <x-button type="submit" variant="success" icon="check" wire:loading.attr="disabled" wire:target="registerPayment" data-acao="salvar-pagamento">
                                    <span wire:loading.remove wire:target="registerPayment">{{ __('Salvar pagamento') }}</span>
                                    <span wire:loading wire:target="registerPayment">{{ __('Salvando...') }}</span>
                                </x-button>
                            </div>
                        </form>
                    @elseif ($summary['situation'] !== \App\Support\Demo\PaymentRepository::PAID)
                        <x-button size="lg" block icon="plus" wire:click="openPaymentForm" data-acao="registrar-pagamento">{{ __('Registrar pagamento') }}</x-button>
                    @endif

                    @if ($this->payments->isNotEmpty())
                        <ul class="divide-y divide-line border-t border-line" data-pagamentos>
                            @foreach ($this->payments as $payment)
                                <li class="flex items-center gap-3 py-2.5" wire:key="pagamento-{{ $payment['id'] }}" data-pagamento-item="{{ $payment['id'] }}">
                                    <span class="grid size-9 shrink-0 place-items-center rounded-full bg-success-soft text-success"><x-icon name="check" class="size-4" /></span>
                                    <div class="min-w-0 flex-1 text-sm">
                                        <p class="font-semibold text-ink">{{ \App\Support\Formatter::money($payment['amount']) }}</p>
                                        <p class="text-muted">{{ __($payment['method']) }} · {{ \App\Support\Formatter::date($payment['paid_at']) }}</p>
                                    </div>
                                    <button type="button" wire:click="removePayment({{ $payment['id'] }})" wire:confirm="{{ __('Desfazer este pagamento de :amount?', ['amount' => \App\Support\Formatter::money($payment['amount'])]) }}" class="min-h-11 shrink-0 rounded-control px-3 text-sm font-semibold text-danger hover:bg-danger-soft" data-desfazer-pagamento="{{ $payment['id'] }}">
                                        {{ __('Desfazer') }}
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    @elseif (! $showPaymentForm)
                        <p class="text-sm text-muted">{{ __('Nenhum pagamento registrado ainda.') }}</p>
                    @endif
                </x-card>
            @endif

            <x-card class="space-y-4">
                <section aria-labelledby="titulo-descricao">
                    <h2 id="titulo-descricao" class="mb-1 font-semibold text-ink">{{ __('Descrição do trabalho') }}</h2>
                    <p @class(['text-sm', 'text-ink' => $order['description'], 'text-muted' => ! $order['description']])>{{ $order['description'] ?: __('Sem descrição.') }}</p>
                </section>

                <section aria-labelledby="titulo-materiais" class="border-t border-line pt-4">
                    <h2 id="titulo-materiais" class="mb-2 font-semibold text-ink">{{ __('Materiais e produtos') }}</h2>
                    @if ($order['materials'] === [])
                        <p class="text-sm text-muted">{{ __('Nenhum material separado para este serviço.') }}</p>
                    @else
                        <ul class="space-y-1.5 text-sm" data-materiais>
                            @foreach ($order['materials'] as $material)
                                <li class="flex items-center justify-between gap-3">
                                    <span class="flex min-w-0 items-center gap-2 text-ink"><x-icon name="cube" class="size-4 shrink-0 text-muted" /> <span class="truncate">{{ $material['name'] }}</span></span>
                                    <span class="shrink-0 text-muted">{{ $material['quantity'] }} {{ __('un.') }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            </x-card>

            {{-- Evidências --}}
            <x-card class="space-y-3" data-evidencias>
                <div class="flex items-baseline justify-between gap-2">
                    <h2 class="font-semibold text-ink">{{ __('Evidências do serviço') }}</h2>
                    <span class="text-xs text-muted">{{ trans_choice(':count foto|:count fotos', $photos->count()) }}</span>
                </div>

                @if ($photos->isEmpty() && ! $acceptsEvidence)
                    <p class="text-sm text-muted">{{ __('Nenhuma foto registrada.') }}</p>
                @else
                    <ul class="grid grid-cols-3 gap-2 sm:grid-cols-4">
                        @foreach ($photos as $photo)
                            <li class="group relative" wire:key="foto-{{ $photo['id'] }}" data-foto="{{ $photo['id'] }}">
                                <figure class="overflow-hidden rounded-control border border-line">
                                    <div class="relative aspect-square">
                                        @if ($photo['path'] ?? null)
                                            <a href="{{ route('ordens-de-servico.foto', [$order['id'], $photo['id']]) }}" target="_blank" class="block size-full" aria-label="{{ __('Abrir foto :name', ['name' => $photo['label']]) }}">
                                                <img src="{{ route('ordens-de-servico.foto', [$order['id'], $photo['id']]) }}" alt="{{ $photo['label'] }}" loading="lazy" class="absolute inset-0 size-full object-cover">
                                            </a>
                                        @else
                                            @include('partials.service-order-photo', ['kind' => $photo['kind']])
                                        @endif
                                    </div>
                                    <figcaption class="truncate px-2 py-1 text-xs text-muted">{{ $photo['label'] }}</figcaption>
                                </figure>
                                @if ($acceptsEvidence)
                                    <button type="button" wire:click="removePhoto({{ $photo['id'] }})" class="absolute top-1 right-1 grid size-8 place-items-center rounded-full bg-surface/90 text-danger shadow-card hover:bg-danger-soft" aria-label="{{ __('Remover foto :name', ['name' => $photo['label']]) }}">
                                        <x-icon name="x" class="size-4" />
                                    </button>
                                @endif
                            </li>
                        @endforeach

                        @if ($acceptsEvidence)
                            <li>
                                <label class="flex aspect-square cursor-pointer flex-col items-center justify-center gap-1 rounded-control border border-dashed border-muted/50 bg-surface text-brand hover:bg-brand-soft focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-brand" data-adicionar-foto>
                                    <x-icon name="plus" class="size-7" />
                                    <span class="text-xs font-semibold">{{ __('Adicionar foto') }}</span>
                                    <input type="file" accept="image/*" multiple class="sr-only" wire:model="photoUploads">
                                </label>
                            </li>
                        @endif
                    </ul>
                    <p class="flex items-center gap-2 text-xs text-muted" wire:loading.flex wire:target="photoUploads"><x-icon name="arrow-path" class="size-4 animate-spin" /> {{ __('Enviando foto...') }}</p>
                    @error('photoUploads')
                        <p class="flex items-center gap-1 text-sm text-danger" role="alert"><x-icon name="alert" class="size-4" /> {{ $message }}</p>
                    @enderror
                    @error('photoUploads.*')
                        <p class="flex items-center gap-1 text-sm text-danger" role="alert"><x-icon name="alert" class="size-4" /> {{ $message }}</p>
                    @enderror
                    @if ($acceptsEvidence)
                        <p class="text-xs text-muted">{{ __('As fotos ajudam a mostrar o serviço feito e ficam no histórico do cliente.') }}</p>
                    @endif
                @endif
            </x-card>

            {{-- Observações --}}
            <x-card class="space-y-3">
                <h2 class="font-semibold text-ink">{{ __('Observações') }}</h2>
                @if ($acceptsEvidence)
                    <form wire:submit="saveNotes" class="space-y-3">
                        <x-textarea wire:model="notes" :label="__('Anotações do serviço')" :placeholder="__('Ex.: cliente pediu para passar a tubulação por dentro da parede.')" rows="3" />
                        <x-button type="submit" variant="secondary" size="sm" icon="check" wire:loading.attr="disabled" wire:target="saveNotes">
                            <span wire:loading.remove wire:target="saveNotes">{{ __('Salvar observações') }}</span>
                            <span wire:loading wire:target="saveNotes">{{ __('Salvando...') }}</span>
                        </x-button>
                    </form>
                @else
                    <p @class(['text-sm', 'text-ink' => $order['notes'], 'text-muted' => ! $order['notes']])>{{ $order['notes'] ?: __('Nenhuma observação.') }}</p>
                @endif

                @if ($order['completion_notes'])
                    <div class="rounded-control bg-success-soft px-3 py-2 text-sm text-success" data-conclusao>
                        <p class="font-semibold">{{ __('Na conclusão') }}</p>
                        <p>{{ $order['completion_notes'] }}</p>
                    </div>
                @endif
            </x-card>

            {{-- Histórico da ordem --}}
            <x-card>
                <h2 class="mb-3 font-semibold text-ink">{{ __('Histórico') }}</h2>
                @if ($order['history'] === [])
                    <p class="text-sm text-muted">{{ __('Nada registrado ainda.') }}</p>
                @else
                    <ol class="space-y-3" data-historico>
                        @foreach (collect($order['history'])->sortByDesc(fn ($event) => $event['date']->getTimestamp()) as $event)
                            <li class="flex gap-3">
                                <span class="grid size-8 shrink-0 place-items-center rounded-full bg-brand-soft text-brand"><x-icon :name="$event['icon']" class="size-4" /></span>
                                <div class="min-w-0 text-sm">
                                    <p class="font-semibold text-ink">{{ __($event['title']) }}</p>
                                    @if ($event['description'])
                                        <p class="text-muted">{{ __($event['description']) }}</p>
                                    @endif
                                    <p class="text-xs text-muted">{{ \App\Support\Formatter::dateTime($event['date']) }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </x-card>
        </div>
    </div>

    <x-modal name="concluir-ordem" :title="__('Concluir este serviço?')" :description="__(':service para :client. Fica registrado no histórico do cliente.', ['service' => $order['service'], 'client' => $order['client_name']])" icon="check-circle" variant="success" :cancel-label="__('Voltar')">
        <div class="space-y-3">
            <p class="flex items-center gap-2 text-sm text-muted">
                <x-icon name="camera" class="size-4 shrink-0" />
                {{ $photos->isEmpty() ? __('Nenhuma foto ainda. Se puder, adicione antes de concluir.') : trans_choice(':count foto vai junto.|:count fotos vão junto.', $photos->count()) }}
            </p>
            <x-textarea wire:model="completionNotes" :label="__('Como ficou o serviço?')" :hint="__('Opcional. Ex.: recomendei limpeza a cada 6 meses.')" rows="3" />
        </div>
        <x-slot:confirm>
            <x-button variant="success" icon="check" x-on:click="open = false" wire:click="complete">{{ __('Concluir serviço') }}</x-button>
        </x-slot:confirm>
    </x-modal>

    <x-modal name="cancelar-ordem" :title="__('Cancelar esta ordem de serviço?')" :description="__('O serviço não será feito. Se houver horário na agenda, ele fica livre. Avise o cliente pelo WhatsApp.')" icon="alert" variant="danger" :cancel-label="__('Voltar')">
        <x-textarea wire:model="cancelReason" :label="__('Motivo')" :hint="__('Opcional. Ex.: cliente desistiu.')" rows="2" />
        <x-slot:confirm>
            <x-button variant="danger" x-on:click="open = false" wire:click="cancel">{{ __('Cancelar ordem') }}</x-button>
        </x-slot:confirm>
    </x-modal>
</div>
