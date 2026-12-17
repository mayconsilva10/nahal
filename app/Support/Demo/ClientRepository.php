<?php

namespace App\Support\Demo;

use Illuminate\Support\Collection;

/**
 * Clientes fictícios.
 *
 * Registro: id, name, phone, email, address, neighborhood, city (endereço principal), other_addresses (lista de {label, address, neighborhood, city}, com address = rua e número),
 * interest, status, notes, last_contact_at (nulo quando ainda não houve contato), created_at.
 * Situações: "Novo contato", "Em negociação", "Cliente ativo", "Inativo".
 */
class ClientRepository extends DemoRepository
{
    public const STATUSES = ['Novo contato', 'Em negociação', 'Cliente ativo', 'Inativo'];

    /**
     * Filtros da lista de clientes: chave da URL => [rótulo, situação (nula = todas)].
     */
    public const FILTERS = [
        'todos' => ['label' => 'Todos', 'status' => null],
        'novos' => ['label' => 'Novos', 'status' => 'Novo contato'],
        'negociacao' => ['label' => 'Em negociação', 'status' => 'Em negociação'],
        'ativos' => ['label' => 'Ativos', 'status' => 'Cliente ativo'],
        'inativos' => ['label' => 'Inativos', 'status' => 'Inativo'],
    ];

    /**
     * Clientes do filtro escolhido que combinam com a busca (nome, telefone, interesse ou endereço), em ordem alfabética.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function search(string $filter = 'todos', string $term = ''): Collection
    {
        $term = mb_strtolower(trim($term));
        $digits = (string) preg_replace('/\D/', '', $term);

        return $this->all()
            ->filter(fn (array $client): bool => $this->matchesFilter($client, $filter))
            ->filter(function (array $client) use ($term, $digits): bool {
                if ($term === '') {
                    return true;
                }

                if (strlen($digits) >= 3 && str_contains((string) preg_replace('/\D/', '', $client['phone']), $digits)) {
                    return true;
                }

                $searchable = [$client['name'], $client['interest'], $client['address'], $client['neighborhood'], $client['city'], $client['email']];

                return collect($searchable)
                    ->filter()
                    ->contains(fn (string $value): bool => str_contains(mb_strtolower($value), $term));
            })
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }

    /**
     * Endereço em uma linha: "rua e número - bairro - cidade" (o principal do cliente ou um dos outros endereços).
     *
     * @param  array{address?: ?string, neighborhood?: ?string, city?: ?string}  $place
     */
    public static function fullAddress(array $place): string
    {
        return collect([$place['address'] ?? null, $place['neighborhood'] ?? null, $place['city'] ?? null])
            ->map(fn (?string $part): string => trim((string) $part))
            ->filter()
            ->implode(' - ');
    }

    /**
     * Sugestões do assistente que o prestador ainda não decidiu (ver ClientDetailsRecorder), da mais nova para a mais antiga.
     *
     * @param  array<string, mixed>  $client
     * @return list<array<string, mixed>>
     */
    public static function pendingSuggestions(array $client): array
    {
        return collect($client['assistant_suggestions'] ?? [])
            ->reject(fn (array $suggestion): bool => $suggestion['dismissed'] ?? false)
            ->sortByDesc('at')
            ->values()
            ->all();
    }

    /**
     * Aceita a sugestão do assistente. No endereço, $mode "replace" troca o principal e "other" guarda como outro endereço.
     * Devolve o aviso para o prestador, ou nulo se a sugestão não existe mais.
     */
    public function acceptSuggestion(int $clientId, string $suggestionId, string $mode = 'replace'): ?string
    {
        $client = $this->findOrFail($clientId);
        $suggestion = collect(self::pendingSuggestions($client))->firstWhere('id', $suggestionId);

        if ($suggestion === null) {
            return null;
        }

        $filled = $client['assistant_filled'] ?? [];
        $mark = ['evidence' => $suggestion['evidence'], 'at' => now()->toIso8601String()];
        $record = ['id' => $clientId];

        $notice = match ($suggestion['type']) {
            'name' => __('Nome trocado para ":name".', ['name' => $suggestion['value']]),
            'email' => __('E-mail guardado.'),
            'interest' => __('Interesse atualizado.'),
            'status' => __('Situação alterada para ":status".', ['status' => __($suggestion['value'])]),
            'address' => $mode === 'other' ? __('Endereço guardado em "Outros endereços".') : __('Endereço principal trocado.'),
            default => null,
        };

        if ($notice === null) {
            return null;
        }

        if ($suggestion['type'] === 'address' && $mode === 'other') {
            $record['other_addresses'] = [...($client['other_addresses'] ?? []), ['label' => '', ...$suggestion['value']]];
        } elseif ($suggestion['type'] === 'address') {
            foreach (['address', 'neighborhood', 'city'] as $field) {
                $record[$field] = $suggestion['value'][$field] ?? null;
                $filled[$field] = $mark;
            }
        } else {
            $record[$suggestion['type']] = $suggestion['value'];
            $filled[$suggestion['type']] = $mark;
        }

        $record['assistant_filled'] = $filled;
        $record['assistant_suggestions'] = $this->withoutSuggestion($client, $suggestionId, dismissed: false);
        $this->save($record);

        return $notice;
    }

    /**
     * Descarta a sugestão: ela some e não volta com o mesmo valor.
     */
    public function dismissSuggestion(int $clientId, string $suggestionId): void
    {
        $client = $this->findOrFail($clientId);

        $this->save(['id' => $clientId, 'assistant_suggestions' => $this->withoutSuggestion($client, $suggestionId, dismissed: true)]);
    }

    /**
     * Marca a sugestão como resolvida: descartada fica guardada (para não voltar); aceita sai da lista.
     *
     * @param  array<string, mixed>  $client
     * @return list<array<string, mixed>>
     */
    private function withoutSuggestion(array $client, string $suggestionId, bool $dismissed): array
    {
        return collect($client['assistant_suggestions'] ?? [])
            ->map(fn (array $suggestion): ?array => $suggestion['id'] !== $suggestionId ? $suggestion : ($dismissed ? [...$suggestion, 'dismissed' => true] : null))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Quantidade de clientes em cada filtro.
     *
     * @return array<string, int>
     */
    public function filterCounts(): array
    {
        $clients = $this->all();

        return collect(self::FILTERS)
            ->map(fn (array $definition, string $filter): int => $clients->filter(fn (array $client): bool => $this->matchesFilter($client, $filter))->count())
            ->all();
    }

    /**
     * Cliente com o mesmo telefone (comparando só os dígitos), ignorando o id informado.
     *
     * @return array<string, mixed>|null
     */
    public function findByPhone(string $phone, ?int $exceptId = null): ?array
    {
        $digits = preg_replace('/\D/', '', $phone);

        return $this->all()->first(fn (array $client): bool => $client['id'] !== $exceptId
            && preg_replace('/\D/', '', $client['phone']) === $digits);
    }

    /**
     * @param  array<string, mixed>  $client
     */
    private function matchesFilter(array $client, string $filter): bool
    {
        $status = self::FILTERS[$filter]['status'] ?? null;

        return $status === null || $client['status'] === $status;
    }

    protected function collection(): string
    {
        return 'clients';
    }

    protected function seed(): array
    {
        $now = now();

        return [
            [
                'id' => 1,
                'name' => 'Carlos Souza',
                'phone' => '(19) 99812-3344',
                'email' => 'carlos.souza@email.com',
                'address' => 'Rua das Palmeiras, 120',
                'neighborhood' => 'Jardim Botânico',
                'city' => 'Campinas - SP',
                'other_addresses' => [],
                'interest' => 'Instalação de ar-condicionado',
                'status' => 'Em negociação',
                'notes' => 'Prefere atendimento pela manhã.',
                'last_contact_at' => $now->copy()->setTime(9, 24),
                'created_at' => $now->copy()->subDays(20),
            ],
            [
                'id' => 2,
                'name' => 'Fernanda Lima',
                'phone' => '(19) 99734-5566',
                'email' => 'fernanda.lima@email.com',
                'address' => 'Av. Brasil, 560',
                'neighborhood' => 'Guanabara',
                'city' => 'Campinas - SP',
                'other_addresses' => [['label' => 'Loja', 'address' => 'Rua Conceição, 233', 'neighborhood' => 'Centro', 'city' => 'Campinas - SP']],
                'interest' => 'Limpeza de ar-condicionado',
                'status' => 'Cliente ativo',
                'notes' => 'Tem dois aparelhos de 12.000 BTUs.',
                'last_contact_at' => $now->copy()->setTime(8, 47),
                'created_at' => $now->copy()->subMonths(4),
            ],
            [
                'id' => 3,
                'name' => 'Roberto Alves',
                'phone' => '(19) 99621-7788',
                'email' => null,
                'address' => 'Rua São Pedro, 87',
                'neighborhood' => 'Centro',
                'city' => 'Sumaré - SP',
                'other_addresses' => [['label' => 'Casa da mãe', 'address' => 'Rua Ipiranga, 45', 'neighborhood' => 'Jardim Nova Veneza', 'city' => 'Sumaré - SP']],
                'interest' => 'Manutenção preventiva',
                'status' => 'Cliente ativo',
                'notes' => null,
                'last_contact_at' => $now->copy()->subDay()->setTime(17, 10),
                'created_at' => $now->copy()->subMonths(8),
            ],
            [
                'id' => 4,
                'name' => 'Juliana Mendes',
                'phone' => '(19) 99545-9900',
                'email' => 'juliana.mendes@email.com',
                'address' => 'Rua Barão de Jaguara, 1450',
                'neighborhood' => 'Centro',
                'city' => 'Campinas - SP',
                'other_addresses' => [],
                'interest' => 'Instalação de ar-condicionado',
                'status' => 'Em negociação',
                'notes' => 'Quer saber sobre garantia antes de fechar.',
                'last_contact_at' => $now->copy()->subDay()->setTime(14, 32),
                'created_at' => $now->copy()->subDays(3),
            ],
            [
                'id' => 5,
                'name' => 'Marcos Silva',
                'phone' => '(19) 99487-1122',
                'email' => null,
                'address' => 'Rua Dom Pedro II, 33',
                'neighborhood' => 'Vila Nova',
                'city' => 'Hortolândia - SP',
                'other_addresses' => [],
                'interest' => 'Limpeza de ar-condicionado',
                'status' => 'Cliente ativo',
                'notes' => null,
                'last_contact_at' => $now->copy()->subDays(5)->setTime(11, 5),
                'created_at' => $now->copy()->subYear(),
            ],
            [
                'id' => 6,
                'name' => 'Patrícia Rocha',
                'phone' => '(19) 99356-4477',
                'email' => 'patricia.rocha@email.com',
                'address' => 'Av. Orosimbo Maia, 2100, apto 52',
                'neighborhood' => 'Cambuí',
                'city' => 'Campinas - SP',
                'other_addresses' => [],
                'interest' => 'Instalação de ar-condicionado',
                'status' => 'Novo contato',
                'notes' => null,
                'last_contact_at' => $now->copy()->setTime(7, 58),
                'created_at' => $now->copy()->setTime(7, 58),
            ],
            [
                'id' => 7,
                'name' => 'Antônio Ferreira',
                'phone' => '(19) 99211-8833',
                'email' => null,
                'address' => 'Rua Sete de Setembro, 410',
                'neighborhood' => 'Vila Boa Vista',
                'city' => 'Valinhos - SP',
                'other_addresses' => [],
                'interest' => 'Manutenção preventiva',
                'status' => 'Inativo',
                'notes' => 'Último serviço há mais de um ano.',
                'last_contact_at' => $now->copy()->subMonths(14),
                'created_at' => $now->copy()->subMonths(18),
            ],
        ];
    }
}
