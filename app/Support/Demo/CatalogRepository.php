<?php

namespace App\Support\Demo;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Base dos cadastros de Produtos e Serviços (§7.4): busca, filtro por situação (ativo/inativo) e nomes únicos.
 */
abstract class CatalogRepository extends DemoRepository
{
    /**
     * Filtros por situação: chave da URL => [rótulo, ativo (nulo = todos)].
     */
    public const STATUS_FILTERS = [
        'todos' => ['label' => 'Todos', 'active' => null],
        'ativos' => ['label' => 'Ativos', 'active' => true],
        'inativos' => ['label' => 'Inativos', 'active' => false],
    ];

    /**
     * Campos de texto considerados na busca.
     *
     * @return list<string>
     */
    abstract protected function searchableFields(): array;

    /**
     * Itens da situação escolhida que combinam com a busca, em ordem alfabética (ativos primeiro).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function search(string $status = 'todos', string $term = ''): Collection
    {
        $term = mb_strtolower(trim($term));

        return $this->all()
            ->filter(fn (array $item): bool => $this->matchesStatus($item, $status))
            ->filter(fn (array $item): bool => $term === '' || collect($this->searchableFields())
                ->map(fn (string $field): string => (string) ($item[$field] ?? ''))
                ->contains(fn (string $value): bool => str_contains(mb_strtolower($value), $term)))
            ->sortBy([
                fn (array $a, array $b): int => $b['active'] <=> $a['active'],
                fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']),
            ])
            ->values();
    }

    /**
     * Itens ativos (os que o assistente pode oferecer e que entram em orçamentos).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function active(): Collection
    {
        return $this->search('ativos');
    }

    /**
     * Quantidade de itens em cada filtro de situação.
     *
     * @return array<string, int>
     */
    public function statusCounts(): array
    {
        $items = $this->all();

        return collect(self::STATUS_FILTERS)
            ->map(fn (array $definition, string $status): int => $items->filter(fn (array $item): bool => $this->matchesStatus($item, $status))->count())
            ->all();
    }

    /**
     * Ativa ou desativa um item e devolve o registro atualizado.
     *
     * @return array<string, mixed>
     */
    public function toggleActive(int $id): array
    {
        $item = $this->findOrFail($id);

        return $this->save(['id' => $id, 'active' => ! $item['active']]);
    }

    /**
     * Item com o mesmo código (sem diferenciar maiúsculas e espaços), ignorando o id informado.
     *
     * @return array<string, mixed>|null
     */
    public function findByCode(?string $code, ?int $exceptId = null): ?array
    {
        $normalized = $this->normalizeCode($code);

        if ($normalized === '') {
            return null;
        }

        return $this->all()->first(fn (array $item): bool => $item['id'] !== $exceptId
            && $this->normalizeCode($item['code'] ?? null) === $normalized);
    }

    /**
     * Item com o mesmo nome (sem diferenciar maiúsculas, acentos e espaços), ignorando o id informado.
     *
     * @return array<string, mixed>|null
     */
    public function findByName(string $name, ?int $exceptId = null): ?array
    {
        $normalized = $this->normalizeName($name);

        return $this->all()->first(fn (array $item): bool => $item['id'] !== $exceptId
            && $this->normalizeName($item['name']) === $normalized);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function matchesStatus(array $item, string $status): bool
    {
        $active = self::STATUS_FILTERS[$status]['active'] ?? null;

        return $active === null || $item['active'] === $active;
    }

    private function normalizeName(string $name): string
    {
        return Str::lower(Str::ascii((string) preg_replace('/\s+/', ' ', trim($name))));
    }

    private function normalizeCode(?string $code): string
    {
        return Str::upper((string) preg_replace('/\s+/', '', (string) $code));
    }
}
