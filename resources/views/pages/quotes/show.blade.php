<?php

use App\Support\Demo\BusinessRepository;
use App\Support\Demo\ClientRepository;
use App\Support\Demo\QuoteRepository;
use App\Support\Demo\ServiceOrderRepository;
use App\Support\QuoteDeliveryFailed;
use App\Support\QuoteRecipients;
use App\Support\Quotes\QuoteSender;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Detalhe do orçamento (§7.5, mockup tela 7): cliente, itens, subtotal, desconto e total, envio pelo WhatsApp
 * (com confirmação) e acompanhamento da situação até gerar a ordem de serviço.
 *
 * Com o WhatsApp conectado, o envio e o lembrete vão de verdade pela conversa com o cliente; na demonstração, são simulados.
 *
 * Simulação: ?simular=falha-envio (o próximo envio pelo WhatsApp falha).
 */
new class extends Component
{
    public int $quoteId;

    public ?string $notice = null;

    public ?string $error = null;

    public bool $failNextSend = false;

    public bool $generateOrderOnApproval = true;

    public string $refusalReason = '';

    /**
     * Aberto pela barra de orçamento da conversa (?de=conversa): a seta volta para a conversa.
     */
    public bool $cameFromConversation = false;

    public function mount(int $quote): void
    {
        app(QuoteRepository::class)->findOrFail($quote);

        $this->quoteId = $quote;
        $this->notice = session('quote_notice');
        $this->error = session('quote_error');
        $this->failNextSend = request()->query('simular') === 'falha-envio';
        $this->cameFromConversation = request()->query('de') === 'conversa';
    }

    /**
     * Envia o orçamento pelo WhatsApp. Só muda a situação se a mensagem chegou.
     */
    public function send(QuoteSender $sender): void
    {
        if (! $this->can('send')) {
            return;
        }

        $this->resetMessages();

        if ($this->failNextSend) {
            $this->failNextSend = false;
            $this->error = __('Não foi possível enviar agora. Confira a internet e tente de novo.');

            return;
        }

        try {
            $sender->send($this->quote);
        } catch (QuoteDeliveryFailed $exception) {
            $this->error = $exception->getMessage();
            unset($this->deliveryProblem);

            return;
        }

        $this->refresh(__('Orçamento enviado pelo WhatsApp para :client.', ['client' => $this->quote['client_name']]));
    }

    public function remind(QuoteRepository $quotes): void
    {
        if (! $this->can('remind')) {
            return;
        }

        $this->resetMessages();

        if (! $this->deliver($quotes->reminderMessage($this->quote))) {
            return;
        }

        $quotes->markAsReminded($this->quoteId);

        $this->refresh(__('Lembrete enviado. Agora é aguardar a resposta.'));
    }

    public function approve(QuoteRepository $quotes): void
    {
        if (! $this->can('approve')) {
            return;
        }

        $this->resetMessages();
        $quotes->approve($this->quoteId);
        app(QuoteRecipients::class)->markAsActiveClient($this->quote['client_id']);
        unset($this->quote, $this->actions);

        if (! $quotes->supportsServiceOrders()) {
            $this->refresh(__('Orçamento aprovado. Agora é combinar a data com o cliente.'));

            return;
        }

        if ($this->generateOrderOnApproval) {
            $this->generateServiceOrder($quotes);

            return;
        }

        $this->refresh(__('Orçamento aprovado. Gere a ordem de serviço quando quiser.'));
    }

    public function refuse(QuoteRepository $quotes): void
    {
        if (! $this->can('refuse')) {
            return;
        }

        $this->resetMessages();
        $quotes->refuse($this->quoteId, $this->refusalReason);
        $this->refusalReason = '';

        $this->refresh(__('Orçamento marcado como recusado.'));
    }

    public function cancel(QuoteRepository $quotes): void
    {
        if (! $this->can('cancel')) {
            return;
        }

        $this->resetMessages();
        $quotes->cancel($this->quoteId);

        $this->refresh(__('Orçamento cancelado.'));
    }

    public function generateServiceOrder(QuoteRepository $quotes): void
    {
        if (! $this->can('generate_order')) {
            return;
        }

        $this->resetMessages();
        $quote = $this->quote;
        $client = app(ClientRepository::class)->find($quote['client_id']);
        $order = app(ServiceOrderRepository::class)->createFromQuote($quote, $quotes->total($quote), $client === null ? null : (ClientRepository::fullAddress($client) ?: null));
        $quotes->attachServiceOrder($this->quoteId, $order['id']);

        $this->refresh(__('Orçamento aprovado e ordem de serviço criada. Falta só combinar a data.'));
    }

    /**
     * O prestador conferiu e concorda com o que o assistente marcou.
     */
    public function confirmAssistantAnswer(QuoteRepository $quotes): void
    {
        if (! QuoteRepository::awaitsReview($this->quote)) {
            return;
        }

        $this->resetMessages();
        $quotes->confirmAssistantAnswer($this->quoteId);

        $this->refresh(__('Pronto, decisão confirmada.'));
    }

    /**
     * O assistente entendeu errado: o orçamento volta a esperar a resposta do cliente.
     */
    public function undoAssistantAnswer(QuoteRepository $quotes): void
    {
        if (! QuoteRepository::canUndoAssistantAnswer($this->quote)) {
            return;
        }

        $this->resetMessages();
        $quotes->undoAssistantAnswer($this->quoteId);

        $this->refresh(__('Desfeito. O orçamento voltou a aguardar a resposta do cliente.'));
    }

    public function deleteDraft(QuoteRepository $quotes): void
    {
        if (! $this->can('delete')) {
            return;
        }

        $quotes->delete($this->quoteId);
        session()->flash('quote_notice', __('Rascunho excluído.'));

        $this->redirectRoute('orcamentos.index');
    }

    public function duplicate(QuoteRepository $quotes): void
    {
        if (! $this->can('duplicate')) {
            return;
        }

        $copy = $quotes->duplicate($this->quoteId);
        session()->flash('quote_notice', __('Novo rascunho criado a partir do orçamento #:id. Ajuste o que precisar.', ['id' => $this->quoteId]));

        $this->redirectRoute('orcamentos.edit', $copy['id']);
    }

    /**
     * @return array<string, mixed>
     */
    #[Computed]
    public function quote(): array
    {
        return app(QuoteRepository::class)->findOrFail($this->quoteId);
    }

    /**
     * @return array{subtotal: float, discount: float, total: float}
     */
    #[Computed]
    public function summary(): array
    {
        return app(QuoteRepository::class)->summary($this->quote);
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function client(): ?array
    {
        return $this->quote['client_id'] === null ? null : app(QuoteRecipients::class)->find($this->quote['client_id']);
    }

    /**
     * Conversa ligada ao orçamento ou, se não houver, a conversa do cliente.
     *
     * @return array{id: int}|null
     */
    #[Computed]
    public function conversation(): ?array
    {
        return $this->quote['client_id'] === null ? null : app(QuoteRecipients::class)->conversationFor($this->quote['client_id'], $this->quote['conversation_id'] ?? null);
    }

    #[Computed]
    public function whatsappPreview(): string
    {
        return app(QuoteRepository::class)->whatsappMessage($this->quote, app(BusinessRepository::class)->profile()['business_name']);
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function serviceOrder(): ?array
    {
        $id = $this->quote['service_order_id'] ?? null;

        return $id ? app(ServiceOrderRepository::class)->find($id) : null;
    }

    public function can(string $action): bool
    {
        return in_array($action, $this->actions, true);
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function actions(): array
    {
        return app(QuoteRepository::class)->actionsFor($this->quote);
    }

    /**
     * Por que o WhatsApp não deixa enviar agora (ex.: janela de 24 h fechada), ou nulo.
     */
    #[Computed]
    public function deliveryProblem(): ?string
    {
        return $this->quote['client_id'] === null ? null : app(QuoteRecipients::class)->deliveryProblem($this->quote['client_id'], $this->quote['conversation_id'] ?? null);
    }

    public function render(): mixed
    {
        return $this->view()->title(__('Orçamento de :client', ['client' => $this->quote['client_name']]));
    }

    /**
     * Manda a mensagem ao cliente; se não chegar, mostra o motivo e devolve falso.
     */
    private function deliver(string $message): bool
    {
        if ($this->quote['client_id'] === null) {
            $this->error = __(QuoteSender::NO_CLIENT);

            return false;
        }

        try {
            app(QuoteRecipients::class)->deliver($this->quote['client_id'], $this->quote['conversation_id'] ?? null, $message);
        } catch (QuoteDeliveryFailed $exception) {
            $this->error = $exception->getMessage();
            unset($this->deliveryProblem);

            return false;
        }

        return true;
    }

    private function resetMessages(): void
    {
        $this->notice = null;
        $this->error = null;
    }

    private function refresh(string $notice): void
    {
        unset($this->quote, $this->summary, $this->serviceOrder, $this->conversation, $this->client, $this->actions, $this->deliveryProblem);
        $this->notice = $notice;
    }
};
?>

@php
    $quote = $this->quote;
    $summary = $this->summary;
    $client = $this->client;
    $actions = $this->actions;
    $isWaiting = in_array($quote['status'], \App\Support\Demo\QuoteRepository::WAITING_STATUSES, true);
@endphp

<div>
    <x-page-header :title="__('Orçamento')" :subtitle="__('#:id · criado em :date', ['id' => $quote['id'], 'date' => \App\Support\Formatter::date($quote['created_at'])])" :back="$cameFromConversation && $this->conversation ? route('mensagens.show', $this->conversation['id']) : route('orcamentos.index')">
        <x-slot:actions>
            @if (\App\Support\Demo\QuoteRepository::isEditable($quote))
                <x-button variant="secondary" size="sm" :href="route('orcamentos.edit', $quote['id'])" icon="pencil">{{ __('Editar') }}</x-button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($notice)
        <p class="mb-4 flex items-start gap-2 rounded-control bg-success-soft px-3 py-2 text-sm text-success" role="status">
            <x-icon name="check-circle" class="mt-0.5 size-4 shrink-0" />
            {{ $notice }}
        </p>
    @endif

    @if (\App\Support\Demo\QuoteRepository::awaitsReview($quote))
        <div class="mb-4 rounded-card border border-info/30 bg-info-soft p-4" role="status" data-revisar-ia>
            <div class="flex items-start gap-3">
                <span class="grid size-10 shrink-0 place-items-center rounded-full bg-surface text-info"><x-icon name="sparkles" class="size-5" /></span>
                <div class="min-w-0 flex-1">
                    <p class="font-semibold text-ink">
                        {{ $quote['status'] === 'Aprovado' ? __('O assistente marcou como aprovado') : __('O assistente marcou como recusado') }}
                    </p>
                    @if (! empty($quote['assistant_evidence']))
                        <p class="mt-0.5 text-sm text-ink">{{ __(':name escreveu: “:text”', ['name' => strtok($quote['client_name'], ' '), 'text' => $quote['assistant_evidence']]) }}</p>
                    @endif
                    <p class="mt-1 text-sm text-muted">{{ __('Está certo? Se o assistente entendeu errado, desfaça e o orçamento volta a aguardar a resposta.') }}</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <x-button size="sm" icon="check" wire:click="confirmAssistantAnswer" wire:loading.attr="disabled" data-confirmar-ia>{{ __('Está certo') }}</x-button>
                        @if (\App\Support\Demo\QuoteRepository::canUndoAssistantAnswer($quote))
                            <x-button size="sm" variant="secondary" icon="arrow-path" wire:click="undoAssistantAnswer" wire:loading.attr="disabled" data-desfazer-ia>{{ __('Desfazer') }}</x-button>
                        @endif
                        @if ($this->conversation)
                            <x-button size="sm" variant="ghost" icon="whatsapp" :href="route('mensagens.show', $this->conversation['id'])">{{ __('Ver conversa') }}</x-button>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    @endif

    @if ($error)
        <p class="mb-4 flex items-start gap-2 rounded-control bg-danger-soft px-3 py-2 text-sm text-danger" role="alert">
            <x-icon name="alert" class="mt-0.5 size-4 shrink-0" />
            {{ $error }}
        </p>
    @endif

    <div class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start lg:gap-6">
        <div class="min-w-0 space-y-4">
            {{-- Cliente --}}
            <x-card :padding="false">
                <div class="flex items-center gap-3 p-4">
                    <span class="grid size-11 shrink-0 place-items-center rounded-full bg-brand-soft text-brand"><x-icon name="user" /></span>
                    <div class="min-w-0 flex-1">
                        <p class="text-xs text-muted">{{ __('Cliente') }}</p>
                        <p class="truncate text-lg font-semibold text-ink">{{ $quote['client_name'] }}</p>
                        @if ($client)
                            <p class="truncate text-sm text-muted">{{ $client['phone'] }}{{ $client['details'] ? ' · '.$client['details'] : '' }}</p>
                        @endif
                        <span class="mt-1 block sm:hidden"><x-badge>{{ __($quote['status']) }}</x-badge></span>
                    </div>
                    <span class="hidden shrink-0 sm:block"><x-badge data-situacao>{{ __($quote['status']) }}</x-badge></span>
                </div>
                <div class="flex flex-wrap gap-2 border-t border-line px-4 py-3">
                    @if ($client && $client['url'])
                        <x-button variant="ghost" size="sm" :href="$client['url']" icon="user">{{ __('Ver cliente') }}</x-button>
                    @endif
                    @if ($this->conversation)
                        <x-button variant="ghost" size="sm" :href="route('mensagens.show', $this->conversation['id'])" icon="whatsapp">{{ __('Conversa') }}</x-button>
                    @endif
                </div>
            </x-card>

            {{-- Itens --}}
            <x-card>
                <h2 class="font-semibold text-ink">{{ __('Itens do orçamento') }}</h2>
                <ul class="mt-2 divide-y divide-line">
                    @foreach ($quote['items'] as $item)
                        <li class="flex items-start justify-between gap-3 py-3" wire:key="item-{{ $loop->index }}">
                            <div class="min-w-0">
                                <p class="font-medium text-ink">{{ $item['name'] }}</p>
                                <p class="text-sm text-muted">{{ $item['quantity'] }} {{ __('un.') }} × {{ \App\Support\Formatter::money($item['unit_price']) }}</p>
                            </div>
                            <p class="shrink-0 font-semibold text-ink">{{ \App\Support\Formatter::money($item['quantity'] * $item['unit_price']) }}</p>
                        </li>
                    @endforeach
                </ul>

                <dl class="mt-2 space-y-2 border-t border-line pt-3 text-sm">
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted">{{ __('Subtotal') }}</dt>
                        <dd class="font-medium text-ink" data-subtotal>{{ \App\Support\Formatter::money($summary['subtotal']) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted">{{ __('Desconto') }}{{ ($quote['discount_type'] ?? 'amount') === 'percent' && $summary['discount'] > 0 ? ' ('.\App\Support\Formatter::moneyInput($quote['discount_value']).'%)' : '' }}{{ ! empty($quote['discount_reason']) ? ' · '.$quote['discount_reason'] : '' }}</dt>
                        <dd class="font-medium text-ink" data-desconto>{{ $summary['discount'] > 0 ? '- ' : '' }}{{ \App\Support\Formatter::money($summary['discount']) }}</dd>
                    </div>
                    <div class="flex items-baseline justify-between gap-3 border-t border-line pt-3">
                        <dt class="text-lg font-bold text-ink">{{ __('Total') }}</dt>
                        <dd class="text-xl font-bold text-ink" data-total>{{ \App\Support\Formatter::money($summary['total']) }}</dd>
                    </div>
                </dl>
            </x-card>

            {{-- Condições --}}
            <x-card class="space-y-2 text-sm">
                <h2 class="font-semibold text-ink">{{ __('Condições') }}</h2>
                <p class="whitespace-pre-line text-ink">{{ $quote['conditions'] ?: __('Nenhuma condição informada.') }}</p>
                @if ($quote['valid_until'] ?? null)
                    <p class="flex items-center gap-2 text-muted"><x-icon name="clock" class="size-4" /> {{ __('Válido até :date', ['date' => \App\Support\Formatter::date($quote['valid_until'])]) }}</p>
                @endif
            </x-card>
        </div>

        {{-- Ações e acompanhamento --}}
        <div class="space-y-4 lg:sticky lg:top-6">
            <x-card class="space-y-3" data-acoes>
                @if (in_array('send', $actions, true))
                    @if ($this->deliveryProblem)
                        <p class="flex items-start gap-2 rounded-control bg-warning-soft px-3 py-2 text-sm text-warning-strong" role="note" data-aviso-envio>
                            <x-icon name="info" class="mt-0.5 size-4 shrink-0" />
                            {{ $this->deliveryProblem }}
                        </p>
                    @else
                        <p class="text-sm text-muted">{{ __('Confira os itens e envie. O cliente recebe a mensagem no WhatsApp.') }}</p>
                    @endif
                    <x-button variant="success" size="lg" block icon="whatsapp" x-on:click="$dispatch('open-modal', 'enviar-orcamento')" :disabled="(bool) $this->deliveryProblem">{{ __('Enviar pelo WhatsApp') }}</x-button>
                    <x-button variant="ghost" size="sm" block icon="trash" x-on:click="$dispatch('open-modal', 'excluir-rascunho')">{{ __('Excluir rascunho') }}</x-button>
                @elseif ($isWaiting)
                    <p class="text-sm text-muted">
                        {{ __('Último envio em :date. O cliente já respondeu?', ['date' => \App\Support\Formatter::dateTime($quote['reminded_at'] ?? $quote['sent_at'])]) }}
                    </p>
                    <x-button size="lg" block icon="check" x-on:click="$dispatch('open-modal', 'aprovar-orcamento')">{{ __('Cliente aprovou') }}</x-button>
                    <div class="grid grid-cols-2 gap-2">
                        <x-button variant="secondary" icon="x" x-on:click="$dispatch('open-modal', 'recusar-orcamento')">{{ __('Recusou') }}</x-button>
                        <x-button variant="secondary" icon="bell" wire:click="remind" wire:loading.attr="disabled" wire:target="remind" :disabled="(bool) $this->deliveryProblem" :title="$this->deliveryProblem">{{ __('Lembrar') }}</x-button>
                    </div>
                    <x-button variant="ghost" size="sm" block x-on:click="$dispatch('open-modal', 'cancelar-orcamento')">{{ __('Cancelar orçamento') }}</x-button>
                @elseif ($quote['status'] === 'Aprovado')
                    @if ($this->serviceOrder)
                        <div class="flex items-start gap-3" data-ordem-servico>
                            <span class="grid size-11 shrink-0 place-items-center rounded-full bg-success-soft text-success"><x-icon name="clipboard-check" /></span>
                            <div class="min-w-0">
                                <p class="font-semibold text-ink">{{ __('Ordem de serviço #:id', ['id' => $this->serviceOrder['id']]) }}</p>
                                <p class="text-sm text-muted">{{ $this->serviceOrder['service'] }}</p>
                                <x-badge class="mt-1">{{ __($this->serviceOrder['status']) }}</x-badge>
                            </div>
                        </div>
                        @if ($this->serviceOrder['status'] === 'Aguardando execução')
                            <x-button size="lg" block :href="route('agenda.create', ['ordem' => $this->serviceOrder['id']])" icon="calendar" data-agendar-ordem>{{ __('Agendar serviço') }}</x-button>
                        @endif
                        <x-button variant="secondary" block :href="route('ordens-de-servico.show', $this->serviceOrder['id'])" icon-right="arrow-right" data-ver-ordem>{{ __('Ver ordem de serviço') }}</x-button>
                    @elseif (in_array('generate_order', $actions, true))
                        <p class="text-sm text-muted">{{ __('Aprovado! Gere a ordem de serviço para organizar a execução.') }}</p>
                        <x-button size="lg" block icon="clipboard-check" wire:click="generateServiceOrder" wire:loading.attr="disabled" wire:target="generateServiceOrder">{{ __('Gerar ordem de serviço') }}</x-button>
                        <x-button variant="ghost" size="sm" block x-on:click="$dispatch('open-modal', 'cancelar-orcamento')">{{ __('Cancelar orçamento') }}</x-button>
                    @else
                        <p class="text-sm text-muted">{{ __('Aprovado! Combine a data do serviço com o cliente.') }}</p>
                        @if ($this->conversation)
                            <x-button size="lg" block :href="route('mensagens.show', $this->conversation['id'])" icon="whatsapp">{{ __('Abrir conversa') }}</x-button>
                        @endif
                        <x-button variant="ghost" size="sm" block x-on:click="$dispatch('open-modal', 'cancelar-orcamento')">{{ __('Cancelar orçamento') }}</x-button>
                    @endif
                @else
                    <p class="text-sm text-muted">
                        @if ($quote['status'] === 'Recusado')
                            {{ ! empty($quote['refusal_reason']) ? __('O cliente recusou: “:reason”', ['reason' => $quote['refusal_reason']]) : __('O cliente recusou.') }}
                        @elseif ($quote['status'] === 'Expirado')
                            {{ __('O prazo de validade acabou sem resposta.') }}
                        @else
                            {{ __('Este orçamento foi cancelado.') }}
                        @endif
                    </p>
                    <x-button variant="secondary" block icon="arrow-path" wire:click="duplicate">{{ __('Fazer novo orçamento') }}</x-button>
                @endif
            </x-card>

            <x-card>
                <h2 class="font-semibold text-ink">{{ __('Acompanhamento') }}</h2>
                <ol class="mt-3 space-y-3">
                    @foreach (app(\App\Support\Demo\QuoteRepository::class)->history($quote) as $event)
                        <li class="flex gap-3 text-sm" wire:key="evento-{{ $loop->index }}">
                            <span class="grid size-8 shrink-0 place-items-center rounded-full bg-brand-soft text-brand"><x-icon :name="$event['icon']" class="size-4" /></span>
                            <div class="min-w-0">
                                <p class="font-medium text-ink">{{ __($event['title']) }}</p>
                                <p class="text-xs text-muted">{{ \App\Support\Formatter::dateTime($event['date']) }}</p>
                                @if ($event['description'])
                                    <p class="mt-0.5 text-muted">“{{ $event['description'] }}”</p>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            </x-card>
        </div>
    </div>

    {{-- Confirmações --}}
    <x-modal name="enviar-orcamento" :title="__('Enviar pelo WhatsApp?')" :description="$client ? __('Esta mensagem vai para :client, no número :phone.', ['client' => $quote['client_name'], 'phone' => $client['phone']]) : __('Esta mensagem vai para :client.', ['client' => $quote['client_name']])" icon="whatsapp" variant="success">
        <pre class="max-h-64 overflow-y-auto rounded-control bg-success-soft/60 p-3 font-sans text-sm whitespace-pre-wrap text-ink" data-previa-mensagem>{{ $this->whatsappPreview }}</pre>
        <x-slot:confirm>
            <x-button variant="success" icon="send" x-on:click="open = false" wire:click="send">{{ __('Enviar') }}</x-button>
        </x-slot:confirm>
    </x-modal>

    <x-modal name="aprovar-orcamento" :title="__('O cliente aprovou?')" :description="__('Orçamento de :amount para :client.', ['amount' => \App\Support\Formatter::money($summary['total']), 'client' => $quote['client_name']])" icon="check-circle" variant="success">
        @if (app(\App\Support\Demo\QuoteRepository::class)->supportsServiceOrders())
            <label class="flex min-h-11 cursor-pointer items-start gap-3 text-sm text-ink">
                <input type="checkbox" wire:model="generateOrderOnApproval" class="mt-0.5 size-5 shrink-0 rounded border-line accent-brand">
                <span>{{ __('Já criar a ordem de serviço') }}</span>
            </label>
        @endif
        <x-slot:confirm>
            <x-button variant="success" icon="check" x-on:click="open = false" wire:click="approve">{{ __('Sim, aprovou') }}</x-button>
        </x-slot:confirm>
    </x-modal>

    <x-modal name="recusar-orcamento" :title="__('O cliente recusou?')" :description="__('Anotar o motivo ajuda nos próximos orçamentos.')" icon="x" variant="danger">
        <x-input :label="__('Motivo (opcional)')" wire:model="refusalReason" :placeholder="__('Ex.: achou caro')" />
        <x-slot:confirm>
            <x-button variant="danger" x-on:click="open = false" wire:click="refuse">{{ __('Marcar como recusado') }}</x-button>
        </x-slot:confirm>
    </x-modal>

    <x-modal name="cancelar-orcamento" :title="__('Cancelar este orçamento?')" :description="__('Ele fica guardado no histórico do cliente como cancelado.')" icon="alert" variant="danger" :confirm-label="__('Cancelar orçamento')" :cancel-label="__('Voltar')" confirm-action="cancel" />

    <x-modal name="excluir-rascunho" :title="__('Excluir este rascunho?')" :description="__('O rascunho ainda não foi enviado e será apagado.')" icon="trash" variant="danger" :confirm-label="__('Excluir')" :cancel-label="__('Voltar')" confirm-action="deleteDraft" />
</div>
