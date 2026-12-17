<?php

use App\Support\Demo\ProductRepository;
use App\Support\Formatter;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Cadastro e edição de produto (§7.4). Nome e preço de venda são obrigatórios; custo e estoque são opcionais.
 *
 * Ao criar, aceita ?nome=, ?descricao=, ?preco= e ?estoque= para já preencher (ex.: vindo do cadastro por voz).
 */
new class extends Component
{
    public ?int $productId = null;

    public string $name = '';

    public string $code = '';

    public string $description = '';

    public string $price = '';

    public string $cost = '';

    public string $stock = '';

    public string $availability = 'Pronta entrega';

    public bool $active = true;

    public function mount(?int $product = null): void
    {
        if ($product === null) {
            $this->name = (string) request()->query('nome', '');
            $this->description = (string) request()->query('descricao', '');
            $this->price = (string) request()->query('preco', '');
            $this->stock = (string) request()->query('estoque', '');

            return;
        }

        $record = app(ProductRepository::class)->findOrFail($product);

        $this->productId = $product;
        $this->name = $record['name'];
        $this->code = $record['code'] ?? '';
        $this->description = $record['description'] ?? '';
        $this->price = Formatter::moneyInput($record['price']);
        $this->cost = Formatter::moneyInput($record['cost']);
        $this->stock = $record['stock'] === null ? '' : (string) $record['stock'];
        $this->availability = $record['availability'];
        $this->active = $record['active'];
    }

    public function save(ProductRepository $products): void
    {
        $this->validate(
            [
                'name' => ['required', 'string', 'min:2', 'max:120'],
                'code' => ['nullable', 'string', 'max:60'],
                'description' => ['nullable', 'string', 'max:500'],
                'price' => ['required', 'string'],
                'cost' => ['nullable', 'string'],
                'stock' => ['nullable', 'integer', 'min:0', 'max:99999'],
                'availability' => ['required', 'in:'.implode(',', ProductRepository::AVAILABILITIES)],
            ],
            [
                'price.required' => __('Informe o preço de venda, por exemplo 80,00.'),
                'stock.integer' => __('Digite só a quantidade, por exemplo 10. Ou deixe vazio.'),
                'stock.min' => __('O estoque não pode ser negativo.'),
            ],
            [
                'name' => __('nome'),
                'code' => __('código'),
                'description' => __('descrição'),
                'price' => __('preço de venda'),
                'cost' => __('custo'),
                'stock' => __('estoque'),
                'availability' => __('disponibilidade'),
            ],
        );

        $price = Formatter::parseMoney($this->price);
        $cost = trim($this->cost) === '' ? null : Formatter::parseMoney($this->cost);

        if ($price === null || $price <= 0) {
            $this->addError('price', __('Digite só o valor, por exemplo 80,00.'));

            return;
        }

        if (trim($this->cost) !== '' && $cost === null) {
            $this->addError('cost', __('Digite só o valor, por exemplo 45,00. Ou deixe vazio.'));

            return;
        }

        if ($duplicate = $products->findByName($this->name, $this->productId)) {
            $this->addError('name', __('Você já tem o produto “:name”. Use outro nome ou edite o que já existe.', ['name' => $duplicate['name']]));

            return;
        }

        if ($sameCode = $products->findByCode($this->code, $this->productId)) {
            $this->addError('code', __('Esse código já está no produto “:name”.', ['name' => $sameCode['name']]));

            return;
        }

        $record = [
            'name' => trim($this->name),
            'code' => trim($this->code) === '' ? null : trim($this->code),
            'description' => trim($this->description) === '' ? null : trim($this->description),
            'price' => $price,
            'cost' => $cost,
            'stock' => trim($this->stock) === '' ? null : (int) $this->stock,
            'availability' => $this->availability,
            'active' => $this->active,
        ];

        if ($this->productId !== null) {
            $record['id'] = $this->productId;
        }

        $products->save($record);

        session()->flash('catalog_notice', $this->productId === null ? __('Produto “:name” cadastrado.', ['name' => $record['name']]) : __('Alterações salvas.'));

        $this->redirectRoute('servicos.index', ['aba' => 'produtos']);
    }

    /**
     * Lucro por unidade, quando preço e custo são válidos.
     */
    #[Computed]
    public function margin(): ?float
    {
        $price = Formatter::parseMoney($this->price);
        $cost = Formatter::parseMoney($this->cost);

        return $price !== null && $cost !== null ? $price - $cost : null;
    }

    public function backUrl(): string
    {
        return route('servicos.index', ['aba' => 'produtos']);
    }

    public function render(): mixed
    {
        return $this->view()->title($this->productId === null ? __('Novo produto') : __('Editar produto'));
    }
};
?>

<div class="mx-auto max-w-2xl">
    <x-page-header :title="$productId === null ? __('Novo produto') : __('Editar produto')" :subtitle="$productId === null ? __('Nome e preço são obrigatórios') : $name" :back="$this->backUrl()" />

    <form wire:submit="save" class="space-y-4" novalidate>
        <x-card class="space-y-4">
            <x-input :label="__('Nome')" wire:model="name" icon="cube" :placeholder="__('Ex.: Suporte metálico')" required />
            <x-input :label="__('Código')" wire:model="code" icon="tag" :placeholder="__('Opcional')" :hint="__('Se você usa um código ou referência para este produto. Ajuda a atualizar pela lista.')" />
            <x-textarea :label="__('Descrição')" wire:model="description" rows="2" :placeholder="__('Ex.: suporte de parede para condensadora')" />
        </x-card>

        <x-card class="space-y-4">
            <h2 class="text-sm font-semibold tracking-wide text-muted uppercase">{{ __('Valores') }}</h2>
            <div class="grid grid-cols-2 gap-3">
                <x-input :label="__('Preço de venda (:currency)', ['currency' => \App\Support\Formatter::currencySymbol()])" wire:model.blur="price" inputmode="decimal" :placeholder="\App\Support\Formatter::moneyInput(80)" x-mask:dynamic="{{ \App\Support\Formatter::moneyMask() }}" required />
                <x-input :label="__('Custo (:currency)', ['currency' => \App\Support\Formatter::currencySymbol()])" wire:model.blur="cost" inputmode="decimal" :placeholder="__('Opcional')" x-mask:dynamic="{{ \App\Support\Formatter::moneyMask() }}" :hint="__('Só você vê.')" />
            </div>
            @if ($this->margin !== null)
                <p @class(['flex items-center gap-2 text-sm', 'text-success' => $this->margin >= 0, 'text-danger' => $this->margin < 0])>
                    <x-icon name="tag" class="size-4" />
                    {{ $this->margin >= 0 ? __('Você ganha :amount por unidade.', ['amount' => \App\Support\Formatter::money(abs($this->margin))]) : __('Você perde :amount por unidade.', ['amount' => \App\Support\Formatter::money(abs($this->margin))]) }}
                </p>
            @endif
        </x-card>

        <x-card class="space-y-4">
            <h2 class="text-sm font-semibold tracking-wide text-muted uppercase">{{ __('Disponibilidade') }}</h2>
            <div class="grid grid-cols-2 gap-3">
                <x-input :label="__('Estoque')" wire:model="stock" inputmode="numeric" :placeholder="__('Opcional')" x-mask="99999" :hint="__('Deixe vazio se não controla.')" />
                <x-select :label="__('Disponibilidade')" wire:model="availability" :options="array_combine(\App\Support\Demo\ProductRepository::AVAILABILITIES, array_map(fn (string $availability): string => __($availability), \App\Support\Demo\ProductRepository::AVAILABILITIES))" required />
            </div>
            <x-switch
                :label="__('Produto ativo')"
                :description="$active ? __('Aparece para o assistente e nos orçamentos.') : __('Fica guardado, mas o assistente não oferece.')"
                wire:model.live="active"
            />
        </x-card>

        <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <x-button variant="secondary" :href="$this->backUrl()">{{ __('Cancelar') }}</x-button>
            <x-button type="submit" size="lg" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">{{ __('Salvar') }}</span>
                <span wire:loading wire:target="save">{{ __('Salvando...') }}</span>
            </x-button>
        </div>
    </form>
</div>
