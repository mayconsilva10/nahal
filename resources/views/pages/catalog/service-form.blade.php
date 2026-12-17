<?php

use App\Support\Demo\ServiceRepository;
use App\Support\Formatter;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Cadastro e edição de serviço (§7.4). Só o nome é obrigatório; o valor é exigido quando o preço não é "sob avaliação".
 *
 * Ao criar, aceita ?nome=, ?descricao=, ?tipo_preco=, ?preco=, ?duracao= e ?regiao= para já preencher (ex.: vindo do cadastro por voz).
 */
new class extends Component
{
    public ?int $serviceId = null;

    public string $name = '';

    public string $code = '';

    public string $description = '';

    public string $category = '';

    public string $priceType = 'fixed';

    public string $price = '';

    public string $duration = '';

    public string $region = '';

    public string $conditions = '';

    public bool $active = true;

    public bool $hasPhoto = false;

    public function mount(?int $service = null): void
    {
        if ($service === null) {
            $this->name = (string) request()->query('nome', '');
            $this->description = (string) request()->query('descricao', '');
            $this->priceType = array_key_exists((string) request()->query('tipo_preco'), ServiceRepository::PRICE_TYPES) ? (string) request()->query('tipo_preco') : 'fixed';
            $this->price = (string) request()->query('preco', '');
            $this->duration = (string) request()->query('duracao', '');
            $this->region = (string) request()->query('regiao', '');

            return;
        }

        $record = app(ServiceRepository::class)->findOrFail($service);

        $this->serviceId = $service;
        $this->name = $record['name'];
        $this->code = $record['code'] ?? '';
        $this->description = $record['description'] ?? '';
        $this->category = $record['category'] ?? '';
        $this->priceType = $record['price_type'];
        $this->price = Formatter::moneyInput($record['price']);
        $this->duration = $record['duration'] ?? '';
        $this->region = $record['region'] ?? '';
        $this->conditions = $record['conditions'] ?? '';
        $this->active = $record['active'];
        $this->hasPhoto = $record['has_photo'] ?? false;
    }

    public function updatedPriceType(string $value): void
    {
        if ($value === 'evaluation') {
            $this->price = '';
            $this->resetValidation('price');
        }
    }

    public function save(ServiceRepository $services): void
    {
        $needsPrice = $this->priceType !== 'evaluation';

        $this->validate(
            [
                'name' => ['required', 'string', 'min:3', 'max:120'],
                'code' => ['nullable', 'string', 'max:60'],
                'description' => ['nullable', 'string', 'max:500'],
                'category' => ['nullable', 'string', 'max:60'],
                'priceType' => ['required', 'in:'.implode(',', array_keys(ServiceRepository::PRICE_TYPES))],
                'price' => $needsPrice ? ['required', 'string'] : ['nullable'],
                'duration' => ['nullable', 'string', 'max:40'],
                'region' => ['nullable', 'string', 'max:120'],
                'conditions' => ['nullable', 'string', 'max:500'],
            ],
            [
                'price.required' => __('Informe o valor ou escolha “Sob avaliação”.'),
            ],
            [
                'name' => __('nome do serviço'),
                'code' => __('código'),
                'description' => __('descrição'),
                'category' => __('categoria'),
                'priceType' => __('tipo de preço'),
                'price' => __('valor'),
                'duration' => __('duração'),
                'region' => __('região atendida'),
                'conditions' => __('observações e condições'),
            ],
        );

        $price = $needsPrice ? Formatter::parseMoney($this->price) : null;

        if ($needsPrice && ($price === null || $price <= 0)) {
            $this->addError('price', __('Digite só o valor, por exemplo 450,00.'));

            return;
        }

        if ($duplicate = $services->findByName($this->name, $this->serviceId)) {
            $this->addError('name', __('Você já tem o serviço “:name”. Use outro nome ou edite o que já existe.', ['name' => $duplicate['name']]));

            return;
        }

        if ($sameCode = $services->findByCode($this->code, $this->serviceId)) {
            $this->addError('code', __('Esse código já está no serviço “:name”.', ['name' => $sameCode['name']]));

            return;
        }

        $record = [
            'name' => trim($this->name),
            'code' => $this->blankToNull($this->code),
            'description' => $this->blankToNull($this->description),
            'category' => $this->blankToNull($this->category),
            'price_type' => $this->priceType,
            'price' => $price,
            'duration' => $this->blankToNull($this->duration),
            'region' => $this->blankToNull($this->region),
            'conditions' => $this->blankToNull($this->conditions),
            'has_photo' => $this->hasPhoto,
            'active' => $this->active,
        ];

        if ($this->serviceId !== null) {
            $record['id'] = $this->serviceId;
        }

        $services->save($record);

        session()->flash('catalog_notice', $this->serviceId === null ? __('Serviço “:name” cadastrado.', ['name' => $record['name']]) : __('Alterações salvas.'));

        $this->redirectRoute('servicos.index');
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function categories(): array
    {
        return app(ServiceRepository::class)->categories();
    }

    /**
     * Durações do seletor (inclui a atual, se for diferente das sugeridas).
     *
     * @return array<string, string>
     */
    #[Computed]
    public function durationOptions(): array
    {
        $durations = ServiceRepository::DURATIONS;

        if ($this->duration !== '' && ! in_array($this->duration, $durations, true)) {
            $durations[] = $this->duration;
        }

        return array_combine($durations, array_map(fn (string $duration): string => __($duration), $durations));
    }

    public function render(): mixed
    {
        return $this->view()->title($this->serviceId === null ? __('Novo serviço') : __('Editar serviço'));
    }

    private function blankToNull(string $value): ?string
    {
        $value = trim($value);

        return $value === '' ? null : $value;
    }
};
?>

<div class="mx-auto max-w-2xl">
    <x-page-header :title="$serviceId === null ? __('Novo serviço') : __('Editar serviço')" :subtitle="$serviceId === null ? __('Só o nome é obrigatório') : $name" :back="route('servicos.index')" />

    <form wire:submit="save" class="space-y-4" novalidate>
        <x-card class="space-y-4">
            {{-- Foto: só pré-visualização nesta fase (nada é enviado) --}}
            <div class="flex items-center gap-4" x-data="{ preview: null }" wire:ignore>
                <span class="grid size-20 shrink-0 place-items-center overflow-hidden rounded-control bg-brand-soft text-brand">
                    <template x-if="preview"><img :src="preview" alt="{{ __('Foto do serviço') }}" class="size-full object-cover"></template>
                    <span x-show="! preview"><x-icon name="wrench" class="size-8" /></span>
                </span>
                <label class="flex min-h-11 flex-1 cursor-pointer items-center gap-3 rounded-control border border-dashed border-muted/50 px-4 py-3 hover:bg-brand-soft focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-brand">
                    <x-icon name="camera" class="size-6 text-brand" />
                    <span>
                        <span class="block font-semibold text-ink" x-text="preview ? @js(__('Trocar foto')) : @js(__('Adicionar foto'))">{{ __('Adicionar foto') }}</span>
                        <span class="block text-sm text-muted">{{ __('(opcional)') }}</span>
                    </span>
                    <input
                        type="file"
                        accept="image/*"
                        class="sr-only"
                        x-on:change="const file = $event.target.files[0]; if (file) { preview = URL.createObjectURL(file); $wire.hasPhoto = true }"
                    >
                </label>
            </div>

            <x-input :label="__('Nome do serviço')" wire:model="name" :placeholder="__('Ex.: Instalação de ar-condicionado')" required />
            <x-input :label="__('Código')" wire:model="code" icon="tag" :placeholder="__('Opcional')" :hint="__('Se você usa um código ou referência para este serviço. Ajuda a atualizar pela lista.')" />
            <x-textarea :label="__('Descrição')" wire:model="description" rows="3" :placeholder="__('Ex.: Instalação de aparelhos split, com suporte, tubulação e teste de funcionamento.')" :hint="__('Escreva como explicaria para um cliente.')" />
            <x-input :label="__('Categoria')" wire:model="category" icon="tag" list="sugestoes-categoria" :placeholder="__('Ex.: Instalação')" />
            <datalist id="sugestoes-categoria">
                @foreach ($this->categories as $suggestion)
                    <option value="{{ $suggestion }}"></option>
                @endforeach
            </datalist>
        </x-card>

        <x-card class="space-y-4">
            <h2 class="text-sm font-semibold tracking-wide text-muted uppercase">{{ __('Preço e tempo') }}</h2>
            <div class="grid grid-cols-2 gap-3">
                <x-select :label="__('Preço')" wire:model.live="priceType" :options="collect(\App\Support\Demo\ServiceRepository::PRICE_TYPES)->map(fn (string $label): string => __($label))->all()" required />
                @if ($priceType === 'evaluation')
                    <div class="flex flex-col gap-1.5">
                        <span class="text-sm font-semibold text-ink" aria-hidden="true">&nbsp;</span>
                        <p class="flex min-h-11 items-center rounded-control bg-background px-3.5 text-sm text-muted">{{ __('Valor combinado depois') }}</p>
                    </div>
                @else
                    <x-input
                        :label="__('Valor (:currency)', ['currency' => \App\Support\Formatter::currencySymbol()])"
                        wire:model="price"
                        inputmode="decimal"
                        :placeholder="\App\Support\Formatter::moneyInput(450)"
                        x-mask:dynamic="{{ \App\Support\Formatter::moneyMask() }}"
                        required
                    />
                @endif
            </div>
            @if ($priceType === 'evaluation')
                <p class="flex items-start gap-2 text-sm text-muted">
                    <x-icon name="info" class="mt-0.5 size-4 shrink-0" />
                    {{ __('O assistente explica ao cliente que o valor depende de avaliação e nunca inventa um preço.') }}
                </p>
            @endif
            <x-select :label="__('Duração estimada')" wire:model="duration" icon="clock" :options="$this->durationOptions" :placeholder="__('Não informar')" />
        </x-card>

        <x-card class="space-y-4">
            <h2 class="text-sm font-semibold tracking-wide text-muted uppercase">{{ __('Onde e como') }}</h2>
            <x-input :label="__('Região atendida')" wire:model="region" icon="map-pin" :placeholder="__('Ex.: Campinas e região')" />
            <x-textarea :label="__('Observações e condições')" wire:model="conditions" rows="3" :placeholder="__('Ex.: inclui até 3 metros de tubulação')" />
            <x-switch
                :label="__('Serviço ativo')"
                :description="$active ? __('Aparece para o assistente e nos orçamentos.') : __('Fica guardado, mas o assistente não oferece.')"
                wire:model.live="active"
            />
        </x-card>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <x-button variant="secondary" :href="route('servicos.index')">{{ __('Cancelar') }}</x-button>
            <x-button type="submit" size="lg" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">{{ __('Salvar') }}</span>
                <span wire:loading wire:target="save">{{ __('Salvando...') }}</span>
            </x-button>
        </div>
    </form>
</div>
