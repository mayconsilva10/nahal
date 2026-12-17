<?php

use App\Support\Ai\CatalogListReader;
use App\Support\Demo\ProductRepository;
use App\Support\Demo\ServiceRepository;
use App\Support\Formatter;
use App\Support\XlsxText;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Cadastro por lista (§7.4): o prestador envia uma planilha do Excel (.xlsx), um arquivo CSV/TXT ou cola a lista → a IA encontra os produtos e
 * serviços → ele confere, desmarca o que não quer e salva tudo de uma vez. Itens que já existem (mesmo código ou, sem código,
 * mesmo nome) são atualizados com o que a lista trouxe, em vez de duplicados.
 *
 * Aceita ?tipo=produto (tipo usado quando a lista não deixa claro).
 */
new #[Title('Cadastrar por lista')] class extends Component
{
    use WithFileUploads;

    /**
     * Tamanho máximo do arquivo, em KB.
     */
    public const MAX_FILE_KB = 2048;

    public const STATUS_NEW = 'new';

    public const STATUS_UPDATE = 'update';

    public const STATUS_SAME = 'same';

    public const STATUS_BLOCKED = 'blocked';

    /** service | product */
    public string $type = 'service';

    /** send | review */
    public string $phase = 'send';

    /** file | text */
    public string $inputMode = 'file';

    /** @var TemporaryUploadedFile|null */
    public $listFile = null;

    public string $listText = '';

    /**
     * Itens encontrados, cada um com a situação (status), as mudanças previstas e "selected".
     *
     * @var list<array<string, mixed>>
     */
    public array $items = [];

    public function mount(): void
    {
        $this->type = request()->query('tipo') === 'produto' ? 'product' : 'service';
    }

    public function useTyping(): void
    {
        $this->inputMode = 'text';
        $this->listFile = null;
        $this->resetValidation();
    }

    public function useFile(): void
    {
        $this->inputMode = 'file';
        $this->resetValidation();
    }

    public function read(CatalogListReader $reader): void
    {
        $text = $this->inputMode === 'file' ? $this->fileText() : $this->typedText();

        if ($text === null) {
            return;
        }

        $found = $reader->read($text, $this->type);

        if ($found === []) {
            $this->addError($this->inputMode === 'file' ? 'listFile' : 'listText', __('Não encontrei nenhum produto ou serviço nessa lista. Confira se cada item está em uma linha, com o nome e o preço.'));

            return;
        }

        $this->items = array_map(fn (array $item): array => $this->withPlan($item), $found);
        $this->phase = 'review';
    }

    /**
     * Troca o item de serviço para produto (ou o contrário), quando a IA ou a lista erraram o tipo.
     */
    public function changeType(int $index): void
    {
        if ($this->phase !== 'review' || ! isset($this->items[$index])) {
            return;
        }

        $item = $this->items[$index];
        $item['type'] = $item['type'] === 'service' ? 'product' : 'service';
        $item['price_type'] = $item['type'] === 'service' && $item['price'] === null ? 'evaluation' : 'fixed';

        $this->items[$index] = $this->withPlan($item);
    }

    public function toggle(int $index): void
    {
        if (isset($this->items[$index]) && $this->isSelectable($this->items[$index])) {
            $this->items[$index]['selected'] = ! $this->items[$index]['selected'];
        }
    }

    public function sendAnother(): void
    {
        $this->phase = 'send';
        $this->items = [];
        $this->listFile = null;
        $this->listText = '';
        $this->resetValidation();
    }

    public function save(ServiceRepository $services, ProductRepository $products): void
    {
        if ($this->phase !== 'review') {
            return;
        }

        $created = 0;
        $updated = 0;
        $onlyProducts = true;

        foreach ($this->items as $item) {
            if (! $item['selected']) {
                continue;
            }

            $plan = $this->plan($item);
            $repository = $item['type'] === 'service' ? $services : $products;

            if ($plan['status'] === self::STATUS_NEW) {
                $repository->save($this->newRecord($item));
                $created++;
            } elseif ($plan['status'] === self::STATUS_UPDATE) {
                $repository->save(['id' => $plan['existing']['id']] + $plan['updates']);
                $updated++;
            } else {
                continue;
            }

            $onlyProducts = $onlyProducts && $item['type'] === 'product';
        }

        if ($created + $updated === 0) {
            $this->addError('items', __('Marque pelo menos um item para salvar.'));

            return;
        }

        $parts = array_filter([
            $created > 0 ? trans_choice('cadastrei :count item novo|cadastrei :count itens novos', $created) : null,
            $updated > 0 ? trans_choice('atualizei :count item|atualizei :count itens', $updated) : null,
        ]);

        session()->flash('catalog_notice', __('Pronto! Da sua lista, :parts.', ['parts' => implode(' '.__('e').' ', $parts)]));
        $this->redirectRoute('servicos.index', $onlyProducts ? ['aba' => 'produtos'] : []);
    }

    /**
     * Quantos itens serão salvos (novos e atualizações marcados).
     */
    #[Computed]
    public function selectedCount(): int
    {
        return count(array_filter($this->items, fn (array $item): bool => $item['selected']));
    }

    /**
     * Quantidade de itens por situação.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function statusCounts(): array
    {
        return array_count_values(array_column($this->items, 'status')) + array_fill_keys([self::STATUS_NEW, self::STATUS_UPDATE, self::STATUS_SAME, self::STATUS_BLOCKED], 0);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public function isSelectable(array $item): bool
    {
        return in_array($item['status'], [self::STATUS_NEW, self::STATUS_UPDATE], true);
    }

    /**
     * Linha de detalhes do item: código, preço e o que mais a lista trouxe.
     *
     * @param  array<string, mixed>  $item
     */
    public function details(array $item): string
    {
        if ($item['type'] === 'service') {
            $details = [ServiceRepository::priceLabel($item), $item['duration'] === null ? null : __($item['duration'])];
        } else {
            $details = [
                $item['price'] === null ? null : Formatter::money((float) $item['price']),
                $item['stock'] === null ? null : __(':count no estoque', ['count' => $item['stock']]),
            ];
        }

        return implode(' · ', array_filter([$item['code'] === null ? null : __('Cód. :code', ['code' => $item['code']]), ...$details]));
    }

    public function backUrl(): string
    {
        return route('servicos.index', $this->type === 'service' ? [] : ['aba' => 'produtos']);
    }

    /**
     * O item com a situação calculada de novo (novo, atualizar, sem mudança ou bloqueado) e marcado quando dá para salvar.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function withPlan(array $item): array
    {
        $plan = $this->plan($item);

        return [
            'status' => $plan['status'],
            'existing_name' => $plan['existing']['name'] ?? null,
            'changes' => $plan['changes'],
            'problem' => $plan['problem'],
            'selected' => in_array($plan['status'], [self::STATUS_NEW, self::STATUS_UPDATE], true),
        ] + $item;
    }

    /**
     * O que fazer com o item: cadastrar (novo), atualizar o cadastro existente, nada (sem mudança) ou não dá (bloqueado).
     *
     * O cadastro existente é achado pelo código e, sem código, pelo nome (sem diferenciar maiúsculas e acentos).
     * Só muda o que a lista trouxe: preço, estoque e duração são trocados; código, descrição e categoria só preenchem o que está vazio.
     *
     * @param  array<string, mixed>  $item
     * @return array{status: string, existing: array<string, mixed>|null, changes: list<array{label: string, from: string|null, to: string}>, updates: array<string, mixed>, problem: string|null}
     */
    private function plan(array $item): array
    {
        $isService = $item['type'] === 'service';
        $repository = $isService ? app(ServiceRepository::class) : app(ProductRepository::class);
        $byCode = $repository->findByCode($item['code']);
        $byName = $repository->findByName($item['name']);
        $existing = $byCode ?? $byName;
        $result = ['status' => self::STATUS_BLOCKED, 'existing' => $existing, 'changes' => [], 'updates' => [], 'problem' => null];

        if ($existing === null) {
            if (! $isService && $item['price'] === null) {
                return ['problem' => __('Sem preço de venda. Cadastre depois pelo botão “Adicionar produto”.')] + $result;
            }

            return ['status' => self::STATUS_NEW] + $result;
        }

        if ($byCode === null && $item['code'] !== null && ($existing['code'] ?? null) !== null) {
            return ['problem' => __('Já existe “:name” com outro código (:code). Confira o código na lista.', ['name' => $existing['name'], 'code' => $existing['code']])] + $result;
        }

        $changes = [];
        $updates = [];
        $change = function (string $field, string $label, mixed $value, ?string $from, string $to) use (&$changes, &$updates): void {
            $updates[$field] = $value;
            $changes[] = ['label' => $label, 'from' => $from, 'to' => $to];
        };

        if ($byCode !== null && $item['name'] !== $existing['name']) {
            if ($byName !== null && $byName['id'] !== $existing['id']) {
                return ['problem' => __('O nome “:name” já está em outro cadastro.', ['name' => $item['name']])] + $result;
            }

            $change('name', __('Nome'), $item['name'], $existing['name'], $item['name']);
        }

        if ($item['code'] !== null && ($existing['code'] ?? null) === null) {
            $change('code', __('Código'), $item['code'], null, $item['code']);
        }

        if ($isService) {
            $newLabel = ServiceRepository::priceLabel($item);

            if ($item['price'] !== null && $newLabel !== ServiceRepository::priceLabel($existing)) {
                $updates['price_type'] = $item['price_type'];
                $change('price', __('Preço'), (float) $item['price'], ServiceRepository::priceLabel($existing), $newLabel);
            }

            if ($item['duration'] !== null && $item['duration'] !== $existing['duration']) {
                $change('duration', __('Duração'), $item['duration'], $existing['duration'], $item['duration']);
            }

            if ($item['category'] !== null && ($existing['category'] ?? null) === null) {
                $change('category', __('Categoria'), $item['category'], null, $item['category']);
            }
        } else {
            if ($item['price'] !== null && abs((float) $item['price'] - (float) $existing['price']) >= 0.01) {
                $change('price', __('Preço'), (float) $item['price'], Formatter::money((float) $existing['price']), Formatter::money((float) $item['price']));
            }

            if ($item['stock'] !== null && $item['stock'] !== $existing['stock']) {
                $change('stock', __('Estoque'), $item['stock'], $existing['stock'] === null ? null : (string) $existing['stock'], (string) $item['stock']);
            }
        }

        if ($item['description'] !== null && ($existing['description'] ?? null) === null) {
            $change('description', __('Descrição'), $item['description'], null, $item['description']);
        }

        return ['status' => $changes === [] ? self::STATUS_SAME : self::STATUS_UPDATE, 'changes' => $changes, 'updates' => $updates] + $result;
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function newRecord(array $item): array
    {
        if ($item['type'] === 'service') {
            return [
                'code' => $item['code'],
                'name' => $item['name'],
                'description' => $item['description'],
                'category' => $item['category'],
                'price_type' => $item['price_type'],
                'price' => $item['price'] === null ? null : (float) $item['price'],
                'duration' => $item['duration'],
                'region' => null,
                'conditions' => null,
                'has_photo' => false,
                'active' => true,
            ];
        }

        return [
            'code' => $item['code'],
            'name' => $item['name'],
            'description' => $item['description'],
            'price' => (float) $item['price'],
            'cost' => null,
            'stock' => $item['stock'],
            'availability' => 'Pronta entrega',
            'active' => true,
        ];
    }

    private function fileText(): ?string
    {
        $this->validate(
            ['listFile' => ['required', 'file', 'max:'.self::MAX_FILE_KB, 'extensions:xlsx,csv,txt,tsv']],
            [
                'listFile.required' => __('Escolha o arquivo com a sua lista.'),
                'listFile.file' => __('Não foi possível ler este arquivo. Tente de novo.'),
                'listFile.max' => __('O arquivo pode ter até 2 MB.'),
                'listFile.extensions' => __('Envie uma planilha do Excel (.xlsx), um arquivo .csv ou um .txt.'),
                'listFile.uploaded' => __('Não foi possível carregar o arquivo. Confira o tamanho e tente de novo.'),
            ],
        );

        $path = $this->listFile->getRealPath();

        if (strtolower($this->listFile->getClientOriginalExtension()) !== 'xlsx') {
            return CatalogListReader::fileText((string) file_get_contents($path));
        }

        try {
            return XlsxText::read($path, CatalogListReader::TEXT_LIMIT);
        } catch (RuntimeException) {
            $this->addError('listFile', __('Não consegui abrir essa planilha. Abra no Excel, salve de novo e tente outra vez.'));

            return null;
        }
    }

    private function typedText(): ?string
    {
        $this->validate(
            ['listText' => ['required', 'string', 'min:3', 'max:'.CatalogListReader::TEXT_LIMIT]],
            [
                'listText.required' => __('Cole ou escreva a sua lista.'),
                'listText.min' => __('Cole ou escreva a sua lista.'),
                'listText.max' => __('A lista ficou grande demais. Envie em partes.'),
            ],
        );

        return $this->listText;
    }
};
?>

<div class="mx-auto max-w-xl">
    <x-page-header :title="__('Cadastrar por lista')" :subtitle="__('Envie sua lista, eu cadastro tudo de uma vez')" :back="$this->backUrl()" />

    @if ($phase === 'send')
        <x-card class="space-y-5">
            <div class="rounded-control bg-background p-4">
                <p class="text-sm text-muted">{{ __('Pode ser uma planilha do Excel, um arquivo CSV ou de texto ou a lista que você já manda para os clientes. Um item por linha, com o nome e o preço. Por exemplo:') }}</p>
                <p class="mt-1 font-medium whitespace-pre-line text-ink">{{ __('Instalação de ar-condicionado – a partir de :price', ['price' => \App\Support\Formatter::money(450)]) }}
{{ __('Filtro de ar lavável – :price', ['price' => \App\Support\Formatter::money(35)]) }}</p>
            </div>

            @if ($inputMode === 'file')
                <form wire:submit="read" class="space-y-3" novalidate>
                    <label for="campo-arquivo-lista" class="flex min-h-32 cursor-pointer flex-col items-center justify-center gap-2 rounded-control border-2 border-dashed border-line bg-surface p-6 text-center hover:border-brand hover:bg-brand-soft focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-brand">
                        <x-icon name="document" class="size-8 text-brand" />
                        @if ($listFile)
                            <span class="font-semibold text-ink">{{ $listFile->getClientOriginalName() }}</span>
                            <span class="text-sm text-muted">{{ __('Toque para trocar o arquivo') }}</span>
                        @else
                            <span class="font-semibold text-ink">{{ __('Toque para escolher o arquivo') }}</span>
                            <span class="text-sm text-muted">{{ __('Excel, CSV ou TXT, até 2 MB') }}</span>
                        @endif
                        <input id="campo-arquivo-lista" type="file" wire:model="listFile" accept=".xlsx,.csv,.txt,.tsv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv,text/plain" class="sr-only">
                    </label>
                    <p class="text-sm text-muted" wire:loading wire:target="listFile">{{ __('Carregando arquivo...') }}</p>
                    @error('listFile')
                        <p class="text-sm text-danger" role="alert">{{ $message }}</p>
                    @enderror

                    <x-button type="submit" size="lg" icon="sparkles" block wire:loading.attr="disabled" wire:target="read,listFile">
                        <span wire:loading.remove wire:target="read">{{ __('Ler a lista') }}</span>
                        <span wire:loading wire:target="read">{{ __('Lendo a lista...') }}</span>
                    </x-button>
                    <x-button variant="ghost" icon="pencil" wire:click="useTyping" block>{{ __('Prefiro colar a lista') }}</x-button>
                </form>
            @else
                <form wire:submit="read" class="space-y-3" novalidate>
                    <x-textarea :label="__('Sua lista')" wire:model="listText" rows="8" :placeholder="__('Um item por linha, com o nome e o preço')" />
                    <x-button type="submit" size="lg" icon="sparkles" block wire:loading.attr="disabled" wire:target="read">
                        <span wire:loading.remove wire:target="read">{{ __('Ler a lista') }}</span>
                        <span wire:loading wire:target="read">{{ __('Lendo a lista...') }}</span>
                    </x-button>
                    <x-button variant="ghost" icon="paper-clip" wire:click="useFile" block>{{ __('Enviar um arquivo') }}</x-button>
                </form>
            @endif
        </x-card>

        <p class="mt-4 flex items-start gap-2 text-sm text-muted">
            <x-icon name="info" class="mt-0.5 size-4 shrink-0" />
            {{ __('Nada é salvo sem você confirmar. O que a lista não trouxer fica em branco para completar depois.') }}
        </p>
    @else
        @php
            $counts = $this->statusCounts;
            $badges = [
                'new' => [__('Novo'), 'info'],
                'update' => [__('Atualizar'), 'warning'],
                'same' => [__('Sem mudança'), 'neutral'],
                'blocked' => [__('Não dá para salvar'), 'danger'],
            ];
        @endphp
        <div class="space-y-4">
            <x-card class="space-y-4">
                <div class="flex items-start gap-3">
                    <span class="grid size-11 shrink-0 place-items-center rounded-control bg-brand-soft text-brand">
                        <x-icon name="sparkles" />
                    </span>
                    <div>
                        <h2 class="text-lg font-bold text-ink">{{ trans_choice('Encontrei :count item|Encontrei :count itens', count($items)) }}</h2>
                        <p class="text-sm text-muted" data-resumo-lista>
                            {{ implode(', ', array_filter([
                                $counts['new'] ? trans_choice(':count novo|:count novos', $counts['new']) : null,
                                $counts['update'] ? __(':count para atualizar', ['count' => $counts['update']]) : null,
                                $counts['same'] ? __(':count sem mudança', ['count' => $counts['same']]) : null,
                                $counts['blocked'] ? __(':count com problema', ['count' => $counts['blocked']]) : null,
                            ])) }}. {{ __('Desmarque o que não quer salvar.') }}
                        </p>
                    </div>
                </div>

                <ul class="divide-y divide-line rounded-control border border-line" data-itens-lista>
                    @foreach ($items as $index => $item)
                        @php($selectable = $this->isSelectable($item))
                        <li wire:key="item-{{ $index }}" class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-start">
                            <label @class(['flex min-w-0 flex-1 items-start gap-3', 'cursor-pointer' => $selectable, 'opacity-70' => ! $selectable])>
                                <input type="checkbox" class="mt-1 size-5 shrink-0 accent-brand" wire:click="toggle({{ $index }})" @checked($item['selected']) @disabled(! $selectable)>
                                <span class="min-w-0 flex-1">
                                    <span class="flex flex-wrap items-center gap-2">
                                        <span class="font-semibold text-ink">{{ $item['name'] }}</span>
                                        <x-badge :tone="$badges[$item['status']][1]">{{ $badges[$item['status']][0] }}</x-badge>
                                    </span>
                                    <span class="block text-sm font-medium text-ink" data-tipo-item>{{ $item['type'] === 'service' ? __('É um serviço') : __('É um produto') }}</span>
                                    @if ($this->details($item) !== '')
                                        <span class="block text-sm text-muted">{{ $this->details($item) }}</span>
                                    @endif
                                    @if ($item['status'] === 'update')
                                        @if ($item['existing_name'] !== $item['name'])
                                            <span class="mt-1 block text-sm text-muted">Cadastro atual: “{{ $item['existing_name'] }}”</span>
                                        @endif
                                        <span class="mt-1 block space-y-0.5 text-sm text-ink">
                                            @foreach ($item['changes'] as $change)
                                                <span class="block">{{ $change['label'] }}: <span class="text-muted">{{ $change['from'] ?? __('vazio') }}</span> → <strong>{{ $change['to'] }}</strong></span>
                                            @endforeach
                                        </span>
                                    @elseif ($item['status'] === 'same')
                                        <span class="mt-1 block text-sm text-muted">{{ __('Já está cadastrado igual à lista.') }}</span>
                                    @elseif ($item['problem'])
                                        <span class="mt-1 block text-sm text-warning-strong">{{ $item['problem'] }}</span>
                                    @endif
                                </span>
                            </label>
                            <x-button variant="secondary" size="sm" icon="arrow-path" class="ml-8 self-start sm:ml-0" wire:click="changeType({{ $index }})" wire:loading.attr="disabled" wire:target="changeType">
                                {{ $item['type'] === 'service' ? __('Mudar para produto') : __('Mudar para serviço') }}
                            </x-button>
                        </li>
                    @endforeach
                </ul>

                @error('items')
                    <p class="text-sm text-danger" role="alert">{{ $message }}</p>
                @enderror
            </x-card>

            <x-button size="lg" icon="check" block wire:click="save" wire:loading.attr="disabled" wire:target="save" :disabled="$this->selectedCount === 0">
                <span wire:loading.remove wire:target="save">{{ trans_choice('Salvar :count item|Salvar :count itens', $this->selectedCount) }}</span>
                <span wire:loading wire:target="save">{{ __('Salvando...') }}</span>
            </x-button>
            <x-button variant="ghost" icon="arrow-path" wire:click="sendAnother" block>{{ __('Enviar outra lista') }}</x-button>
        </div>
    @endif
</div>
