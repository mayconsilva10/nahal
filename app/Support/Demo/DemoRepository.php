<?php

namespace App\Support\Demo;

use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Base dos repositórios de dados fictícios: registros fixos + alterações da sessão.
 */
abstract class DemoRepository
{
    public function __construct(protected DemoStore $store) {}

    /**
     * Nome da coleção usado para guardar alterações na sessão.
     */
    abstract protected function collection(): string;

    /**
     * Registros fictícios de base. Datas devem ser relativas a now().
     *
     * @return list<array<string, mixed>>
     */
    abstract protected function seed(): array;

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function all(): Collection
    {
        return collect($this->store->merge($this->collection(), $this->seed()));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array
    {
        return $this->all()->firstWhere('id', $id);
    }

    /**
     * @return array<string, mixed>
     */
    public function findOrFail(int $id): array
    {
        return $this->find($id) ?? throw new NotFoundHttpException;
    }

    /**
     * Cria (sem id) ou atualiza (com id) um registro durante a sessão.
     *
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    public function save(array $record): array
    {
        if (! isset($record['id'])) {
            $record['id'] = ((int) $this->all()->max('id')) + 1;
        } else {
            $record = array_merge($this->find($record['id']) ?? [], $record);
        }

        $this->store->put($this->collection(), $record);

        return $record;
    }

    public function delete(int $id): void
    {
        $this->store->forget($this->collection(), $id);
    }
}
