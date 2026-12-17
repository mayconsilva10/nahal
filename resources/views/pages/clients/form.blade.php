<?php

use App\Rules\PhoneNumber;
use App\Support\Demo\ClientRepository;
use App\Support\Phone;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Cadastro e edição de cliente (§7.3). Só nome e WhatsApp são obrigatórios; o restante pode ser completado depois.
 *
 * Ao criar, aceita ?nome= e ?telefone= para já preencher (ex.: vindo de uma conversa).
 */
new class extends Component
{
    public ?int $clientId = null;

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $interest = '';

    public string $status = 'Novo contato';

    public string $address = '';

    public string $neighborhood = '';

    public string $city = '';

    /** @var list<array{label: string, address: string, neighborhood: string, city: string}> */
    public array $otherAddresses = [];

    public string $notes = '';

    public function mount(?int $client = null): void
    {
        if ($client === null) {
            $this->name = (string) request()->query('nome', '');
            $this->phone = (string) request()->query('telefone', '');

            return;
        }

        $record = app(ClientRepository::class)->findOrFail($client);

        $this->clientId = $client;
        $this->name = $record['name'];
        $this->phone = $record['phone'];
        $this->email = $record['email'] ?? '';
        $this->interest = $record['interest'] ?? '';
        $this->status = $record['status'];
        $this->address = $record['address'] ?? '';
        $this->neighborhood = $record['neighborhood'] ?? '';
        $this->city = $record['city'] ?? '';
        $this->otherAddresses = collect($record['other_addresses'] ?? [])
            ->map(fn (array $place): array => [
                'label' => (string) ($place['label'] ?? ''),
                'address' => (string) ($place['address'] ?? ''),
                'neighborhood' => (string) ($place['neighborhood'] ?? ''),
                'city' => (string) ($place['city'] ?? ''),
            ])
            ->values()
            ->all();
        $this->notes = $record['notes'] ?? '';
    }

    public function addAddress(): void
    {
        $this->otherAddresses[] = ['label' => '', 'address' => '', 'neighborhood' => '', 'city' => ''];
    }

    public function removeAddress(int $index): void
    {
        unset($this->otherAddresses[$index]);
        $this->otherAddresses = array_values($this->otherAddresses);
        $this->resetValidation();
    }

    public function save(ClientRepository $clients): void
    {
        $this->validate(
            [
                'name' => ['required', 'string', 'min:2', 'max:120'],
                'phone' => ['required', new PhoneNumber(allowInternational: true)],
                'email' => ['nullable', 'email', 'max:150'],
                'interest' => ['nullable', 'string', 'max:120'],
                'status' => ['required', 'in:'.implode(',', ClientRepository::STATUSES)],
                'address' => ['nullable', 'string', 'max:150'],
                'neighborhood' => ['nullable', 'string', 'max:100'],
                'city' => ['nullable', 'string', 'max:100'],
                'otherAddresses.*.label' => ['nullable', 'string', 'max:40'],
                'otherAddresses.*.address' => ['required', 'string', 'max:150'],
                'otherAddresses.*.neighborhood' => ['nullable', 'string', 'max:100'],
                'otherAddresses.*.city' => ['nullable', 'string', 'max:100'],
                'notes' => ['nullable', 'string', 'max:1000'],
            ],
            [
                'otherAddresses.*.address.required' => __('Escreva a rua e o número ou remova este endereço.'),
            ],
            [
                'name' => __('nome'),
                'phone' => 'WhatsApp',
                'email' => __('e-mail'),
                'interest' => __('serviço ou interesse'),
                'status' => __('situação'),
                'address' => __('endereço'),
                'neighborhood' => __('bairro'),
                'city' => __('cidade'),
                'notes' => __('anotações'),
            ],
        );

        if ($duplicate = $clients->findByPhone($this->phone, $this->clientId)) {
            $this->addError('phone', __('Este WhatsApp já é de :name.', ['name' => $duplicate['name']]));

            return;
        }

        $record = [
            'name' => trim($this->name),
            'phone' => Phone::normalize($this->phone),
            'email' => $this->blankToNull(mb_strtolower($this->email)),
            'interest' => $this->blankToNull($this->interest),
            'status' => $this->status,
            'address' => $this->blankToNull($this->address),
            'neighborhood' => $this->blankToNull($this->neighborhood),
            'city' => $this->blankToNull($this->city),
            'other_addresses' => collect($this->otherAddresses)
                ->map(fn (array $item): array => [
                    'label' => trim($item['label'] ?? ''),
                    'address' => trim($item['address']),
                    'neighborhood' => $this->blankToNull($item['neighborhood'] ?? ''),
                    'city' => $this->blankToNull($item['city'] ?? ''),
                ])
                ->values()
                ->all(),
            'notes' => $this->blankToNull($this->notes),
        ];

        if ($this->clientId === null) {
            $record += ['last_contact_at' => null, 'created_at' => now()];
        } else {
            $record['id'] = $this->clientId;
        }

        $saved = $clients->save($record);

        session()->flash('client_notice', $this->clientId === null ? __('Cliente cadastrado.') : __('Alterações salvas.'));

        $this->redirectRoute('clientes.show', $saved['id']);
    }

    /**
     * Sugestões para o campo de interesse (os que já aparecem nos clientes).
     *
     * @return list<string>
     */
    #[Computed]
    public function interestSuggestions(): array
    {
        return app(ClientRepository::class)->all()->pluck('interest')->filter()->unique()->sort()->values()->all();
    }

    public function cancelUrl(): string
    {
        return $this->clientId === null ? route('clientes.index') : route('clientes.show', $this->clientId);
    }

    public function render(): mixed
    {
        return $this->view()->title($this->clientId === null ? 'Novo cliente' : 'Editar cliente');
    }

    private function blankToNull(string $value): ?string
    {
        $value = trim($value);

        return $value === '' ? null : $value;
    }
};
?>

<div class="mx-auto max-w-2xl">
    <x-page-header :title="$clientId === null ? __('Novo cliente') : __('Editar cliente')" :subtitle="$clientId === null ? __('Só nome e WhatsApp são obrigatórios') : $name" :back="$this->cancelUrl()" />

    <form wire:submit="save" class="space-y-4" novalidate>
        <x-card class="space-y-4">
            <h2 class="text-sm font-semibold tracking-wide text-muted uppercase">{{ __('Contato') }}</h2>
            <x-input :label="__('Nome')" wire:model="name" icon="user" autocomplete="off" :placeholder="__('Ex.: Carlos Souza')" required />
            <x-phone-input label="WhatsApp" wire:model="phone" autocomplete="off" international required />
            <x-input :label="__('E-mail')" type="email" wire:model="email" icon="envelope" inputmode="email" autocomplete="off" :placeholder="__('Opcional')" />
        </x-card>

        <x-card class="space-y-4">
            <h2 class="text-sm font-semibold tracking-wide text-muted uppercase">{{ __('Atendimento') }}</h2>
            <x-input :label="__('Serviço ou interesse')" wire:model="interest" icon="wrench" list="sugestoes-interesse" :placeholder="__('Ex.: Limpeza de ar-condicionado')" />
            <datalist id="sugestoes-interesse">
                @foreach ($this->interestSuggestions as $suggestion)
                    <option value="{{ $suggestion }}"></option>
                @endforeach
            </datalist>
            <x-select :label="__('Situação')" wire:model="status" :options="array_combine(\App\Support\Demo\ClientRepository::STATUSES, array_map(fn (string $status): string => __($status), \App\Support\Demo\ClientRepository::STATUSES))" required />
            <x-textarea :label="__('Anotações')" wire:model="notes" rows="3" :placeholder="__('Ex.: prefere atendimento pela manhã')" :hint="__('Só você vê. Ajuda a lembrar detalhes do cliente.')" />
        </x-card>

        <x-card class="space-y-4">
            <h2 class="text-sm font-semibold tracking-wide text-muted uppercase">{{ __('Endereço') }}</h2>
            <x-input :label="__('Rua e número')" wire:model="address" icon="map-pin" :placeholder="__('Ex.: Rua das Palmeiras, 120')" />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-input :label="__('Bairro')" wire:model="neighborhood" :placeholder="__('Ex.: Centro')" />
                <x-input :label="__('Cidade')" wire:model="city" :placeholder="__('Ex.: Campinas - SP')" />
            </div>

            @foreach ($otherAddresses as $index => $otherAddress)
                <div class="rounded-control border border-line p-3" wire:key="outro-endereco-{{ $index }}" data-outro-endereco>
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-sm font-semibold text-ink">{{ __('Outro endereço') }}</p>
                        <button type="button" wire:click="removeAddress({{ $index }})" class="grid size-11 place-items-center rounded-full text-danger hover:bg-danger-soft" aria-label="{{ __('Remover este endereço') }}">
                            <x-icon name="trash" class="size-5" />
                        </button>
                    </div>
                    <div class="mt-2 space-y-4">
                        <x-input :label="__('Nome do local')" wire:model="otherAddresses.{{ $index }}.label" icon="tag" :placeholder="__('Ex.: Loja, casa da mãe')" />
                        <x-input :label="__('Rua e número')" wire:model="otherAddresses.{{ $index }}.address" icon="map-pin" :placeholder="__('Ex.: Rua Conceição, 233')" />
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-input :label="__('Bairro')" wire:model="otherAddresses.{{ $index }}.neighborhood" :placeholder="__('Ex.: Centro')" />
                            <x-input :label="__('Cidade')" wire:model="otherAddresses.{{ $index }}.city" :placeholder="__('Ex.: Campinas - SP')" />
                        </div>
                    </div>
                </div>
            @endforeach

            <x-button variant="dashed" wire:click="addAddress" icon="plus" block>{{ __('Adicionar outro endereço') }}</x-button>
        </x-card>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <x-button variant="secondary" :href="$this->cancelUrl()">{{ __('Cancelar') }}</x-button>
            <x-button type="submit" size="lg" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">{{ $clientId === null ? __('Cadastrar cliente') : __('Salvar alterações') }}</span>
                <span wire:loading wire:target="save">{{ __('Salvando...') }}</span>
            </x-button>
        </div>
    </form>
</div>
