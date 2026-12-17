<?php

use App\Support\Demo\ProductRepository;
use App\Support\Demo\QuoteRepository;
use App\Support\Demo\ServiceRepository;
use App\Support\Formatter;
use App\Support\QuoteDeliveryFailed;
use App\Support\QuoteRecipients;
use App\Support\Quotes\QuoteSender;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Criação e edição de orçamento (§7.5): cliente, itens do catálogo (só ativos) ou avulsos, quantidades, valores,
 * desconto somente com autorização do prestador e total calculado na hora.
 *
 * Ao criar, aceita ?cliente= e ?conversa= (atalhos de Mensagens e Clientes) para já escolher o cliente.
 * Aberto a partir de uma conversa, "Enviar" salva, manda pelo WhatsApp e volta para a conversa.
 * Com o WhatsApp conectado, os clientes são os contatos reais e o orçamento é gravado no banco.
 */
new class extends Component
{
    public ?int $quoteId = null;

    public string $clientId = '';

    public string $clientSearch = '';

    public ?int $conversationId = null;

    /**
     * @var list<array{key: string, type: string, catalog_id: ?int, name: string, quantity: int|string, price: string, price_hint: ?string}>
     */
    public array $items = [];

    public bool $showPicker = false;

    public string $pickerTab = 'services';

    public string $pickerSearch = '';

    public bool $hasDiscount = false;

    public string $discountType = 'amount';

    public string $discountValue = '';

    public string $discountReason = '';

    public bool $discountAuthorized = false;

    public string $conditions = '';

    public int $validityDays = 7;

    public string $originalStatus = 'Rascunho';

    public function mount(?int $quote = null): void
    {
        if ($quote === null) {
            $this->prefillFromQuery();

            return;
        }

        $record = app(QuoteRepository::class)->findOrFail($quote);

        if (! QuoteRepository::isEditable($record)) {
            session()->flash('quote_notice', __('Orçamento :status não pode ser alterado. Faça um novo, se precisar.', ['status' => mb_strtolower(__($record['status']))]));
            $this->redirectRoute('orcamentos.show', $quote);

            return;
        }

        $this->quoteId = $quote;
        $this->originalStatus = $record['status'];
        $this->clientId = (string) $record['client_id'];
        $this->conversationId = $record['conversation_id'] ?? null;
        $this->items = collect($record['items'])->map(fn (array $item): array => [
            'key' => Str::random(8),
            'type' => $item['type'] ?? 'custom',
            'catalog_id' => $item['catalog_id'] ?? null,
            'name' => $item['name'],
            'quantity' => (int) $item['quantity'],
            'price' => Formatter::moneyInput($item['unit_price']),
            'price_hint' => null,
        ])->all();
        $this->hasDiscount = (float) ($record['discount_value'] ?? 0) > 0;
        $this->discountType = $record['discount_type'] ?? 'amount';
        $this->discountValue = $this->hasDiscount ? Formatter::moneyInput((float) $record['discount_value']) : '';
        $this->discountReason = $record['discount_reason'] ?? '';
        $this->discountAuthorized = $this->hasDiscount;
        $this->conditions = $record['conditions'] ?? '';
        $this->validityDays = (int) ($record['validity_days'] ?? QuoteRepository::VALIDITY_DAYS[0]);
    }

    public function openPicker(string $tab = 'services'): void
    {
        $this->pickerTab = $tab === 'products' ? 'products' : 'services';
        $this->pickerSearch = '';
        $this->showPicker = true;
    }

    public function closePicker(): void
    {
        $this->showPicker = false;
    }

    public function setPickerTab(string $tab): void
    {
        $this->pickerTab = $tab === 'products' ? 'products' : 'services';
    }

    /**
     * Acrescenta um serviço ou produto ativo do catálogo. Se já estiver no orçamento, soma 1 na quantidade.
     */
    public function addCatalogItem(string $type, int $catalogId): void
    {
        $type = $type === 'product' ? 'product' : 'service';
        $repository = app($type === 'product' ? ProductRepository::class : ServiceRepository::class);
        $record = $repository->active()->firstWhere('id', $catalogId);

        if ($record === null) {
            return;
        }

        foreach ($this->items as $index => $item) {
            if ($item['type'] === $type && $item['catalog_id'] === $catalogId) {
                $this->incrementQuantity($index);
                $this->showPicker = false;

                return;
            }
        }

        $hint = null;

        if ($type === 'service' && $record['price_type'] === 'evaluation') {
            $hint = __('Sob avaliação: informe o valor combinado.');
        } elseif ($type === 'service' && $record['price_type'] === 'from') {
            $hint = __('A partir de :price. Ajuste se precisar.', ['price' => Formatter::money((float) $record['price'])]);
        }

        $this->items[] = [
            'key' => Str::random(8),
            'type' => $type,
            'catalog_id' => $catalogId,
            'name' => $record['name'],
            'quantity' => 1,
            'price' => Formatter::moneyInput($record['price']),
            'price_hint' => $hint,
        ];

        $this->showPicker = false;
        $this->resetValidation('items');
    }

    /**
     * Item fora do catálogo (ex.: metro extra de tubulação).
     */
    public function addCustomItem(): void
    {
        $this->items[] = [
            'key' => Str::random(8),
            'type' => 'custom',
            'catalog_id' => null,
            'name' => '',
            'quantity' => 1,
            'price' => '',
            'price_hint' => null,
        ];

        $this->showPicker = false;
        $this->resetValidation('items');
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
        $this->resetValidation();
    }

    public function incrementQuantity(int $index): void
    {
        if (isset($this->items[$index])) {
            $this->items[$index]['quantity'] = min(999, max(0, (int) $this->items[$index]['quantity']) + 1);
        }
    }

    public function decrementQuantity(int $index): void
    {
        if (isset($this->items[$index])) {
            $this->items[$index]['quantity'] = max(1, (int) $this->items[$index]['quantity'] - 1);
        }
    }

    public function enableDiscount(): void
    {
        $this->hasDiscount = true;
    }

    public function removeDiscount(): void
    {
        $this->hasDiscount = false;
        $this->discountValue = '';
        $this->discountReason = '';
        $this->discountAuthorized = false;
        $this->resetValidation(['discountValue', 'discountAuthorized']);
    }

    public function updatedClientId(): void
    {
        $this->resetValidation('clientId');
    }

    /**
     * Escolhe o cliente na busca.
     */
    public function chooseClient(int $clientId): void
    {
        if (app(QuoteRecipients::class)->find($clientId) === null) {
            return;
        }

        $this->clientId = (string) $clientId;
        $this->clientSearch = '';
        $this->resetValidation('clientId');
    }

    /**
     * Volta para a busca para escolher outro cliente.
     */
    public function changeClient(): void
    {
        $this->clientId = '';
        $this->conversationId = null;
    }

    public function save(QuoteRepository $quotes, QuoteRecipients $recipients): void
    {
        $wasSent = in_array($this->originalStatus, QuoteRepository::WAITING_STATUSES, true);
        $saved = $this->persist($quotes, $recipients);

        if ($saved === null) {
            return;
        }

        session()->flash('quote_notice', match (true) {
            $this->quoteId === null => __('Orçamento salvo como rascunho. Confira e envie pelo WhatsApp.'),
            $wasSent => __('Alterações salvas. O orçamento voltou para rascunho: envie de novo para o cliente ver a versão nova.'),
            default => __('Alterações salvas.'),
        });

        $this->redirectRoute('orcamentos.show', $saved['id']);
    }

    /**
     * Atalho da conversa: salva, envia pelo WhatsApp e volta para a conversa.
     * Se o envio falhar, o orçamento fica salvo como rascunho e o detalhe mostra o motivo.
     */
    public function saveAndSend(QuoteRepository $quotes, QuoteRecipients $recipients, QuoteSender $sender): void
    {
        $conversation = $this->conversation;

        if ($conversation === null) {
            $this->save($quotes, $recipients);

            return;
        }

        $saved = $this->persist($quotes, $recipients);

        if ($saved === null) {
            return;
        }

        try {
            $sender->send($saved);
        } catch (QuoteDeliveryFailed $exception) {
            session()->flash('quote_error', __('O orçamento foi salvo, mas não foi enviado: :reason', ['reason' => $exception->getMessage()]));
            $this->redirectRoute('orcamentos.show', $saved['id']);

            return;
        }

        session()->flash('conversation_notice', __('Orçamento enviado para :name. Quando ele responder, o assistente avisa você.', ['name' => strtok($saved['client_name'], ' ')]));
        $this->redirectRoute('mensagens.show', $conversation['id']);
    }

    /**
     * Valida e grava o orçamento como rascunho. Devolve nulo quando há campos para corrigir.
     *
     * @return array<string, mixed>|null
     */
    private function persist(QuoteRepository $quotes, QuoteRecipients $recipients): ?array
    {
        $this->validate(
            [
                'clientId' => ['required', 'integer'],
                'items' => ['required', 'array', 'min:1'],
                'items.*.name' => ['required', 'string', 'min:2', 'max:120'],
                'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
                'items.*.price' => ['required', 'string'],
                'discountType' => ['required', 'in:'.implode(',', array_keys(QuoteRepository::discountTypes()))],
                'discountValue' => $this->hasDiscount ? ['required', 'string'] : ['nullable'],
                'discountReason' => ['nullable', 'string', 'max:120'],
                'discountAuthorized' => $this->hasDiscount ? ['accepted'] : ['nullable'],
                'conditions' => ['nullable', 'string', 'max:500'],
                'validityDays' => ['required', 'in:'.implode(',', QuoteRepository::VALIDITY_DAYS)],
            ],
            [
                'clientId.required' => __('Escolha para quem é o orçamento.'),
                'items.required' => __('Adicione pelo menos um serviço ou produto.'),
                'items.min' => __('Adicione pelo menos um serviço ou produto.'),
                'items.*.name.required' => __('Escreva o nome do item.'),
                'items.*.price.required' => __('Informe o valor deste item.'),
                'items.*.quantity.min' => __('A quantidade mínima é 1.'),
                'discountValue.required' => __('Informe o desconto ou tire o desconto.'),
                'discountAuthorized.accepted' => __('Confirme que você autoriza este desconto.'),
            ],
            [
                'clientId' => __('cliente'),
                'items.*.name' => __('nome do item'),
                'items.*.quantity' => __('quantidade'),
                'items.*.price' => __('valor'),
                'discountValue' => __('desconto'),
                'discountReason' => __('motivo do desconto'),
                'conditions' => __('condições'),
                'validityDays' => __('validade'),
            ],
        );

        $client = $recipients->find((int) $this->clientId);

        if ($client === null) {
            $this->addError('clientId', __('Cliente não encontrado. Escolha outro.'));

            return null;
        }

        $items = [];

        foreach ($this->items as $index => $item) {
            $price = Formatter::parseMoney($item['price']);

            if ($price === null || $price <= 0) {
                $this->addError('items.'.$index.'.price', __('Digite só o valor, por exemplo 450,00.'));

                continue;
            }

            $items[] = [
                'type' => $item['type'],
                'catalog_id' => $item['catalog_id'],
                'name' => trim($item['name']),
                'quantity' => (int) $item['quantity'],
                'unit_price' => $price,
            ];
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            return null;
        }

        $discountValue = 0.0;

        if ($this->hasDiscount) {
            $discountValue = Formatter::parseMoney($this->discountValue) ?? -1;
            $subtotal = QuoteRepository::calculate($items)['subtotal'];

            if ($discountValue <= 0) {
                $this->addError('discountValue', __('Digite só o número, por exemplo 50,00.'));

                return null;
            }

            if ($this->discountType === 'percent' && $discountValue > 100) {
                $this->addError('discountValue', __('O desconto não pode passar de 100%.'));

                return null;
            }

            if ($this->discountType === 'amount' && $discountValue > $subtotal) {
                $this->addError('discountValue', __('O desconto não pode ser maior que o subtotal (:amount).', ['amount' => Formatter::money($subtotal)]));

                return null;
            }
        }

        $existing = $this->quoteId !== null ? $quotes->find($this->quoteId) : null;
        $base = $existing ?? $quotes->blank();

        $record = [
            ...($existing === null ? $base : []),
            'client_id' => $client['id'],
            'client_name' => $client['name'],
            'conversation_id' => $this->conversationId,
            'items' => $items,
            'discount_type' => $this->discountType,
            'discount_value' => $this->hasDiscount ? $discountValue : 0.0,
            'discount_reason' => $this->hasDiscount && trim($this->discountReason) !== '' ? trim($this->discountReason) : null,
            'conditions' => trim($this->conditions) === '' ? null : trim($this->conditions),
            'validity_days' => $this->validityDays,
            'valid_until' => $base['created_at']->copy()->addDays($this->validityDays)->endOfDay(),
            'status' => 'Rascunho',
            'sent_at' => null,
            'reminded_at' => null,
        ];

        if ($this->quoteId !== null) {
            $record['id'] = $this->quoteId;
        }

        return $quotes->save($record);
    }

    /**
     * Subtotal, desconto e total do que está na tela (valores inválidos contam como zero).
     *
     * @return array{subtotal: float, discount: float, total: float}
     */
    #[Computed]
    public function summary(): array
    {
        $items = collect($this->items)->map(fn (array $item): array => [
            'quantity' => (int) $item['quantity'],
            'unit_price' => Formatter::parseMoney((string) $item['price']) ?? 0,
        ]);

        $discount = $this->hasDiscount ? (Formatter::parseMoney($this->discountValue) ?? 0) : 0;

        return QuoteRepository::calculate($items, $this->discountType, $discount);
    }

    /**
     * Valor da linha (quantidade x valor unitário).
     *
     * @param  array<string, mixed>  $item
     */
    public function lineTotal(array $item): float
    {
        return max(0, (int) $item['quantity']) * (Formatter::parseMoney((string) $item['price']) ?? 0);
    }

    /**
     * Clientes que combinam com a busca (nome ou telefone); sem busca, os de contato mais recente.
     *
     * @return list<array<string, mixed>>
     */
    #[Computed]
    public function clientResults(): array
    {
        return app(QuoteRecipients::class)->search($this->clientSearch);
    }

    #[Computed]
    public function hasClients(): bool
    {
        return app(QuoteRecipients::class)->hasAny();
    }

    /**
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function client(): ?array
    {
        return $this->clientId === '' ? null : app(QuoteRecipients::class)->find((int) $this->clientId);
    }

    /**
     * Conversa de onde o orçamento nasceu (atalho de Mensagens).
     *
     * @return array{id: int}|null
     */
    #[Computed]
    public function conversation(): ?array
    {
        if ($this->conversationId === null || $this->clientId === '') {
            return null;
        }

        $conversation = app(QuoteRecipients::class)->conversationFor((int) $this->clientId, $this->conversationId);

        return ($conversation['id'] ?? null) === $this->conversationId ? $conversation : null;
    }

    /**
     * Novo orçamento aberto a partir de uma conversa: o botão principal já envia e volta para ela.
     */
    #[Computed]
    public function sendsFromConversation(): bool
    {
        return $this->quoteId === null && $this->conversation !== null;
    }

    /**
     * Por que o WhatsApp não deixa enviar agora (ex.: janela de 24 h fechada), ou nulo.
     */
    #[Computed]
    public function deliveryProblem(): ?string
    {
        return $this->sendsFromConversation
            ? app(QuoteRecipients::class)->deliveryProblem((int) $this->clientId, $this->conversationId)
            : null;
    }

    #[Computed]
    public function createClientUrl(): ?string
    {
        return app(QuoteRecipients::class)->createUrl();
    }

    /**
     * Serviço ativo que o cliente pediu (interesse do cadastro), quando ainda não está no orçamento.
     *
     * @return array<string, mixed>|null
     */
    #[Computed]
    public function suggestedService(): ?array
    {
        $interest = $this->client['interest'] ?? null;

        if (! $interest) {
            return null;
        }

        $service = app(ServiceRepository::class)->active()
            ->first(fn (array $service): bool => mb_strtolower($service['name']) === mb_strtolower($interest));

        if ($service === null || collect($this->items)->contains(fn (array $item): bool => $item['type'] === 'service' && $item['catalog_id'] === $service['id'])) {
            return null;
        }

        return $service;
    }

    /**
     * Itens ativos do catálogo para a aba escolhida, filtrados pela busca.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function pickerItems(): Collection
    {
        $repository = app($this->pickerTab === 'products' ? ProductRepository::class : ServiceRepository::class);

        return $repository->search('ativos', $this->pickerSearch);
    }

    public function render(): mixed
    {
        return $this->view()->title($this->quoteId === null ? __('Novo orçamento') : __('Editar orçamento'));
    }

    private function prefillFromQuery(): void
    {
        $link = app(QuoteRecipients::class)->resolveLink(
            (int) request()->query('cliente', 0) ?: null,
            (int) request()->query('conversa', 0) ?: null,
        );

        $this->clientId = $link['client_id'] === null ? '' : (string) $link['client_id'];
        $this->conversationId = $link['conversation_id'];

        $this->conditions = __('Pagamento via Pix ou cartão na conclusão do serviço. Garantia de 90 dias.', [], \App\Support\Localization::assistantLocale());
    }
};
?>

@php
    $summary = $this->summary;
    $client = $this->client;
@endphp

<div>
    <x-page-header
        :title="$quoteId === null ? __('Novo orçamento') : __('Editar orçamento')"
        :subtitle="$quoteId === null ? __('O total é calculado enquanto você monta') : __('Orçamento #:id', ['id' => $quoteId])"
        :back="match (true) {
            $this->sendsFromConversation => route('mensagens.show', $this->conversation['id']),
            $quoteId === null => route('orcamentos.index'),
            default => route('orcamentos.show', $quoteId),
        }"
    />

    @if ($quoteId !== null && in_array($originalStatus, \App\Support\Demo\QuoteRepository::WAITING_STATUSES, true))
        <p class="mb-4 flex items-start gap-2 rounded-control bg-warning-soft px-3 py-2 text-sm text-warning-strong" role="note">
            <x-icon name="info" class="mt-0.5 size-4 shrink-0" />
            {{ __('Este orçamento já foi enviado. Ao salvar, ele volta para rascunho e você envia a versão nova.') }}
        </p>
    @endif

    <form wire:submit="save" novalidate class="grid gap-4 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start lg:gap-6">
        <div class="min-w-0 space-y-4">
            {{-- Cliente --}}
            <x-card class="space-y-3" id="cliente">
                @if ($client)
                    <div class="flex items-center gap-3" data-cliente-escolhido>
                        <x-avatar :name="$client['name']" />
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-muted">{{ __('Cliente') }}</p>
                            <p class="truncate font-semibold text-ink">{{ $client['name'] }}</p>
                            <p class="truncate text-sm text-muted">{{ collect([$client['phone'], $client['details']])->filter()->implode(' · ') }}</p>
                        </div>
                        <x-button variant="secondary" size="sm" wire:click="changeClient" data-trocar-cliente>{{ __('Trocar') }}</x-button>
                    </div>
                    @if ($this->conversation)
                        <p class="flex items-center gap-2 text-sm text-success">
                            <x-icon name="whatsapp" class="size-4" />
                            {{ __('Criado a partir da') }} <a href="{{ route('mensagens.show', $this->conversation['id']) }}" class="font-semibold underline">{{ __('conversa no WhatsApp') }}</a>
                        </p>
                    @endif
                @else
                    <div>
                        <h2 class="font-semibold text-ink">{{ __('Para quem é o orçamento?') }} <span class="text-danger" aria-hidden="true">*</span></h2>
                        <p class="text-sm text-muted">{{ __('Digite o nome ou o telefone do cliente.') }}</p>
                    </div>

                    @if ($this->hasClients)
                        <x-search-input id="busca-cliente" :label="__('Buscar cliente por nome ou telefone')" wire:model.live.debounce.300ms="clientSearch" :placeholder="__('Ex.: Maria ou 99713')" />

                        <div wire:loading.flex wire:target="clientSearch" class="items-center gap-2 px-1 text-sm text-muted">
                            <x-icon name="arrow-path" class="size-4 animate-spin" /> {{ __('Buscando...') }}
                        </div>

                        <div wire:loading.remove wire:target="clientSearch">
                            @if (count($this->clientResults) === 0)
                                <p class="rounded-control bg-background px-4 py-4 text-center text-sm text-muted" data-cliente-nao-encontrado>
                                    {{ __('Nenhum cliente com “:search”. Confira o nome ou tente pelo telefone.', ['search' => $clientSearch]) }}
                                </p>
                            @else
                                @if (trim($clientSearch) === '')
                                    <p class="px-1 pb-1 text-xs font-semibold tracking-wide text-muted uppercase">{{ __('Conversaram com você por último') }}</p>
                                @endif
                                <ul class="divide-y divide-line overflow-hidden rounded-control border border-line" data-resultados-cliente>
                                    @foreach ($this->clientResults as $result)
                                        <li wire:key="cliente-{{ $result['id'] }}">
                                            <button type="button" wire:click="chooseClient({{ $result['id'] }})" class="flex min-h-14 w-full items-center gap-3 px-3 py-2 text-left hover:bg-brand-soft focus:bg-brand-soft focus:outline-none">
                                                <x-avatar :name="$result['name']" size="sm" />
                                                <span class="min-w-0 flex-1">
                                                    <span class="block truncate font-medium text-ink">{{ $result['name'] }}</span>
                                                    <span class="block truncate text-sm text-muted">{{ $result['phone'] }}</span>
                                                </span>
                                                <x-icon name="chevron-right" class="size-5 shrink-0 text-muted" />
                                            </button>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @endif

                    @error('clientId')
                        <p class="flex items-center gap-1 text-sm text-danger"><x-icon name="alert" class="size-4" /> {{ $message }}</p>
                    @enderror

                    @if ($this->createClientUrl)
                        <p class="text-sm text-muted">{{ __('Cliente novo?') }} <a href="{{ $this->createClientUrl }}" class="font-semibold text-brand underline">{{ __('Cadastre primeiro') }}</a> {{ __('e volte aqui.') }}</p>
                    @elseif (! $this->hasClients)
                        <p class="text-sm text-muted" data-sem-contatos>{{ __('Ainda não há clientes. Eles aparecem aqui assim que mandarem uma mensagem no seu WhatsApp.') }}</p>
                    @else
                        <p class="text-sm text-muted">{{ __('Não achou? O cliente aparece aqui depois que mandar uma mensagem no seu WhatsApp.') }}</p>
                    @endif
                @endif
            </x-card>

            {{-- Itens --}}
            <x-card class="space-y-3" id="itens">
                <h2 class="font-semibold text-ink">{{ __('Itens do orçamento') }}</h2>

                @if ($this->suggestedService)
                    <div class="flex items-center gap-3 rounded-control bg-info-soft px-3 py-2 text-sm" data-sugestao-item>
                        <x-icon name="sparkles" class="size-5 shrink-0 text-info" />
                        <p class="min-w-0 flex-1 text-ink"><span class="text-muted">{{ __(':name pediu:', ['name' => strtok($client['name'], ' ')]) }}</span> {{ $this->suggestedService['name'] }}</p>
                        <x-button size="sm" variant="secondary" wire:click="addCatalogItem('service', {{ $this->suggestedService['id'] }})">{{ __('Adicionar') }}</x-button>
                    </div>
                @endif

                @error('items')
                    <p class="flex items-center gap-1 text-sm text-danger"><x-icon name="alert" class="size-4" /> {{ $message }}</p>
                @enderror

                @if (count($items) === 0)
                    <p class="rounded-control bg-background px-4 py-6 text-center text-sm text-muted">{{ __('Nenhum item ainda. Toque em “Adicionar item” para escolher seus serviços e produtos.') }}</p>
                @else
                    <ul class="divide-y divide-line">
                        @foreach ($items as $index => $item)
                            <li wire:key="item-{{ $item['key'] }}" class="space-y-3 py-3 first:pt-0" data-item="{{ $index }}">
                                <div class="flex items-start gap-2">
                                    <div class="min-w-0 flex-1">
                                        @if ($item['type'] === 'custom')
                                            <x-input wire:model="items.{{ $index }}.name" :placeholder="__('Nome do item (ex.: metro de tubulação)')" :aria-label="__('Nome do item')" />
                                        @else
                                            <p class="font-semibold text-ink">{{ $item['name'] }}</p>
                                            <p class="text-xs text-muted">{{ $item['type'] === 'product' ? __('Produto') : __('Serviço') }}</p>
                                        @endif
                                    </div>
                                    <button type="button" wire:click="removeItem({{ $index }})" class="grid size-11 shrink-0 place-items-center rounded-full text-danger hover:bg-danger-soft" aria-label="{{ __('Remover :name', ['name' => $item['name'] ?: __('item')]) }}">
                                        <x-icon name="trash" class="size-5" />
                                    </button>
                                </div>

                                <div class="flex flex-wrap items-end gap-3">
                                    <div class="flex flex-col gap-1.5">
                                        <span class="text-sm font-semibold text-ink" id="qtd-{{ $item['key'] }}">{{ __('Quantidade') }}</span>
                                        <div class="flex items-center rounded-control border border-line bg-surface" role="group" aria-labelledby="qtd-{{ $item['key'] }}">
                                            <button type="button" wire:click="decrementQuantity({{ $index }})" class="grid size-11 place-items-center text-brand hover:bg-brand-soft disabled:opacity-40" aria-label="{{ __('Diminuir quantidade') }}" @disabled((int) $item['quantity'] <= 1)>
                                                <span aria-hidden="true" class="text-xl leading-none">−</span>
                                            </button>
                                            <input type="number" min="1" max="999" inputmode="numeric" wire:model.live.debounce.400ms="items.{{ $index }}.quantity" class="h-11 w-12 border-x border-line text-center text-base text-ink [appearance:textfield] focus:outline-none [&::-webkit-inner-spin-button]:appearance-none" aria-label="{{ __('Quantidade') }}">
                                            <button type="button" wire:click="incrementQuantity({{ $index }})" class="grid size-11 place-items-center text-brand hover:bg-brand-soft" aria-label="{{ __('Aumentar quantidade') }}">
                                                <x-icon name="plus" class="size-4" />
                                            </button>
                                        </div>
                                    </div>
                                    <div class="min-w-32 flex-1">
                                        <x-input
                                            :label="__('Valor unitário (:currency)', ['currency' => \App\Support\Formatter::currencySymbol()])"
                                            wire:model.live.debounce.400ms="items.{{ $index }}.price"
                                            inputmode="decimal"
                                            :placeholder="\App\Support\Formatter::moneyInput(0)"
                                            x-mask:dynamic="{{ \App\Support\Formatter::moneyMask() }}"
                                        />
                                    </div>
                                    <p class="w-full text-right text-sm sm:w-auto sm:pb-3">
                                        <span class="text-muted">{{ __('Total do item:') }}</span>
                                        <span class="font-semibold text-ink" data-total-item>{{ \App\Support\Formatter::money($this->lineTotal($item)) }}</span>
                                    </p>
                                </div>
                                @error('items.'.$index.'.quantity')
                                    <p class="flex items-center gap-1 text-sm text-danger"><x-icon name="alert" class="size-4" /> {{ $message }}</p>
                                @enderror
                                @if ($item['price_hint'] && ! $errors->has('items.'.$index.'.price'))
                                    <p @class(['text-sm', 'text-warning-strong' => $item['price_hint'] === __('Sob avaliação: informe o valor combinado.'), 'text-muted' => $item['price_hint'] !== __('Sob avaliação: informe o valor combinado.')])>{{ $item['price_hint'] }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($showPicker)
                    <div class="rounded-control border border-line bg-background p-3" data-seletor-itens>
                        <div class="mb-3 flex items-center justify-between gap-2">
                            <x-tabs :label="__('Tipo de item')">
                                <x-tabs.item wire:click="setPickerTab('services')" :active="$pickerTab === 'services'">{{ __('Serviços') }}</x-tabs.item>
                                <x-tabs.item wire:click="setPickerTab('products')" :active="$pickerTab === 'products'">{{ __('Produtos') }}</x-tabs.item>
                            </x-tabs>
                            <button type="button" wire:click="closePicker" class="grid size-11 shrink-0 place-items-center rounded-full text-muted hover:bg-brand-soft" aria-label="{{ __('Fechar') }}">
                                <x-icon name="x" class="size-5" />
                            </button>
                        </div>
                        <x-search-input id="busca-item" :label="__('Buscar no catálogo')" wire:model.live.debounce.300ms="pickerSearch" :placeholder="$pickerTab === 'products' ? __('Buscar produto...') : __('Buscar serviço...')" />

                        <ul class="mt-2 max-h-80 divide-y divide-line overflow-y-auto rounded-control bg-surface" wire:loading.class="opacity-60" wire:target="pickerSearch, setPickerTab">
                            @forelse ($this->pickerItems as $catalogItem)
                                <li wire:key="catalogo-{{ $pickerTab }}-{{ $catalogItem['id'] }}">
                                    <button type="button" wire:click="addCatalogItem('{{ $pickerTab === 'products' ? 'product' : 'service' }}', {{ $catalogItem['id'] }})" class="flex min-h-14 w-full items-center gap-3 px-3 py-2 text-left hover:bg-brand-soft" data-catalogo="{{ $catalogItem['id'] }}">
                                        <x-icon :name="$pickerTab === 'products' ? 'cube' : \App\Support\Demo\ServiceRepository::icon($catalogItem)" class="size-5 shrink-0 text-brand" />
                                        <span class="min-w-0 flex-1">
                                            <span class="block truncate font-semibold text-ink">{{ $catalogItem['name'] }}</span>
                                            <span class="block text-sm text-muted">
                                                {{ $pickerTab === 'products' ? \App\Support\Formatter::money($catalogItem['price']).' · '.__($catalogItem['availability']) : \App\Support\Demo\ServiceRepository::priceLabel($catalogItem) }}
                                            </span>
                                        </span>
                                        <x-icon name="plus" class="size-5 shrink-0 text-brand" />
                                    </button>
                                </li>
                            @empty
                                <li class="px-3 py-4 text-center text-sm text-muted">
                                    {{ $pickerTab === 'products' ? __('Nenhum produto ativo encontrado.') : __('Nenhum serviço ativo encontrado.') }}
                                    <a href="{{ route($pickerTab === 'products' ? 'servicos.produtos.create' : 'servicos.create') }}" class="font-semibold text-brand underline">{{ __('Cadastrar') }}</a>
                                </li>
                            @endforelse
                        </ul>

                        <div class="mt-3">
                            <x-button variant="ghost" size="sm" wire:click="addCustomItem" icon="pencil">{{ __('Item fora da lista') }}</x-button>
                        </div>
                    </div>
                @else
                    <x-button variant="dashed" block wire:click="openPicker" icon="plus">{{ __('Adicionar item') }}</x-button>
                @endif
            </x-card>

            {{-- Condições --}}
            <x-card class="space-y-4">
                <h2 class="font-semibold text-ink">{{ __('Condições') }}</h2>
                <x-textarea :label="__('Pagamento, prazo e garantia')" wire:model="conditions" rows="3" :placeholder="__('Ex.: pagamento via Pix na conclusão. Garantia de 90 dias.')" />
                <x-select :label="__('Validade do orçamento')" wire:model="validityDays" icon="clock" :options="collect(\App\Support\Demo\QuoteRepository::VALIDITY_DAYS)->mapWithKeys(fn (int $days): array => [$days => __(':count dias', ['count' => $days])])->all()" />
            </x-card>
        </div>

        {{-- Resumo --}}
        <div class="lg:sticky lg:top-6">
            <x-card class="space-y-3" data-resumo>
                <h2 class="font-semibold text-ink">{{ __('Resumo') }}</h2>
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted">{{ __('Subtotal') }}</dt>
                        <dd class="font-medium text-ink" data-subtotal>{{ \App\Support\Formatter::money($summary['subtotal']) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-muted">{{ __('Desconto') }}</dt>
                        <dd class="font-medium text-ink" data-desconto>{{ $summary['discount'] > 0 ? '- ' : '' }}{{ \App\Support\Formatter::money($summary['discount']) }}</dd>
                    </div>
                </dl>

                @if ($hasDiscount)
                    <div class="space-y-3 rounded-control border border-warning/40 bg-warning-soft/60 p-3" data-bloco-desconto>
                        <p class="flex items-start gap-2 text-sm text-warning-strong">
                            <x-icon name="alert" class="mt-0.5 size-4 shrink-0" />
                            {{ __('Desconto só com a sua autorização. O assistente nunca oferece desconto sozinho.') }}
                        </p>
                        <div class="grid grid-cols-[5rem_minmax(0,1fr)] gap-2">
                            <x-select :label="__('Tipo')" wire:model.live="discountType" :options="\App\Support\Demo\QuoteRepository::discountTypes()" />
                            <x-input :label="__('Desconto')" wire:model.live.debounce.400ms="discountValue" inputmode="decimal" :placeholder="$discountType === 'percent' ? '10' : \App\Support\Formatter::moneyInput(50)" x-mask:dynamic="{{ \App\Support\Formatter::moneyMask() }}" />
                        </div>
                        @php($typedDiscount = \App\Support\Formatter::parseMoney($discountValue) ?? 0)
                        @if (($discountType === 'amount' && $typedDiscount > $summary['subtotal']) || ($discountType === 'percent' && $typedDiscount > 100))
                            <p class="text-sm text-danger" data-aviso-desconto>{{ __('O desconto passou do valor do orçamento. Confira o número.') }}</p>
                        @endif
                        <x-input :label="__('Motivo (opcional)')" wire:model="discountReason" :placeholder="__('Ex.: cliente antigo')" />
                        <label class="flex min-h-11 cursor-pointer items-start gap-3 text-sm text-ink">
                            <input type="checkbox" wire:model="discountAuthorized" class="mt-0.5 size-5 shrink-0 rounded border-line accent-brand">
                            <span>{{ __('Eu autorizo este desconto para este cliente.') }}</span>
                        </label>
                        @error('discountAuthorized')
                            <p class="flex items-center gap-1 text-sm text-danger"><x-icon name="alert" class="size-4" /> {{ $message }}</p>
                        @enderror
                        <x-button variant="ghost" size="sm" wire:click="removeDiscount" icon="x">{{ __('Tirar desconto') }}</x-button>
                    </div>
                @else
                    <button type="button" wire:click="enableDiscount" class="inline-flex min-h-9 items-center gap-1 text-sm font-semibold text-brand hover:underline">
                        <x-icon name="tag" class="size-4" /> {{ __('Dar desconto') }}
                    </button>
                @endif

                <div class="flex items-baseline justify-between gap-3 border-t border-line pt-3">
                    <span class="text-lg font-bold text-ink">{{ __('Total') }}</span>
                    <span class="text-2xl font-bold text-ink" data-total>{{ \App\Support\Formatter::money($summary['total']) }}</span>
                </div>

                @if ($errors->isNotEmpty())
                    <p class="text-sm text-danger" role="alert">{{ __('Confira os campos marcados antes de salvar.') }}</p>
                @endif

                @if ($this->sendsFromConversation)
                    @if ($this->deliveryProblem)
                        <p class="flex items-start gap-2 rounded-control bg-warning-soft px-3 py-2 text-sm text-warning-strong" role="note" data-aviso-envio>
                            <x-icon name="info" class="mt-0.5 size-4 shrink-0" />
                            {{ $this->deliveryProblem }}
                        </p>
                    @endif
                    <x-button variant="success" size="lg" block icon="whatsapp" wire:click="saveAndSend" wire:loading.attr="disabled" wire:target="saveAndSend, save" :disabled="(bool) $this->deliveryProblem" data-enviar-orcamento>
                        <span wire:loading.remove wire:target="saveAndSend">{{ __('Enviar para :name', ['name' => strtok($client['name'], ' ')]) }}</span>
                        <span wire:loading wire:target="saveAndSend">{{ __('Enviando...') }}</span>
                    </x-button>
                    <p class="text-center text-xs text-muted">{{ __('O orçamento vai pelo WhatsApp e você volta para a conversa.') }}</p>
                    <x-button type="submit" variant="ghost" size="sm" block wire:loading.attr="disabled" wire:target="saveAndSend, save" data-salvar-rascunho>
                        <span wire:loading.remove wire:target="save">{{ __('Só salvar, envio depois') }}</span>
                        <span wire:loading wire:target="save">{{ __('Salvando...') }}</span>
                    </x-button>
                @else
                    <x-button type="submit" size="lg" block wire:loading.attr="disabled" wire:target="save">
                        <span wire:loading.remove wire:target="save">{{ __('Salvar orçamento') }}</span>
                        <span wire:loading wire:target="save">{{ __('Salvando...') }}</span>
                    </x-button>
                    <p class="text-center text-xs text-muted">{{ __('Depois de salvar, você confere e envia pelo WhatsApp.') }}</p>
                @endif
            </x-card>
        </div>
    </form>
</div>
