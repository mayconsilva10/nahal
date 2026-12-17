<?php

namespace App\Support\Demo;

use Illuminate\Contracts\Session\Session;

/**
 * Guarda na sessão as alterações feitas pelo usuário sobre os dados fictícios.
 *
 * Cada coleção mantém os registros criados/alterados ("saved") e os ids removidos ("deleted").
 * Quando o banco de dados for introduzido, esta classe deixa de existir e os repositórios passam a usar Eloquent.
 */
class DemoStore
{
    private const SESSION_PREFIX = 'serviceflow_demo';

    public function __construct(private Session $session) {}

    /**
     * Aplica as alterações da sessão sobre os registros base.
     *
     * @param  list<array<string, mixed>>  $records
     * @return list<array<string, mixed>>
     */
    public function merge(string $collection, array $records): array
    {
        $state = $this->state($collection);
        $byId = [];

        foreach ($records as $record) {
            $byId[$record['id']] = $record;
        }

        foreach ($state['saved'] as $id => $record) {
            $byId[$id] = $record;
        }

        foreach ($state['deleted'] as $id) {
            unset($byId[$id]);
        }

        return array_values($byId);
    }

    /**
     * Grava (cria ou substitui) um registro na sessão.
     *
     * @param  array<string, mixed>  $record
     */
    public function put(string $collection, array $record): void
    {
        $state = $this->state($collection);
        $state['saved'][$record['id']] = $record;
        $state['deleted'] = array_values(array_diff($state['deleted'], [$record['id']]));

        $this->session->put($this->key($collection), $state);
    }

    /**
     * Marca um registro como removido.
     */
    public function forget(string $collection, int $id): void
    {
        $state = $this->state($collection);
        unset($state['saved'][$id]);
        $state['deleted'][] = $id;

        $this->session->put($this->key($collection), $state);
    }

    /**
     * Descarta as alterações de uma coleção (ou de todas, quando nula).
     */
    public function reset(?string $collection = null): void
    {
        $this->session->forget($collection === null ? self::SESSION_PREFIX : $this->key($collection));
    }

    /**
     * Guarda um valor simples (ex.: perfil do negócio) na sessão.
     *
     * @param  array<string, mixed>  $value
     */
    public function putValue(string $name, array $value): void
    {
        $this->session->put($this->key($name), $value);
    }

    /**
     * Lê um valor simples guardado na sessão.
     *
     * @return array<string, mixed>
     */
    public function value(string $name): array
    {
        return $this->session->get($this->key($name), []);
    }

    /**
     * @return array{saved: array<int, array<string, mixed>>, deleted: list<int>}
     */
    private function state(string $collection): array
    {
        return $this->session->get($this->key($collection), ['saved' => [], 'deleted' => []]);
    }

    private function key(string $collection): string
    {
        return self::SESSION_PREFIX.'.'.$collection;
    }
}
