<?php

use App\Enums\TriageDecision;
use App\Support\ConversationInbox;
use App\Support\Demo\QuoteRepository;
use App\Support\Formatter;
use App\Support\QuoteRecipients;
use App\Support\Triage\TriageCard;
use App\Support\WhatsApp\MessageMedia;
use App\Support\WhatsApp\ServiceWindowClosed;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Mensagens (§7.2 e §9): caixa de entrada do WhatsApp com busca e filtros e, ao lado (desktop) ou em tela cheia
 * (celular), a conversa com histórico, envio simulado e sugestões do assistente que só saem com ação do prestador
 * (ou, com a resposta automática ligada nas conversas reais, respostas enviadas pelo próprio assistente).
 *
 * Com um número do WhatsApp conectado, mostra as conversas reais (envio pela Cloud API, janela de 24 h e atualização
 * automática); sem ele, os dados de demonstração.
 *
 * Simulações (demonstração): ?simular=vazio (caixa de entrada sem conversas) e ?simular=falha-envio (o próximo envio falha).
 */
new #[Title('Mensagens')] class extends Component
{
    use WithFileUploads;

    public ?int $conversationId = null;

    #[Url(as: 'filtro', except: 'todas')]
    public string $filter = 'todas';

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    public string $draft = '';

    /**
     * Arquivo escolhido para enviar (foto, vídeo, áudio ou documento); o texto da caixa vira a legenda.
     */
    public ?TemporaryUploadedFile $attachment = null;

    public bool $editingSuggestion = false;

    public bool $simulateEmpty = false;

    public bool $simulateSendFailure = false;

    public ?string $notice = null;

    /**
     * Resposta automática (Modo Copiloto) da organização; só aparece com o WhatsApp conectado.
     */
    public bool $autoReply = false;

    private const SEND_FAILED_NOTICE = 'Não foi possível enviar pelo WhatsApp. Toque em "Tentar de novo".';

    private const WINDOW_CLOSED_NOTICE = 'Não foi possível enviar: a janela de 24 horas desta conversa fechou.';

    public function mount(?int $conversation = null): void
    {
        $this->simulateEmpty = request()->query('simular') === 'vazio';
        $this->simulateSendFailure = request()->query('simular') === 'falha-envio';

        $this->autoReply = $this->inbox()->autoReplyEnabled();
        $this->notice = session('conversation_notice');

        if (! array_key_exists($this->filter, ConversationInbox::FILTERS)) {
            $this->filter = 'todas';
        }

        if ($conversation !== null) {
            $inbox = $this->inbox();
            $inbox->findOrFail($conversation);
            $inbox->markAsRead($conversation);
            $this->conversationId = $conversation;
        }
    }

    /**
     * Desligar vale na hora; ligar pede confirmação antes (§9.3).
     */
    public function updatedAutoReply(bool $enabled): void
    {
        if ($enabled) {
            $this->autoReply = false;
            $this->dispatch('open-modal', name: 'ligar-resposta-automatica');

            return;
        }

        $this->inbox()->setAutoReply(false);
    }

    public function enableAutoReply(): void
    {
        $this->inbox()->setAutoReply(true);
        $this->autoReply = true;
    }

    public function setFilter(string $filter): void
    {
        $this->filter = array_key_exists($filter, ConversationInbox::FILTERS) ? $filter : 'todas';
    }

    public function clearSearch(): void
    {
        $this->search = '';
        $this->filter = 'todas';
    }

    /**
     * Envia a mensagem escrita pelo prestador (simulação).
     */
    public function send(): void
    {
        if ($this->attachment !== null) {
            $this->sendAttachment();

            return;
        }

        $this->validate(
            ['draft' => ['required', 'string', 'max:1000']],
            [
                'draft.required' => __('Escreva a mensagem antes de enviar.'),
                'draft.max' => __('A mensagem pode ter até 1.000 caracteres.'),
            ],
            ['draft' => __('mensagem')],
        );

        $this->deliver($this->draft, fromSuggestion: $this->editingSuggestion);

        $this->reset('draft', 'editingSuggestion');
    }

    public function removeAttachment(): void
    {
        $this->attachment = null;
        $this->resetValidation('attachment');
    }

    /**
     * Valida o arquivo assim que é escolhido, para o prestador saber antes de tocar em enviar.
     */
    public function updatedAttachment(): void
    {
        $this->validateAttachment();
    }

    /**
     * Envia o arquivo escolhido, com o texto da caixa como legenda.
     */
    public function sendAttachment(): void
    {
        $this->validateAttachment();

        try {
            $this->inbox()->sendFile($this->requireConversationId(), $this->attachment, $this->draft);
        } catch (ServiceWindowClosed) {
            $this->notice = __(self::WINDOW_CLOSED_NOTICE);
            $this->refreshConversation();

            return;
        }

        $this->reset('draft', 'editingSuggestion', 'attachment');
        $this->refreshConversation();
        $this->notice = $this->lastSendFailed() ? __(self::SEND_FAILED_NOTICE) : null;
        $this->dispatch('message-sent');
    }

    /**
     * Envia a sugestão do assistente como está. Só acontece quando o prestador toca em "Enviar sugestão".
     */
    public function sendSuggestion(): void
    {
        $suggestion = $this->suggestion;

        if ($suggestion === null) {
            return;
        }

        $this->deliver($suggestion['body'], fromSuggestion: true);
    }

    /**
     * Leva a sugestão para a caixa de texto, para o prestador ajustar antes de enviar.
     */
    public function editSuggestion(): void
    {
        $suggestion = $this->suggestion;

        if ($suggestion === null) {
            return;
        }

        $this->draft = $suggestion['body'];
        $this->editingSuggestion = true;
        $this->resetValidation();
        $this->dispatch('focus-composer');
    }

    public function dismissSuggestion(): void
    {
        $this->inbox()->dismissSuggestion($this->requireConversationId());
        $this->editingSuggestion = false;
        $this->notice = __('Sugestão descartada. Responda do seu jeito.');
        $this->refreshConversation();
    }

    public function retry(int $messageIndex): void
    {
        try {
            $this->inbox()->retry($this->requireConversationId(), $messageIndex);
            $this->notice = $this->lastSendFailed() ? __(self::SEND_FAILED_NOTICE) : null;
        } catch (ServiceWindowClosed) {
            $this->notice = __(self::WINDOW_CLOSED_NOTICE);
        }

        $this->refreshConversation();
    }

    /**
     * Atualização periódica das conversas reais: traz mensagens novas e mantém lida a conversa aberta.
     */
    public function refreshInbox(): void
    {
        if ($this->conversationId !== null) {
            $this->inbox()->markAsRead($this->conversationId);
        }

        $this->refreshConversation();
    }

    public function resolveHumanAttention(): void
    {
        $this->inbox()->resolveHumanAttention($this->requireConversationId());
        $this->notice = __('Pronto. A conversa saiu da lista de atenção.');
        $this->refreshConversation();
    }

    public function confirmContact(): void
    {
        $this->inbox()->confirmContact($this->requireConversationId());
        $this->notice = __('Contato salvo nos seus clientes.');
        $this->refreshConversation();
    }

    /**
     * "Vou atender": guarda a decisão e salva o contato nos clientes com o nome da ficha.
     */
    public function acceptTriage(): void
    {
        $this->inbox()->decideTriage($this->requireConversationId(), TriageDecision::Accepted->value);
        $this->refreshConversation();
        $this->notice = __('Pronto! :name está nos seus clientes.', ['name' => $this->conversation['contact_name'] ?? __('O cliente')]);
    }

    /**
     * "Não vou atender": guarda a decisão e deixa uma resposta educada na caixa de texto. Nada é enviado sem o prestador.
     */
    public function declineTriage(): void
    {
        $this->inbox()->decideTriage($this->requireConversationId(), TriageDecision::Declined->value);
        $this->refreshConversation();

        $this->draft = TriageCard::declineMessage((string) ($this->conversation['contact_name'] ?? ''));
        $this->editingSuggestion = false;
        $this->resetValidation();
        $this->notice = __('Deixamos uma resposta educada pronta. Confira e envie se quiser.');
        $this->dispatch('focus-composer');
    }

    public function undoTriageDecision(): void
    {
        $this->inbox()->decideTriage($this->requireConversationId(), null);
        $this->notice = null;
        $this->refreshConversation();
    }

    /**
     * Ficha de triagem da conversa aberta, pronta para a tela.
     *
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function triage(): ?array
    {
        return TriageCard::present($this->conversation['triage'] ?? null);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function conversations(): Collection
    {
        if ($this->simulateEmpty) {
            return collect();
        }

        return $this->inbox()->search($this->filter, $this->search);
    }

    /**
     * @return array<string, int>
     */
    #[Computed]
    public function filterCounts(): array
    {
        if ($this->simulateEmpty) {
            return array_fill_keys(array_keys(ConversationInbox::FILTERS), 0);
        }

        return $this->inbox()->filterCounts();
    }

    #[Computed]
    public function hasConversations(): bool
    {
        return ! $this->simulateEmpty && $this->inbox()->all()->isNotEmpty();
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function conversation(): ?array
    {
        return $this->conversationId === null ? null : $this->inbox()->find($this->conversationId);
    }

    /**
     * Orçamento em andamento do cliente desta conversa, para abrir com um toque.
     *
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function latestQuote(): ?array
    {
        if ($this->conversation === null) {
            return null;
        }

        $clientId = app(QuoteRecipients::class)->resolveLink($this->conversation['client_id'], $this->conversation['id'])['client_id'];

        return $clientId === null ? null : app(QuoteRepository::class)->latestInProgressFor($clientId);
    }

    /**
     * @return array{body: string, reason: string}|null
     */
    #[Computed]
    public function suggestion(): ?array
    {
        return $this->conversation === null ? null : $this->inbox()->pendingSuggestion($this->conversation);
    }

    /**
     * Mensagens agrupadas por dia ("Hoje", "Ontem", "Seg, 07/12"), mantendo o índice original de cada uma.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    #[Computed]
    public function messagesByDay(): array
    {
        $groups = [];

        foreach ($this->conversation['messages'] ?? [] as $index => $message) {
            $groups[$this->dayLabel($message['sent_at'])][$index] = $message;
        }

        return $groups;
    }

    /**
     * Link para uma conversa mantendo o filtro e a busca atuais.
     */
    public function conversationUrl(int $id): string
    {
        $query = Arr::query(array_filter([
            'filtro' => $this->filter !== 'todas' ? $this->filter : null,
            'busca' => $this->search !== '' ? $this->search : null,
        ]));

        return route('mensagens.show', $id).($query !== '' ? '?'.$query : '');
    }

    public function dayLabel(CarbonInterface $date): string
    {
        return match (true) {
            $date->isToday() => __('Hoje'),
            $date->isYesterday() => __('Ontem'),
            default => Formatter::weekday($date).', '.Formatter::date($date),
        };
    }

    private function deliver(string $body, bool $fromSuggestion): void
    {
        $failed = $this->simulateSendFailure && ! $this->inbox()->isLive();
        $this->simulateSendFailure = false;

        try {
            $this->inbox()->send($this->requireConversationId(), $body, $fromSuggestion, $failed);
        } catch (ServiceWindowClosed) {
            $this->notice = __(self::WINDOW_CLOSED_NOTICE);
            $this->refreshConversation();

            return;
        }

        $this->refreshConversation();
        $this->notice = match (true) {
            $failed => __('Não foi possível enviar. Confira sua internet e toque em "Tentar de novo".'),
            $this->lastSendFailed() => __(self::SEND_FAILED_NOTICE),
            default => null,
        };
        $this->dispatch('message-sent');
    }

    /**
     * Tamanho máximo conforme o tipo que o WhatsApp vai usar: foto 5 MB, vídeo e áudio 16 MB, documento 100 MB.
     */
    private function validateAttachment(): void
    {
        $this->validate(
            [
                'attachment' => ['required', 'file', 'max:'.(MessageMedia::MAX_BYTES / 1024)],
                'draft' => ['nullable', 'string', 'max:1000'],
            ],
            [
                'attachment.required' => __('Escolha um arquivo para enviar.'),
                'attachment.file' => __('Não foi possível ler este arquivo. Tente de novo.'),
                'attachment.max' => __('O arquivo pode ter até 100 MB.'),
                'attachment.uploaded' => __('Não foi possível carregar o arquivo. Confira o tamanho e tente de novo.'),
                'draft.max' => __('A legenda pode ter até 1.000 caracteres.'),
            ],
        );

        $media = app(MessageMedia::class);
        $type = $media->sendTypeFor((string) ($this->attachment->getMimeType() ?: $this->attachment->getClientMimeType()));
        $limit = $media->sendLimitFor($type);

        if ($this->attachment->getSize() > $limit) {
            $message = [
                'image' => __('Fotos podem ter até :size MB no WhatsApp.', ['size' => intdiv($limit, 1024 * 1024)]),
                'video' => __('Vídeos podem ter até :size MB no WhatsApp.', ['size' => intdiv($limit, 1024 * 1024)]),
                'audio' => __('Áudios podem ter até :size MB no WhatsApp.', ['size' => intdiv($limit, 1024 * 1024)]),
            ][$type] ?? __('Arquivos podem ter até :size MB no WhatsApp.', ['size' => intdiv($limit, 1024 * 1024)]);

            throw ValidationException::withMessages(['attachment' => $message]);
        }
    }

    /**
     * Avisos de falha (envio que não saiu) aparecem em vermelho; os demais, em verde.
     */
    public function noticeIsError(): bool
    {
        return $this->notice !== null && str_starts_with($this->notice, __('Não foi possível'));
    }

    private function lastSendFailed(): bool
    {
        $conversation = $this->conversation;

        return $conversation !== null && ! empty($this->inbox()->lastMessage($conversation)['failed']);
    }

    private function inbox(): ConversationInbox
    {
        return app(ConversationInbox::class);
    }

    private function requireConversationId(): int
    {
        return $this->conversationId ?? abort(404);
    }

    private function refreshConversation(): void
    {
        unset($this->conversation, $this->suggestion, $this->triage, $this->messagesByDay, $this->conversations, $this->filterCounts);
    }
};
?>

@php
    $conversation = $this->conversation;
    $repository = app(\App\Support\ConversationInbox::class);
    $isLive = $repository->isLive();
@endphp

<div class="lg:flex lg:h-full" @if ($isLive) wire:poll.10s.visible="refreshInbox" @endif>
    {{-- Caixa de entrada --}}
    <section @class(['flex-col lg:flex lg:w-[24rem] lg:min-h-0 lg:shrink-0 lg:border-r lg:border-line lg:bg-surface lg:px-4 xl:w-[26rem]', 'hidden' => $conversation, 'flex' => ! $conversation]) aria-labelledby="titulo-mensagens">
        <x-page-header compact :title="__('Mensagens')" id="titulo-mensagens" :subtitle="$isLive ? __('WhatsApp conectado').' · '.$repository->connectedNumber() : ($this->hasConversations ? __('Conversas do WhatsApp') : null)">
            @if ($isLive)
                <x-slot:actions>
                    <label
                        for="campo-resposta-automatica"
                        class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-control px-2 text-sm font-semibold text-ink hover:bg-brand-soft"
                        title="{{ $autoReply ? __('Ligada: o assistente responde sozinho o que você ensinou e chama você em desconto, reclamação e agendamento.') : __('Desligada: o assistente só sugere, e você decide o que enviar.') }}"
                        data-resposta-automatica
                    >
                        <x-icon name="sparkles" class="size-4 text-muted" />
                        <span aria-hidden="true">{{ __('Automática') }}</span>
                        <span class="relative inline-flex shrink-0">
                            <input id="campo-resposta-automatica" type="checkbox" role="switch" aria-label="{{ __('Resposta automática') }}" wire:model.live="autoReply" class="peer sr-only">
                            <span class="h-5 w-9 rounded-full bg-line transition-colors peer-checked:bg-success peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-brand" aria-hidden="true"></span>
                            <span class="pointer-events-none absolute top-0.5 left-0.5 size-4 rounded-full bg-white shadow-card transition-transform peer-checked:translate-x-4" aria-hidden="true"></span>
                        </span>
                    </label>
                </x-slot:actions>
            @endif
        </x-page-header>

        @if ($isLive)
            <x-modal
                name="ligar-resposta-automatica"
                :title="__('Ligar a resposta automática?')"
                :description="__('O assistente vai responder seus clientes na hora, usando só o que você cadastrou e ensinou: serviços, preços, região e forma de trabalhar. Pedidos de desconto, reclamações, agendamentos e dúvidas continuam com você. Dá para desligar a qualquer momento.')"
                icon="sparkles"
                :confirm-label="__('Ligar resposta automática')"
                :cancel-label="__('Agora não')"
                confirm-action="enableAutoReply"
            />
        @endif

        @if (! $this->hasConversations)
            <x-empty-state icon="chat" :title="__('Nenhuma conversa ainda')" :description="__('Quando seus clientes escreverem no WhatsApp, as conversas aparecem aqui com sugestões de resposta do assistente.')">
                @if ($isLive)
                    <x-badge tone="success" icon="whatsapp">{{ __('WhatsApp conectado') }} · {{ $repository->connectedNumber() }}</x-badge>
                @else
                    <x-button variant="success" size="sm" icon="whatsapp" :href="route('whatsapp.conexao')">{{ __('Conectar seu WhatsApp') }}</x-button>
                @endif
            </x-empty-state>
        @else
            <div class="flex items-center gap-2">
                <x-search-input id="busca-conversas" :label="__('Buscar conversa')" wire:model.live.debounce.300ms="search" :placeholder="__('Buscar por nome, telefone ou mensagem')" class="min-w-0 flex-1" />

                <x-filter-menu :label="__('Filtrar conversas')" :options="\App\Support\ConversationInbox::FILTERS" :counts="$this->filterCounts" :selected="$filter" />
            </div>

            <div class="mt-2 lg:-mx-4 lg:min-h-0 lg:flex-1 lg:border-t lg:border-line" wire:loading.class="opacity-60" wire:target="search, setFilter, clearSearch">
                <p class="sr-only" wire:loading wire:target="search, setFilter">{{ __('Buscando conversas...') }}</p>

                @if ($this->conversations->isEmpty())
                    <x-empty-state icon="search" :title="__('Nenhuma conversa encontrada')" :description="$search !== '' ? __('Nada com “:search”. Confira o nome ou tente outra palavra.', ['search' => $search]) : __('Nenhuma conversa neste filtro agora.')">
                        <x-button variant="secondary" size="sm" wire:click="clearSearch" icon="x">{{ __('Limpar busca e filtro') }}</x-button>
                    </x-empty-state>
                @else
                    <x-card :padding="false" class="overflow-hidden lg:h-full lg:overflow-y-auto lg:rounded-none lg:shadow-none">
                        <ul class="divide-y divide-line">
                            @foreach ($this->conversations as $item)
                                @php
                                    $lastMessage = $repository->lastMessage($item);
                                    $isSelected = $conversation && $conversation['id'] === $item['id'];
                                    $preview = match ($lastMessage['from']) {
                                        'client' => '',
                                        'assistant' => __('Assistente').': ',
                                        default => __('Você').': ',
                                    }.$lastMessage['body'];
                                @endphp
                                <li wire:key="conversa-{{ $item['id'] }}">
                                    <x-list-item
                                        :href="$this->conversationUrl($item['id'])"
                                        :avatar="$item['contact_name']"
                                        :title="$item['contact_name']"
                                        :subtitle="$preview"
                                        :meta="\App\Support\Formatter::relative($lastMessage['sent_at'])"
                                        :count="$item['unread'] ?: null"
                                        :aria-current="$isSelected ? 'true' : null"
                                        :class="$isSelected ? 'bg-brand-soft' : ''"
                                        data-conversa="{{ $item['id'] }}"
                                    >
                                        @if ($item['is_new_contact'])
                                            <x-badge tone="info">{{ __('Novo contato') }}</x-badge>
                                        @endif
                                        @if ($item['needs_human'])
                                            <x-badge tone="warning" icon="alert">{{ __('Precisa de você') }}</x-badge>
                                        @elseif ($repository->pendingSuggestion($item))
                                            <x-badge tone="neutral" icon="sparkles">{{ __('Sugestão pronta') }}</x-badge>
                                        @endif
                                        @php $itemTriage = \App\Support\Triage\TriageCard::present($item['triage'] ?? null); @endphp
                                        @if ($itemTriage && $itemTriage['pending'])
                                            <x-badge :tone="$itemTriage['tone']" icon="clipboard-check" data-selo-ficha="{{ $itemTriage['status'] }}">{{ $itemTriage['status_label'] }}</x-badge>
                                        @endif
                                    </x-list-item>
                                </li>
                            @endforeach
                        </ul>
                    </x-card>
                @endif
            </div>
        @endif
    </section>

    {{-- Conversa: tela cheia no celular, painel ao lado no desktop --}}
    @if ($conversation)
        @php
            $suggestion = $this->suggestion;
            $phoneDigits = preg_replace('/\D/', '', $conversation['phone']);
        @endphp
        <section
            class="fixed inset-0 z-40 flex flex-col bg-background lg:static lg:z-auto lg:min-w-0 lg:flex-1 lg:overflow-hidden"
            aria-labelledby="titulo-conversa"
            x-data
            x-on:message-sent.window="$nextTick(() => $refs.history.scrollTop = $refs.history.scrollHeight)"
            x-on:focus-composer.window="$nextTick(() => { $refs.composer.focus(); $refs.composer.setSelectionRange($refs.composer.value.length, $refs.composer.value.length) })"
        >
            {{-- Cabeçalho da conversa --}}
            <header class="flex min-h-16 items-center gap-2 border-b border-line bg-surface px-2 py-2 pt-[max(0.5rem,env(safe-area-inset-top))] lg:px-4">
                <a href="{{ route('mensagens.index', array_filter(['filtro' => $filter !== 'todas' ? $filter : null, 'busca' => $search ?: null])) }}" class="grid size-11 shrink-0 place-items-center rounded-full text-brand hover:bg-brand-soft lg:hidden" aria-label="{{ __('Voltar para as conversas') }}">
                    <x-icon name="arrow-left" />
                </a>
                <x-avatar :name="$conversation['contact_name']" />
                <div class="min-w-0 flex-1">
                    <h2 id="titulo-conversa" class="truncate font-semibold text-ink">{{ $conversation['contact_name'] }}</h2>
                    <p class="truncate text-xs text-muted">{{ $conversation['phone'] }}@if ($conversation['is_new_contact']) · {{ __('Contato novo') }} @endif</p>
                </div>
                <div class="flex shrink-0 items-center gap-1">
                    <a href="{{ $conversation['client_id'] ? route('clientes.show', $conversation['client_id']) : route('clientes.create', ['nome' => $conversation['contact_name'], 'telefone' => $conversation['phone']]) }}" class="grid size-11 place-items-center rounded-full text-brand hover:bg-brand-soft lg:flex lg:w-auto lg:gap-2 lg:rounded-control lg:px-3 lg:text-sm lg:font-semibold" aria-label="{{ __('Ver cadastro do cliente') }}" data-atalho="cliente">
                        <x-icon name="user" class="size-5" />
                        <span class="hidden lg:inline">{{ __('Cliente') }}</span>
                    </a>
                    <a href="{{ route('orcamentos.create', array_filter(['cliente' => $conversation['client_id'], 'conversa' => $conversation['id']])) }}" class="grid size-11 place-items-center rounded-full text-brand hover:bg-brand-soft lg:flex lg:w-auto lg:gap-2 lg:rounded-control lg:border lg:border-line lg:px-3 lg:text-sm lg:font-semibold" aria-label="{{ __('Criar orçamento') }}" data-atalho="orcamento">
                        <x-icon name="document" class="size-5" />
                        <span class="hidden lg:inline">{{ __('Criar orçamento') }}</span>
                    </a>
                </div>
            </header>

            {{-- Orçamento em andamento do cliente: abre com um toque e volta pela seta --}}
            @if ($conversationQuote = $this->latestQuote)
                <a href="{{ route('orcamentos.show', ['quote' => $conversationQuote['id'], 'de' => 'conversa']) }}" wire:key="orcamento-conversa-{{ $conversationQuote['id'] }}" class="flex min-h-12 items-center gap-2 border-b border-line bg-surface px-4 py-2 hover:bg-background lg:px-6" data-orcamento-conversa="{{ $conversationQuote['id'] }}">
                    <x-icon name="document" class="size-5 shrink-0 text-brand" />
                    <span class="min-w-0 flex-1 truncate text-sm text-ink">
                        <span class="font-semibold">{{ __('Orçamento #:id', ['id' => $conversationQuote['id']]) }}</span>
                        <span class="text-muted">· {{ \App\Support\Formatter::money(app(\App\Support\Demo\QuoteRepository::class)->total($conversationQuote)) }}</span>
                    </span>
                    @if (\App\Support\Demo\QuoteRepository::awaitsReview($conversationQuote))
                        <span class="inline-flex items-center gap-1 text-xs font-semibold text-info"><x-icon name="sparkles" class="size-4" /> {{ __('Confira') }}</span>
                    @endif
                    <x-badge>{{ __($conversationQuote['status']) }}</x-badge>
                    <x-icon name="chevron-right" class="size-5 shrink-0 text-muted" />
                </a>
            @endif

            {{-- Ficha de triagem: o que o assistente já perguntou ao cliente e a decisão, que é sempre do prestador --}}
            @if ($triage = $this->triage)
                <div x-data="{ open: false }" x-on:keydown.escape.window="open = false" data-ficha="{{ $triage['status'] }}">
                    <button type="button" x-on:click="open = true" aria-haspopup="dialog" x-bind:aria-expanded="open" aria-controls="ficha-triagem" class="flex min-h-12 w-full items-center gap-2 border-b border-line bg-surface px-4 py-2 text-left hover:bg-background lg:px-6">
                        <x-icon name="clipboard-check" class="size-5 shrink-0 text-brand" />
                        <span class="min-w-0 flex-1 truncate text-sm font-semibold text-ink">{{ __('Ficha') }} · {{ $triage['script_name'] }}</span>
                        @if ($triage['pending'])
                            <x-badge :tone="$triage['tone']">{{ $triage['status_label'] }}</x-badge>
                        @else
                            <x-badge :tone="$triage['decision'] === 'aceito' ? 'success' : 'neutral'">{{ $triage['decision_label'] }}</x-badge>
                        @endif
                        <span class="hidden text-sm font-semibold text-brand sm:inline">{{ __('Ver ficha') }}</span>
                        <x-icon name="chevron-right" class="size-5 shrink-0 text-muted" />
                    </button>

                    {{-- Abre por cima da conversa: folha que sobe de baixo no celular (PWA) e janela no centro no computador --}}
                    <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-end justify-center sm:items-center sm:p-4" role="dialog" aria-modal="true" aria-labelledby="ficha-triagem-titulo">
                        <div class="absolute inset-0 bg-brand/50" x-show="open" x-transition.opacity x-on:click="open = false"></div>

                        <div id="ficha-triagem" x-show="open" x-transition x-trap.noscroll="open" class="relative flex max-h-[90dvh] w-full flex-col rounded-t-card bg-surface shadow-float sm:max-w-2xl sm:rounded-card">
                            <div class="flex items-center gap-2 border-b border-line px-4 py-3 sm:px-6">
                                <x-icon name="clipboard-check" class="size-5 shrink-0 text-brand" />
                                <h3 id="ficha-triagem-titulo" class="min-w-0 flex-1 truncate font-bold text-ink">{{ __('Ficha') }} · {{ $triage['script_name'] }}</h3>
                                @if ($triage['pending'])
                                    <x-badge :tone="$triage['tone']">{{ $triage['status_label'] }}</x-badge>
                                @else
                                    <x-badge :tone="$triage['decision'] === 'aceito' ? 'success' : 'neutral'">{{ $triage['decision_label'] }}</x-badge>
                                @endif
                                <button type="button" x-on:click="open = false" class="grid size-11 shrink-0 place-items-center rounded-full text-muted hover:bg-background" aria-label="{{ __('Fechar ficha') }}">
                                    <x-icon name="x" class="size-5" />
                                </button>
                            </div>

                            <div class="overflow-y-auto px-4 py-4 sm:px-6">
                                @if ($triage['summary'])
                                    <p class="mb-3 flex gap-1.5 rounded-control bg-background px-3 py-2 text-sm text-ink">
                                        <x-icon name="sparkles" class="mt-0.5 size-4 shrink-0 text-brand" />
                                        <span>{{ $triage['summary'] }}</span>
                                    </p>
                                @endif

                                <dl class="grid gap-x-6 gap-y-2.5 sm:grid-cols-2">
                                    @foreach ($triage['rows'] as $row)
                                        <div wire:key="ficha-campo-{{ $loop->index }}">
                                            <dt class="text-xs font-semibold text-muted">{{ $row['label'] }}@unless ($row['required']) <span class="font-normal">({{ __('opcional') }})</span>@endunless</dt>
                                            <dd class="text-[15px] text-ink">
                                                @if ($row['missing'])
                                                    <span class="text-muted italic">{{ __('Ainda não respondeu') }}</span>
                                                @elseif ($row['invalid'])
                                                    <span class="text-danger">{{ $row['value'] }} · {{ __('não parece certo, o assistente vai pedir para conferir') }}</span>
                                                @elseif ($row['sensitive'])
                                                    <span x-data="{ show: false }" class="inline-flex items-center gap-2">
                                                        <span x-text="show ? @js($row['full_value']) : @js($row['value'])">{{ $row['value'] }}</span>
                                                        <button type="button" x-on:click="show = ! show" class="inline-flex min-h-9 items-center gap-1 text-xs font-semibold text-brand underline" x-text="show ? @js(__('Esconder')) : @js(__('Mostrar'))">{{ __('Mostrar') }}</button>
                                                    </span>
                                                @else
                                                    {{ $row['value'] }}
                                                @endif
                                            </dd>
                                        </div>
                                    @endforeach
                                </dl>
                            </div>

                            <div class="border-t border-line px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] sm:px-6">
                                @if ($triage['pending'])
                                    @if ($triage['missing'] > 0)
                                        <p class="mb-3 text-sm text-muted">{{ trans_choice('Falta :count resposta|Faltam :count respostas', $triage['missing']) }}. {{ __('O assistente continua perguntando.') }}</p>
                                    @endif
                                    <div class="flex flex-wrap gap-2">
                                        <x-button size="sm" variant="success" wire:click="acceptTriage" icon="check">
                                            <span wire:loading.remove wire:target="acceptTriage">{{ __('Vou atender') }}</span>
                                            <span wire:loading wire:target="acceptTriage">{{ __('Salvando...') }}</span>
                                        </x-button>
                                        <x-button size="sm" variant="secondary" wire:click="declineTriage" icon="x">{{ __('Não vou atender') }}</x-button>
                                    </div>
                                    <p class="mt-2 flex gap-1.5 text-xs text-muted"><x-icon name="lock" class="size-4 shrink-0" /> {{ __('Só você decide. O assistente nunca diz ao cliente se ele vai ser atendido.') }}</p>
                                @else
                                    <div class="flex flex-wrap items-center gap-2">
                                        <x-button size="sm" variant="ghost" wire:click="undoTriageDecision" icon="arrow-path">{{ __('Mudar decisão') }}</x-button>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            {{-- Histórico --}}
            <div x-ref="history" x-init="$el.scrollTop = $el.scrollHeight" class="flex-1 overflow-y-auto bg-background px-4 py-4 lg:px-6" aria-live="polite">
                @if ($conversation['is_new_contact'])
                    <div class="mb-4 flex flex-col gap-3 rounded-card border border-info/20 bg-info-soft p-4 sm:flex-row sm:items-center">
                        <x-icon name="user" class="size-5 shrink-0 text-info" />
                        <p class="flex-1 text-sm text-ink">
                            <span class="font-semibold">{{ __('Contato novo.') }}</span> {{ __(':name ainda não está nos seus clientes.', ['name' => $conversation['contact_name']]) }}
                            @if ($conversation['suggested_name'] ?? null)
                                <span class="mt-1 flex items-center gap-1 text-muted" data-nome-sugerido><x-icon name="sparkles" class="size-4 shrink-0 text-info" /> {{ __('Na conversa, disse que se chama') }} <span class="font-semibold text-ink">{{ $conversation['suggested_name'] }}</span>.</span>
                            @endif
                        </p>
                        <x-button variant="secondary" size="sm" wire:click="confirmContact" icon="plus">
                            <span wire:loading.remove wire:target="confirmContact">{{ ($conversation['suggested_name'] ?? null) ? __('Salvar como :name', ['name' => $conversation['suggested_name']]) : __('Salvar como cliente') }}</span>
                            <span wire:loading wire:target="confirmContact">{{ __('Salvando...') }}</span>
                        </x-button>
                    </div>
                @endif

                @foreach ($this->messagesByDay as $day => $messages)
                    <div wire:key="dia-{{ $loop->index }}">
                        <p class="my-3 text-center"><span class="rounded-full bg-surface px-3 py-1 text-xs font-medium text-muted shadow-card">{{ $day }}</span></p>
                        <ol class="space-y-2">
                            @foreach ($messages as $index => $message)
                                @php
                                    $fromClient = $message['from'] === 'client';
                                    $failed = ! empty($message['failed']);
                                @endphp
                                <li wire:key="mensagem-{{ $index }}" @class(['flex', 'justify-start' => $fromClient, 'justify-end' => ! $fromClient]) data-mensagem="{{ $index }}">
                                    <div @class(['max-w-[85%] sm:max-w-[75%] xl:max-w-[65%]'])>
                                        <div @class([
                                            'rounded-2xl px-3.5 py-2.5 text-[15px] leading-snug shadow-card',
                                            'rounded-bl-md bg-surface text-ink' => $fromClient,
                                            'rounded-br-md bg-brand text-white' => ! $fromClient && ! $failed,
                                            'rounded-br-md border border-danger/30 bg-danger-soft text-ink' => $failed,
                                        ])>
                                            @php $media = $message['media'] ?? null; @endphp
                                            @if ($media)
                                                <div class="-mx-1 -mt-0.5 mb-1" data-arquivo="{{ $media['kind'] }}">
                                                    @switch($media['kind'])
                                                        @case('image')
                                                        @case('sticker')
                                                            <a href="{{ $media['url'] }}" target="_blank" rel="noopener" class="block" aria-label="{{ __('Abrir foto em tamanho real') }}">
                                                                <img src="{{ $media['url'] }}" alt="{{ $media['kind'] === 'sticker' ? __('Figurinha') : __('Foto enviada na conversa') }}" loading="lazy" @class(['rounded-xl object-cover', 'max-h-72 w-full' => $media['kind'] === 'image', 'size-32' => $media['kind'] === 'sticker'])>
                                                            </a>
                                                            @break
                                                        @case('video')
                                                            <video src="{{ $media['url'] }}" controls preload="metadata" class="max-h-72 w-full rounded-xl bg-black"></video>
                                                            @break
                                                        @case('audio')
                                                            <audio src="{{ $media['url'] }}" controls preload="none" class="w-64 max-w-full"></audio>
                                                            @break
                                                        @default
                                                            <a href="{{ $media['url'] }}" target="_blank" rel="noopener" @class([
                                                                'flex min-h-11 items-center gap-2 rounded-xl px-3 py-2 underline-offset-2 hover:underline',
                                                                'bg-background' => $fromClient || $failed,
                                                                'bg-white/10' => ! $fromClient && ! $failed,
                                                            ])>
                                                                <x-icon name="document" class="size-6" />
                                                                <span class="min-w-0 flex-1 truncate font-medium">{{ $media['name'] ?? __('Documento') }}</span>
                                                            </a>
                                                    @endswitch
                                                    @if ($media['kind'] !== 'audio')
                                                        <a href="{{ $media['download_url'] }}" @class(['mt-1 inline-flex min-h-9 items-center px-1 text-xs font-semibold underline', 'text-brand' => $fromClient || $failed, 'text-white/90' => ! $fromClient && ! $failed])>{{ __('Baixar') }}</a>
                                                    @endif
                                                </div>
                                                @if ($media['caption'])
                                                    <p class="break-words whitespace-pre-line">{{ $media['caption'] }}</p>
                                                @endif
                                            @else
                                                <p class="break-words whitespace-pre-line">{{ $message['body'] }}</p>
                                            @endif
                                            @if (! empty($message['media_note']))
                                                <p class="mt-1.5 flex gap-1.5 border-t border-line pt-1.5 text-sm text-muted" data-leitura-midia>
                                                    <x-icon name="sparkles" class="mt-0.5 size-4 shrink-0 text-brand" />
                                                    <span class="break-words whitespace-pre-line"><span class="font-semibold">{{ $message['media_note']['label'] }}:</span> {{ $message['media_note']['text'] }}</span>
                                                </p>
                                            @endif
                                        </div>
                                        <p @class(['mt-1 flex items-center gap-1 text-xs text-muted', 'justify-end' => ! $fromClient])>
                                            @if ($message['from'] === 'assistant')
                                                <x-icon name="sparkles" class="size-3.5" /> {{ __('Enviada pelo assistente') }} ·
                                            @elseif (! empty($message['via_assistant']))
                                                <x-icon name="sparkles" class="size-3.5" /> {{ __('Sugestão do assistente') }} ·
                                            @endif
                                            @if ($failed)
                                                <span class="font-semibold text-danger">{{ __('Não enviada') }}</span> ·
                                                <button type="button" wire:click="retry({{ $index }})" class="inline-flex min-h-9 items-center font-semibold text-brand underline">
                                                    <span wire:loading.remove wire:target="retry({{ $index }})">{{ __('Tentar de novo') }}</span>
                                                    <span wire:loading wire:target="retry({{ $index }})">{{ __('Enviando...') }}</span>
                                                </button>
                                            @else
                                                {{ \App\Support\Formatter::time($message['sent_at']) }}
                                                @unless ($fromClient)
                                                    @switch($message['status'] ?? 'sent')
                                                        @case('pending')
                                                            <x-icon name="clock" class="size-3.5" /><span class="sr-only">{{ __('enviando') }}</span>
                                                            @break
                                                        @case('read')
                                                            <x-icon name="check" class="size-3.5 text-info" /> {{ __('Lida') }}
                                                            @break
                                                        @case('delivered')
                                                            <x-icon name="check" class="size-3.5" /> {{ __('Entregue') }}
                                                            @break
                                                        @default
                                                            <x-icon name="check" class="size-3.5" /><span class="sr-only">{{ __('enviada') }}</span>
                                                    @endswitch
                                                @endunless
                                            @endif
                                        </p>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                @endforeach
            </div>

            {{-- Alertas, sugestão e caixa de texto --}}
            <div class="border-t border-line bg-surface px-4 pt-3 pb-[max(0.75rem,env(safe-area-inset-bottom))] lg:px-6">
                @if ($notice)
                    <p @class([
                        'mb-3 flex items-start gap-2 rounded-control px-3 py-2 text-sm',
                        'bg-danger-soft text-danger' => $this->noticeIsError(),
                        'bg-success-soft text-success' => ! $this->noticeIsError(),
                    ]) role="status">
                        <x-icon :name="$this->noticeIsError() ? 'wifi-off' : 'check-circle'" class="mt-0.5 size-4 shrink-0" />
                        {{ $notice }}
                    </p>
                @endif

                @if ($conversation['needs_human'])
                    <div class="mb-3 rounded-card border border-warning/30 bg-warning-soft p-3" data-alerta="atendimento-humano">
                        <div class="flex gap-2">
                            <x-icon name="alert" class="mt-0.5 size-5 shrink-0 text-warning-strong" />
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-ink">{{ __('Precisa de atendimento humano') }}</p>
                                <p class="text-sm text-ink/80">{{ __($conversation['human_reason'] ?? 'O assistente não tem certeza da resposta.') }} {{ __('Responda você mesmo.') }}</p>
                            </div>
                        </div>
                        <div class="mt-2 flex justify-end">
                            <x-button variant="ghost" size="sm" wire:click="resolveHumanAttention" icon="check">{{ __('Já resolvi') }}</x-button>
                        </div>
                    </div>
                @elseif ($suggestion && ! $editingSuggestion)
                    <div class="mb-3 rounded-card border border-line bg-background p-3" data-sugestao>
                        <p class="flex items-center gap-1.5 text-xs font-semibold tracking-wide text-muted uppercase">
                            <x-icon name="sparkles" class="size-4 text-brand" /> {{ __('Sugestão do assistente') }}
                        </p>
                        <p class="mt-1.5 text-[15px] leading-snug text-ink">{{ $suggestion['body'] }}</p>
                        <p class="mt-1.5 flex gap-1.5 text-xs text-muted"><x-icon name="info" class="size-4 shrink-0" /> {{ __($suggestion['reason']) }}</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <x-button size="sm" wire:click="sendSuggestion" icon="send">
                                <span wire:loading.remove wire:target="sendSuggestion">{{ __('Enviar sugestão') }}</span>
                                <span wire:loading wire:target="sendSuggestion">{{ __('Enviando...') }}</span>
                            </x-button>
                            <x-button variant="secondary" size="sm" wire:click="editSuggestion" icon="pencil">{{ __('Editar') }}</x-button>
                            <x-button variant="ghost" size="sm" wire:click="dismissSuggestion" icon="x">{{ __('Descartar') }}</x-button>
                        </div>
                    </div>
                @endif

                @php
                    $windowOpen = $conversation['window_open'] ?? true;
                    $windowClosesAt = $conversation['window_closes_at'] ?? null;
                @endphp

                @if (! $windowOpen)
                    <div class="rounded-card border border-line bg-background p-3" data-janela="fechada">
                        <div class="flex gap-2">
                            <x-icon name="clock" class="mt-0.5 size-5 shrink-0 text-muted" />
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-semibold text-ink">{{ __('A janela de 24 horas fechou') }}</p>
                                <p class="text-sm text-ink/80">{{ __('O WhatsApp só permite mensagens livres até 24 horas depois da última mensagem do cliente. Em breve você poderá retomar a conversa com uma mensagem pronta, aprovada pela Meta. Se :name escrever de novo, a conversa reabre.', ['name' => $conversation['contact_name']]) }}</p>
                            </div>
                        </div>
                    </div>
                @else
                @if ($windowClosesAt && $windowClosesAt->lessThan(now()->addHours(4)))
                    <p class="mb-3 flex items-center gap-2 rounded-control bg-warning-soft px-3 py-2 text-sm text-ink" data-janela="fechando">
                        <x-icon name="clock" class="size-4 shrink-0 text-warning-strong" />
                        {{ __('Responda até :time: depois disso, a janela de 24 horas do WhatsApp fecha.', ['time' => \App\Support\Formatter::time($windowClosesAt)]) }}
                    </p>
                @endif

                @if ($attachment)
                    <div class="mb-2 flex items-center gap-2 rounded-control border border-line bg-background px-3 py-2" data-anexo>
                        <x-icon name="paper-clip" class="size-5 text-brand" />
                        <p class="min-w-0 flex-1 truncate text-sm text-ink">{{ $attachment->getClientOriginalName() }} <span class="text-muted">· {{ number_format($attachment->getSize() / 1048576, 1, ',', '.') }} MB</span></p>
                        <button type="button" wire:click="removeAttachment" class="grid size-9 place-items-center rounded-full text-muted hover:bg-surface" aria-label="{{ __('Remover arquivo') }}">
                            <x-icon name="x" class="size-4" />
                        </button>
                    </div>
                @endif
                @error('attachment')
                    <p class="mb-2 text-sm text-danger" role="alert">{{ $message }}</p>
                @enderror
                <p class="mb-2 text-sm text-muted" wire:loading wire:target="attachment">{{ __('Carregando arquivo...') }}</p>

                <form wire:submit="send" class="flex items-end gap-2">
                    <label class="grid size-11 shrink-0 cursor-pointer place-items-center rounded-full text-brand hover:bg-brand-soft focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-brand" aria-label="{{ __('Anexar foto, vídeo, áudio ou documento') }}" title="{{ __('Anexar arquivo') }}">
                        <x-icon name="paper-clip" class="size-5" />
                        <input type="file" wire:model="attachment" class="sr-only">
                    </label>
                    <div class="min-w-0 flex-1">
                        <label for="campo-mensagem" class="sr-only">{{ __('Mensagem para :name', ['name' => $conversation['contact_name']]) }}</label>
                        @if ($editingSuggestion)
                            <p class="mb-1 flex items-center gap-1 text-xs text-muted"><x-icon name="pencil" class="size-3.5" /> {{ __('Editando a sugestão do assistente') }}</p>
                        @endif
                        <textarea
                            id="campo-mensagem"
                            x-ref="composer"
                            wire:model="draft"
                            rows="1"
                            placeholder="{{ $attachment ? __('Legenda (opcional)') : __('Escreva uma mensagem') }}"
                            x-on:keydown.enter="if (! $event.shiftKey && window.matchMedia('(min-width: 1024px)').matches) { $event.preventDefault(); $wire.send() }"
                            x-on:input="$el.style.height = 'auto'; $el.style.height = Math.min($el.scrollHeight, 160) + 'px'"
                            @error('draft') aria-invalid="true" aria-describedby="campo-mensagem-erro" @enderror
                            @class([
                                'block max-h-40 min-h-11 w-full resize-none rounded-control border bg-surface px-3.5 py-2.5 text-base text-ink placeholder:text-muted/80 focus:border-brand focus:ring-2 focus:ring-brand/15 focus:outline-none',
                                'border-danger' => $errors->has('draft'),
                                'border-line' => ! $errors->has('draft'),
                            ])
                        ></textarea>
                        @error('draft')
                            <p id="campo-mensagem-erro" class="mt-1 text-sm text-danger">{{ $message }}</p>
                        @enderror
                    </div>
                    <button type="submit" class="grid size-11 shrink-0 place-items-center rounded-full bg-brand text-white shadow-card hover:bg-brand-hover disabled:opacity-50" aria-label="{{ __('Enviar mensagem') }}" wire:loading.attr="disabled" wire:target="send, attachment">
                        <x-icon name="send" class="size-5" wire:loading.remove wire:target="send" />
                        <x-icon name="arrow-path" class="size-5 animate-spin" wire:loading wire:target="send" />
                    </button>
                </form>
                <p class="mt-2 hidden text-xs text-muted lg:block">{{ __('Enter envia · Shift + Enter quebra a linha.') }} {{ $isLive ? __('As respostas saem pelo número :number.', ['number' => $repository->connectedNumber()]) : __('As respostas saem pelo seu WhatsApp (simulação).') }}</p>
                @endif
            </div>
        </section>
    @else
        <section class="hidden lg:flex lg:min-w-0 lg:flex-1 lg:items-center lg:justify-center lg:bg-background" aria-label="{{ __('Nenhuma conversa aberta') }}">
            <div class="max-w-xs px-6 text-center">
                <span class="mx-auto grid size-14 place-items-center rounded-full bg-brand-soft text-brand"><x-icon name="chat" /></span>
                <p class="mt-3 font-semibold text-ink">{{ __('Escolha uma conversa') }}</p>
                <p class="mt-1 text-sm text-muted">{{ __('A conversa abre aqui, com o histórico e as sugestões do assistente.') }}</p>
            </div>
        </section>
    @endif
</div>
