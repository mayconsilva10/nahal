<?php

namespace App\Support\Live;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * Troca a sessão da demonstração pelo banco nos cadastros de catálogo, mantendo o formato em array usado pelas telas.
 */
trait StoresCatalogInDatabase
{
    /**
     * @return HasMany<Model, Organization>
     */
    abstract protected function records(): HasMany;

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function all(): Collection
    {
        return $this->records()->get()->map(fn (Model $record): array => $this->toRecordArray($record))->values();
    }

    /**
     * @param  array<string, mixed>  $record
     * @return array<string, mixed>
     */
    public function save(array $record): array
    {
        $attributes = collect($record)->only($this->records()->getRelated()->getFillable())->except('organization_id')->all();
        $model = isset($record['id'])
            ? tap($this->records()->findOrFail($record['id']))->update($attributes)
            : $this->records()->create($attributes);

        return $this->toRecordArray($model->refresh());
    }

    public function delete(int $id): void
    {
        $this->records()->whereKey($id)->delete();
    }

    protected function seed(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    private function toRecordArray(Model $record): array
    {
        return collect($record->attributesToArray())->except(['organization_id', 'created_at', 'updated_at'])->all();
    }
}
