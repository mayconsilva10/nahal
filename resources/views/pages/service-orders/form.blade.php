<?php

use App\Support\Demo\ClientRepository;
use App\Support\Demo\ProductRepository;
use App\Support\Demo\ServiceOrderRepository;
use App\Support\Demo\ServiceRepository;
use App\Support\Formatter;
use App\Support\QuoteRecipients;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Nova ordem de serviço (sem orçamento) e alteração de uma ordem em aberto (§7.7): cliente, serviço, endereço,
 * valor, descrição e materiais. Ao criar, aceita ?cliente= para já escolher o cliente.
 */
new class extends Component
{
    public const OTHER_SERVICE = '__outro';

    public ?int $orderId = null;

    public string $clientId = '';

    public string $clientSearch = '';

    public string $service = '';

    public string $customService = '';

    public string $address = '';

    public string $total = '';

    public string $description = '';

    /**
     * @var list<array{key: string, name: string, quantity: int|string}>
     */
    public array $materials = [];

    public function mount(?int $serviceOrder = null): void
    {
        if ($serviceOrder === null) {
            $clientId = (int) request()->query('cliente', 0);

            if ($clientId > 0 && app(QuoteRecipients::class)->find($clientId) !== null) {
                $this->chooseClient($clientId);
            }

            return;
        }

        $order = app(ServiceOrderRepository::class)->findOrFail($serviceOrder);

        if (! ServiceOrderRepository::isEditable($order)) {
            session()->flash('service_order_notice', __('Ordem :status não pode ser alterada.', ['status' => mb_strtolower(__($order['status']))]));
            $this->redirectRoute('ordens-de-servico.show', $serviceOrder);

            return;
        }

        $this->orderId = $serviceOrder;
        $this->clientId = (string) $order['client_id'];
        $this->service = $order['service'];
        $this->address = (string) $order['address'];
        $this->total = Formatter::moneyInput((float) $order['total']);
        $this->description = (string) $order['description'];
        $this->materials = collect($order['materials'])
            ->map(fn (array $material): array => ['key' => uniqid(), 'name' => $material['name'], 'quantity' => $material['quantity']])
            ->all();
    }

    /**
     * Escolhe o cliente na busca e já traz o endereço dele.
     */
    public function chooseClient(int $clientId): void
    {
        $recipient = app(QuoteRecipients::class)->find($clientId);

        if ($recipient === null) {
            return;
        }

        $this->clientId = (string) $clientId;
        $this->clientSearch = '';
        $this->resetValidation('clientId');

        if (trim($this->address) === '') {
            $client = app(ClientRepository::class)->find($clientId);
            $this->address = $client !== null ? ClientRepository::fullAddress($client) : (string) $recipient['details'];
        }
    }

    public function changeClient(): void
    {
        $this->clientId = '';
    }

    /**
     * Serviço do catálogo com preço fixo preenche o valor, se ainda estiver vazio.
     */
    public function updatedService(): void
    {
        $catalogService = app(ServiceRepository::class)->active()->firstWhere('name', $this->service);

        if ($catalogService !== null && trim($this->total) === '' && $catalogService['price_type'] !== 'evaluation' && $catalogService['price'] !== null) {
            $this->total = Formatter::moneyInput((float) $catalogService['price']);
        }

        $this->resetValidation(['service', 'customService']);
    }

    public function addMaterial(string $name = ''): void
    {
        $this->materials[] = ['key' => uniqid(), 'name' => mb_substr($name, 0, 120), 'quantity' => 1];
    }

    /**
     * Acrescenta um produto do catálogo como material (ou soma 1, se já estiver na lista).
     */
    public function addProduct(int $productId): void
    {
        $product = app(ProductRepository::class)->find($productId);

        if ($product === null) {
            return;
        }

        foreach ($this->materials as $index => $material) {
            if (mb_strtolower(trim($material['name'])) === mb_strtolower($product['name'])) {
                $this->materials[$index]['quantity'] = (int) $material['quantity'] + 1;

                return;
            }
        }

        $this->addMaterial($product['name']);
    }

    public function removeMaterial(int $index): void
    {
        unset($this->materials[$index]);
        $this->materials = array_values($this->materials);
        $this->resetValidation();
    }

    public function save(ServiceOrderRepository $serviceOrders, QuoteRecipients $recipients): void
    {
        $this->materials = collect($this->materials)
            ->reject(fn (array $material): bool => trim($material['name']) === '' && (int) $material['quantity'] <= 1)
            ->values()
            ->all();

        $this->validate(
            [
                'clientId' => ['required', 'integer'],
                'service' => ['required', 'string', 'max:120'],
                'customService' => $this->service === self::OTHER_SERVICE ? ['required', 'string', 'min:3', 'max:120'] : ['nullable'],
                'address' => ['nullable', 'string', 'max:200'],
                'total' => ['nullable', 'string', 'max:20'],
                'description' => ['nullable', 'string', 'max:1000'],
                'materials' => ['array', 'max:50'],
                'materials.*.name' => ['required', 'string', 'max:120'],
                'materials.*.quantity' => ['required', 'integer', 'min:1', 'max:9999'],
            ],
            [
                'clientId.required' => __('Escolha o cliente.'),
                'service.required' => __('Escolha o serviço.'),
                'customService.required' => __('Escreva qual é o serviço.'),
                'materials.*.name.required' => __('Escreva o nome do material.'),
                'materials.*.quantity.min' => __('A quantidade precisa ser pelo menos 1.'),
            ],
            [
                'clientId' => __('cliente'),
                'service' => __('serviço'),
                'customService' => __('serviço'),
                'address' => __('endereço'),
                'total' => __('valor'),
                'description' => __('descrição'),
                'materials.*.name' => __('material'),
                'materials.*.quantity' => __('quantidade'),
            ],
        );

        $total = trim($this->total) === '' ? 0.0 : Formatter::parseMoney($this->total);

        if ($total === null) {
            $this->addError('total', __('Valor inválido. Use o formato 1.250,00.'));

            return;
        }

        $client = $recipients->find((int) $this->clientId);

        if ($client === null) {
            $this->addError('clientId', __('Cliente não encontrado. Escolha outro.'));

            return;
        }

        $data = [
            'client_id' => $client['id'],
            'client_name' => $client['name'],
            'service' => $this->serviceName(),
            'address' => trim($this->address) === '' ? null : trim($this->address),
            'total' => $total,
            'description' => trim($this->description) === '' ? null : trim($this->description),
            'materials' => collect($this->materials)
                ->map(fn (array $material): array => ['name' => trim($material['name']), 'quantity' => (int) $material['quantity']])
                ->values()
                ->all(),
        ];

        if ($this->orderId === null) {
            $saved = $serviceOrders->create($data);
            $recipients->markAsActiveClient($client['id']);
            session()->flash('service_order_notice', __('Ordem de serviço criada. Agora é combinar a data com :name.', ['name' => strtok($client['name'], ' ')]));
        } else {
            $saved = $serviceOrders->updateDetails($this->orderId, $data);
            session()->flash('service_order_notice', __('Alterações salvas.'));
        }

        $this->redirectRoute('ordens-de-servico.show', $saved['id']);
    }

    /**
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

    #[Computed]
    public function createClientUrl(): ?string
    {
        return app(QuoteRecipients::class)->createUrl();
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
     * Produtos ativos, para escolher como material com um toque.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function productOptions(): array
    {
        return app(ProductRepository::class)->active()
            ->mapWithKeys(fn (array $product): array => [(string) $product['id'] => $product['name']])
            ->all();
    }

    public function serviceName(): string
    {
        return $this->service === self::OTHER_SERVICE ? trim($this->customService) : $this->service;
    }

    public function render(): mixed
    {
        return $this->view()->title($this->orderId === null ? __('Nova ordem de serviço') : __('Alterar ordem de serviço'));
    }
};
?>

@php
    $client = $this->client;
@endphp

<div>
    <x-page-header
        :title="$orderId === null ? __('Nova ordem de serviço') : __('Alterar ordem de serviço')"
        :subtitle="$orderId === null ? __('Para um serviço combinado direto com o cliente') : __('OS #:id', ['id' => $orderId])"
        :back="$orderId === null ? route('ordens-de-servico.index') : route('ordens-de-servico.show', $orderId)"
    />

    @if ($orderId === null)
        <p class="mb-4 flex items-start gap-2 rounded-control bg-info-soft px-3 py-2 text-sm text-info" role="note">
            <x-icon name="info" class="mt-0.5 size-4 shrink-0" />
            <span>{{ __('Se o cliente vai aprovar preço antes, faça um') }} <a href="{{ route('orcamentos.create', $client ? ['cliente' => $client['id']] : []) }}" class="font-semibold underline">{{ __('orçamento') }}</a>{{ __(': a ordem nasce sozinha quando ele aprovar.') }}</span>
        </p>
    @endif

    <form wire:submit="save" novalidate class="grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_22rem] lg:items-start lg:gap-6">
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
                @else
                    <div>
                        <h2 class="font-semibold text-ink">{{ __('Para quem é o serviço?') }} <span class="text-danger" aria-hidden="true">*</span></h2>
                        <p class="text-sm text-muted">{{ __('Digite o nome ou o telefone do cliente.') }}</p>
                    </div>

                    @if ($this->hasClients)
                        <x-search-input id="busca-cliente" :label="__('Buscar cliente por nome ou telefone')" wire:model.live.debounce.300ms="clientSearch" :placeholder="__('Ex.: Maria ou 99713')" />

                        <div wire:loading.flex wire:target="clientSearch" class="items-center gap-2 px-1 text-sm text-muted">
                            <x-icon name="arrow-path" class="size-4 animate-spin" /> Buscando...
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

            {{-- Serviço --}}
            <x-card class="space-y-4">
                <h2 class="font-semibold text-ink">{{ __('Serviço') }}</h2>
                <x-select :label="__('O que vai ser feito')" wire:model.live="service" :options="$this->serviceOptions" :placeholder="__('Escolha o serviço')" icon="wrench" required />
                @if ($service === $this::OTHER_SERVICE)
                    <x-input :label="__('Qual serviço?')" wire:model="customService" :placeholder="__('Ex.: troca de capacitor')" required />
                @endif
                <x-input :label="__('Endereço do serviço')" wire:model="address" :placeholder="__('Rua, número e bairro')" icon="map-pin" :hint="__('Deixe em branco se ainda vai combinar.')" />
                <x-textarea :label="__('Descrição do trabalho (opcional)')" wire:model="description" rows="3" :placeholder="__('Ex.: instalar split 12.000 BTUs no quarto, com suporte para a condensadora.')" />
            </x-card>

            {{-- Materiais --}}
            <x-card class="space-y-3" data-materiais-form>
                <div>
                    <h2 class="font-semibold text-ink">{{ __('Materiais e produtos') }}</h2>
                    <p class="text-sm text-muted">{{ __('O que você vai levar ou usar no serviço. Opcional.') }}</p>
                </div>

                @if (count($materials) > 0)
                    <ul class="space-y-3">
                        @foreach ($materials as $index => $material)
                            <li wire:key="material-{{ $material['key'] }}" class="flex items-start gap-2" data-material="{{ $index }}">
                                <div class="min-w-0 flex-1">
                                    <x-input wire:model="materials.{{ $index }}.name" :placeholder="__('Ex.: suporte metálico')" :aria-label="__('Nome do material')" />
                                </div>
                                <div class="w-20 shrink-0">
                                    <x-input type="number" min="1" max="9999" inputmode="numeric" wire:model="materials.{{ $index }}.quantity" :aria-label="__('Quantidade')" />
                                </div>
                                <button type="button" wire:click="removeMaterial({{ $index }})" class="grid size-11 shrink-0 place-items-center rounded-full text-danger hover:bg-danger-soft" aria-label="{{ __('Remover :name', ['name' => $material['name'] ?: __('material')]) }}">
                                    <x-icon name="trash" class="size-5" />
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif

                <div class="flex flex-wrap items-center gap-2">
                    <x-button variant="dashed" size="sm" icon="plus" wire:click="addMaterial" data-adicionar-material>{{ __('Adicionar material') }}</x-button>
                    @if (count($this->productOptions) > 0)
                        <div x-data class="min-w-48 flex-1">
                            <label for="produto-material" class="sr-only">{{ __('Escolher dos seus produtos') }}</label>
                            <select id="produto-material" x-on:change="if ($event.target.value) { $wire.addProduct(Number($event.target.value)); $event.target.value = '' }" class="h-11 w-full rounded-control border border-line bg-surface px-3 text-sm text-ink">
                                <option value="">{{ __('Escolher dos seus produtos...') }}</option>
                                @foreach ($this->productOptions as $productId => $productName)
                                    <option value="{{ $productId }}">{{ $productName }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                </div>
            </x-card>
        </div>

        {{-- Valor e salvar --}}
        <div class="space-y-4 lg:sticky lg:top-6">
            <x-card class="space-y-4">
                <x-input
                    :label="__('Valor do serviço (:currency)', ['currency' => \App\Support\Formatter::currencySymbol()])"
                    wire:model="total"
                    inputmode="decimal"
                    :placeholder="\App\Support\Formatter::moneyInput(0)"
                    :hint="__('Quanto o cliente vai pagar. Deixe em branco se ainda não sabe.')"
                    x-mask:dynamic="{{ \App\Support\Formatter::moneyMask() }}"
                    data-valor
                />

                @if ($errors->isNotEmpty())
                    <p class="text-sm text-danger" role="alert">{{ __('Confira os campos marcados antes de salvar.') }}</p>
                @endif

                <x-button type="submit" size="lg" block wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save">{{ $orderId === null ? __('Criar ordem de serviço') : __('Salvar alterações') }}</span>
                    <span wire:loading wire:target="save">{{ __('Salvando...') }}</span>
                </x-button>
                @if ($orderId === null)
                    <p class="text-center text-xs text-muted">{{ __('Depois de criar, você agenda a data.') }}</p>
                @endif
            </x-card>
        </div>
    </form>
</div>
