<?php

namespace App\Support\Ai;

use App\Support\Formatter;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Lê uma lista de produtos e serviços enviada pelo prestador (arquivo CSV/TXT ou texto colado) e devolve
 * os itens organizados para ele conferir antes de cadastrar.
 *
 * Usa a IA configurada para entender listas em qualquer formato; sem ela (ou se ela falhar), lê linha a linha
 * procurando nome e preço. Nunca inventa dados: o que a lista não traz fica vazio.
 */
class CatalogListReader
{
    /**
     * Máximo de itens lidos de uma vez.
     */
    public const MAX_ITEMS = 100;

    /**
     * Texto da lista enviado à IA (o resto é ignorado).
     */
    public const TEXT_LIMIT = 15000;

    private const NAME_LIMIT = 120;

    private const DESCRIPTION_LIMIT = 500;

    private const HEADER_WORDS = ['nome', 'produto', 'produtos', 'serviço', 'serviços', 'servico', 'servicos', 'descrição', 'descricao', 'preço', 'preco', 'valor', 'item', 'código', 'codigo', 'sku', 'tipo'];

    /**
     * Palavras do cabeçalho que identificam cada coluna (na leitura sem IA), na ordem em que são conferidas.
     *
     * @var array<string, list<string>>
     */
    private const HEADER_COLUMNS = [
        'type' => ['tipo'],
        'code' => ['código', 'codigo', 'cód', 'cod', 'sku', 'ref', 'referência', 'referencia'],
        'price' => ['preço', 'preco', 'valor'],
        'stock' => ['estoque', 'quantidade', 'qtd', 'qtde'],
        'name' => ['nome', 'produto', 'produtos', 'serviço', 'serviços', 'servico', 'servicos', 'item', 'descrição', 'descricao'],
    ];

    public function __construct(private AiProvider $ai) {}

    public function usesAi(): bool
    {
        return $this->ai->isConfigured();
    }

    /**
     * Conteúdo de um arquivo como texto UTF-8 (planilhas salvas no Excel costumam vir em Windows-1252).
     */
    public static function fileText(string $content): string
    {
        $content = (string) preg_replace('/^\xEF\xBB\xBF/', '', $content);

        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        return str_replace(["\r\n", "\r"], "\n", $content);
    }

    /**
     * Itens encontrados na lista.
     *
     * @param  string  $preferredType  service | product: tipo usado quando a lista não deixa claro
     * @return list<array{type: string, code: string|null, name: string, description: string|null, category: string|null, price_type: string, price: float|null, duration: string|null, stock: int|null}>
     */
    public function read(string $text, string $preferredType = 'service'): array
    {
        $text = Str::limit(trim($text), self::TEXT_LIMIT, '');
        $preferredType = $preferredType === 'product' ? 'product' : 'service';

        if ($text === '') {
            return [];
        }

        $items = $this->usesAi() ? $this->readWithAi($text, $preferredType) : null;
        $items ??= $this->readLineByLine($text, $preferredType);

        return $this->unique($items);
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function readWithAi(string $text, string $preferredType): ?array
    {
        $preferred = $preferredType === 'product' ? 'produto' : 'serviço';

        try {
            $result = $this->ai->generateJson(
                'Você ajuda um pequeno prestador de serviços a cadastrar o que ele oferece. Ele enviou uma lista (planilha CSV, texto ou anotações) '
                    .'com produtos e/ou serviços. Encontre cada item da lista e devolva um por item, na ordem em que aparecem. '
                    .'Ignore cabeçalhos, totais, títulos, datas e linhas que não são um produto ou serviço. Nunca invente nada que não está na lista. '
                    .'Campos: "type": "product" para algo que se vende (peça, material, mercadoria) ou "service" para um trabalho feito pelo prestador; '
                    .'se não der para saber, use "'.$preferredType.'" ('.$preferred.'). '
                    .'"code": o código, SKU ou referência do item, só se a lista tiver uma coluna ou marcação de código (ex.: "Cód. 123"), ou vazio. Nunca crie um código. '
                    .'"name": o nome do item, curto, com a primeira letra maiúscula e acentuação correta. '
                    .'"description": detalhes que a lista traz sobre o item, ou vazio. '
                    .'"category": a categoria, só se a lista informar, ou vazio. '
                    .'"price": o preço em reais como número (ex.: 1.250,90 vira 1250.9), ou 0 se a lista não traz preço. '
                    .'"price_type": para serviços, "from" se o preço é "a partir de", "evaluation" se não tem preço ou depende de avaliação, senão "fixed"; para produtos, "fixed". '
                    .'"duration": para serviços, quanto tempo leva, escrito por extenso (ex.: "1 hora e 30 minutos"), ou vazio. '
                    .'"stock": para produtos, a quantidade em estoque, ou -1 se a lista não informa.',
                "Lista enviada:\n".$text,
                [
                    'type' => 'object',
                    'properties' => [
                        'items' => [
                            'type' => 'array',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'type' => ['type' => 'string', 'enum' => ['service', 'product']],
                                    'code' => ['type' => 'string'],
                                    'name' => ['type' => 'string'],
                                    'description' => ['type' => 'string'],
                                    'category' => ['type' => 'string'],
                                    'price' => ['type' => 'number'],
                                    'price_type' => ['type' => 'string', 'enum' => ['fixed', 'from', 'evaluation']],
                                    'duration' => ['type' => 'string'],
                                    'stock' => ['type' => 'integer'],
                                ],
                                'required' => ['type', 'name', 'price', 'price_type'],
                            ],
                        ],
                    ],
                    'required' => ['items'],
                ],
            );
        } catch (AiRequestFailed $exception) {
            Log::warning('Não foi possível ler a lista de produtos e serviços com a IA.', ['error' => $exception->getMessage()]);

            return null;
        }

        if (! isset($result['items']) || ! is_array($result['items'])) {
            return null;
        }

        $items = [];

        foreach ($result['items'] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $type = ($item['type'] ?? null) === 'product' ? 'product' : (($item['type'] ?? null) === 'service' ? 'service' : $preferredType);
            $price = is_numeric($item['price'] ?? null) && (float) $item['price'] > 0 ? round((float) $item['price'], 2) : null;
            $stock = is_numeric($item['stock'] ?? null) && (int) $item['stock'] >= 0 ? (int) $item['stock'] : null;

            $items[] = $this->item(
                type: $type,
                code: $this->text($item['code'] ?? null),
                name: (string) ($item['name'] ?? ''),
                price: $price,
                priceType: (string) ($item['price_type'] ?? 'fixed'),
                description: $this->text($item['description'] ?? null),
                category: $this->text($item['category'] ?? null),
                duration: $this->text($item['duration'] ?? null),
                stock: $stock,
            );
        }

        return $items;
    }

    /**
     * Leitura sem IA: cada linha é um item; a primeira coluna é o nome e o primeiro valor em reais é o preço.
     *
     * @return list<array<string, mixed>>
     */
    private function readLineByLine(string $text, string $preferredType): array
    {
        $items = [];
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn (string $line): bool => $line !== ''));
        $columns = null;

        if ($lines !== [] && $this->nameAndPrice($lines[0])[1] === null && $this->looksLikeHeader($lines[0])) {
            $columns = $this->headerColumns(array_shift($lines));
        }

        foreach ($lines as $line) {
            $delimiter = $this->delimiter($line);

            if ($columns !== null && $delimiter !== null) {
                $cells = $this->cells($line, $delimiter, keepEmpty: true);
                $stock = $columns['stock'] !== null && preg_match('/^\d+$/', $cells[$columns['stock']] ?? '') ? (int) $cells[$columns['stock']] : null;

                $items[] = $this->item(
                    type: $columns['type'] === null ? $preferredType : $this->typeFromCell($cells[$columns['type']] ?? '', $preferredType),
                    code: $columns['code'] === null ? null : $this->text($cells[$columns['code']] ?? null),
                    name: $cells[$columns['name']] ?? '',
                    price: $columns['price'] === null ? null : $this->money($cells[$columns['price']] ?? ''),
                    priceType: 'fixed',
                    stock: $stock,
                );

                continue;
            }

            [$name, $price] = $this->nameAndPrice($line);
            $items[] = $this->item(type: $preferredType, name: $name, price: $price, priceType: 'fixed');
        }

        return $items;
    }

    /**
     * Posição de cada coluna conhecida no cabeçalho (o nome fica na primeira coluna se nenhuma for reconhecida).
     *
     * @return array{type: int|null, code: int|null, name: int, price: int|null, stock: int|null}
     */
    private function headerColumns(string $header): array
    {
        $delimiter = $this->delimiter($header);
        $cells = $delimiter === null ? [$header] : $this->cells($header, $delimiter, keepEmpty: true);
        $columns = ['type' => null, 'code' => null, 'name' => null, 'price' => null, 'stock' => null];

        foreach ($cells as $index => $cell) {
            $words = preg_split('/[^\p{L}]+/u', mb_strtolower($cell), -1, PREG_SPLIT_NO_EMPTY) ?: [];

            foreach (self::HEADER_COLUMNS as $column => $keywords) {
                if ($columns[$column] === null && array_intersect($words, $keywords) !== []) {
                    $columns[$column] = $index;
                    break;
                }
            }
        }

        $columns['name'] ??= collect(array_keys($cells))->first(fn (int $index): bool => ! in_array($index, [$columns['type'], $columns['code'], $columns['price'], $columns['stock']], true)) ?? 0;

        return $columns;
    }

    /**
     * Tipo escrito na coluna "Tipo" ("Produto", "Serviço", "peça", "mão de obra"...). Sem palavra conhecida, usa o tipo preferido.
     */
    private function typeFromCell(string $cell, string $preferredType): string
    {
        $value = Str::lower(Str::ascii(trim($cell)));

        return match (true) {
            preg_match('/^(produto|peca|material|mercadoria|item|p$)/', $value) === 1 => 'product',
            preg_match('/^(servico|mao de obra|trabalho|s$)/', $value) === 1 => 'service',
            default => $preferredType,
        };
    }

    private function delimiter(string $line): ?string
    {
        return match (true) {
            str_contains($line, "\t") => "\t",
            str_contains($line, ';') => ';',
            str_contains($line, '|') => '|',
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    private function cells(string $line, string $delimiter, bool $keepEmpty = false): array
    {
        $cells = array_map('trim', str_getcsv($line, $delimiter, '"', ''));

        return $keepEmpty ? $cells : array_values(array_filter($cells, fn (string $cell): bool => $cell !== ''));
    }

    /**
     * @return array{0: string, 1: float|null}
     */
    private function nameAndPrice(string $line): array
    {
        $delimiter = $this->delimiter($line);

        if ($delimiter !== null) {
            $cells = $this->cells($line, $delimiter);
            $name = $cells[0] ?? '';

            foreach (array_slice($cells, 1) as $cell) {
                $price = $this->money($cell);

                if ($price !== null) {
                    return [$name, $price];
                }
            }

            return [$name, null];
        }

        if (preg_match('/^(.*?)[\s:,\-–]*(?:r\$\s*)?((?:\d{1,3}(?:\.\d{3})+|\d+)(?:[,.]\d{1,2})?)\s*(?:reais)?$/iu', $line, $match) && trim($match[1]) !== '') {
            return [trim($match[1]), $this->money($match[2])];
        }

        return [$line, null];
    }

    /**
     * "R$ 1.250,90", "$ 1,250.90", "35,00 €" ou "35.00" viram número (símbolos e palavras de moeda são ignorados).
     * Nulo quando não é um valor.
     */
    private function money(string $value): ?float
    {
        $value = (string) preg_replace('/[^\d.,]/u', '', $value);

        if (preg_match('/^\d+\.\d{1,2}$/', $value)) {
            return (float) $value;
        }

        $price = Formatter::parseMoney($value);

        return $price !== null && $price > 0 ? $price : null;
    }

    private function looksLikeHeader(string $line): bool
    {
        $words = preg_split('/[^\p{L}]+/u', mb_strtolower($line), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_intersect($words, self::HEADER_WORDS) !== [];
    }

    /**
     * @return array{type: string, code: string|null, name: string, description: string|null, category: string|null, price_type: string, price: float|null, duration: string|null, stock: int|null}
     */
    private function item(string $type, string $name, ?float $price, string $priceType, ?string $code = null, ?string $description = null, ?string $category = null, ?string $duration = null, ?int $stock = null): array
    {
        $name = Str::limit(Str::ucfirst(trim($name, " \t\"'-–:;,.")), self::NAME_LIMIT, '');
        $isService = $type === 'service';

        if ($isService) {
            $priceType = $price === null ? 'evaluation' : (in_array($priceType, ['fixed', 'from'], true) ? $priceType : 'fixed');
            $price = $priceType === 'evaluation' ? null : $price;
        }

        return [
            'type' => $type,
            'code' => $code === null ? null : Str::limit($code, 60, ''),
            'name' => $name,
            'description' => $description === null ? null : Str::limit($description, self::DESCRIPTION_LIMIT, ''),
            'category' => $category === null ? null : Str::limit($category, 60, ''),
            'price_type' => $isService ? $priceType : 'fixed',
            'price' => $price,
            'duration' => $isService && $duration !== null ? Str::limit($duration, 60, '') : null,
            'stock' => $isService ? null : $stock,
        ];
    }

    private function text(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : '';

        return $value === '' ? null : $value;
    }

    /**
     * Tira itens sem nome e repetidos (mesmo tipo e código, ou mesmo tipo e nome) e limita a quantidade.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array{type: string, code: string|null, name: string, description: string|null, category: string|null, price_type: string, price: float|null, duration: string|null, stock: int|null}>
     */
    private function unique(array $items): array
    {
        $seen = [];
        $unique = [];

        foreach ($items as $item) {
            $keys = array_filter([
                $item['type'].'|nome|'.Str::lower(Str::ascii($item['name'])),
                $item['code'] === null ? null : $item['type'].'|código|'.Str::upper($item['code']),
            ]);

            if (mb_strlen($item['name']) < 2 || array_intersect_key($seen, array_flip($keys)) !== []) {
                continue;
            }

            $seen += array_fill_keys($keys, true);
            $unique[] = $item;

            if (count($unique) === self::MAX_ITEMS) {
                break;
            }
        }

        return $unique;
    }
}
