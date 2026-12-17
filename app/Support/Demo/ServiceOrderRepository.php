<?php

namespace App\Support\Demo;

use App\Support\Formatter;
use App\Support\ServiceOrderPhotos;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Ordens de serviço fictícias (§7.7).
 *
 * Registro: id, client_id, client_name, quote_id, service, address, scheduled_at (nulo enquanto não agendada), status, total,
 * description, materials (lista {name, quantity}), responsible (nulo = o próprio prestador), notes, photos (lista
 * {id, label, kind, path, added_at}; path = arquivo enviado, nulo nas fotos de exemplo), started_at, completed_at,
 * completion_notes, cancelled_at, cancel_reason,
 * history (lista {date, icon, title, description}).
 * Situações: "Aguardando execução", "Agendado", "Em andamento", "Concluído", "Cancelado".
 */
class ServiceOrderRepository extends DemoRepository
{
    public const STATUSES = ['Aguardando execução', 'Agendado', 'Em andamento', 'Concluído', 'Cancelado'];

    /**
     * Filtros da lista (chave da URL => rótulo e situações).
     */
    public const FILTERS = [
        'todas' => ['label' => 'Todas', 'statuses' => null],
        'aguardando' => ['label' => 'Sem data', 'statuses' => ['Aguardando execução']],
        'agendadas' => ['label' => 'Agendadas', 'statuses' => ['Agendado']],
        'andamento' => ['label' => 'Em andamento', 'statuses' => ['Em andamento']],
        'concluidas' => ['label' => 'Concluídas', 'statuses' => ['Concluído']],
        'canceladas' => ['label' => 'Canceladas', 'statuses' => ['Cancelado']],
    ];

    /**
     * Situações que ainda esperam trabalho.
     */
    public const OPEN_STATUSES = ['Aguardando execução', 'Agendado', 'Em andamento'];

    /**
     * Tipos de foto de exemplo (ilustração usada no lugar da imagem real).
     */
    public const PHOTO_KINDS = ['condensadora', 'evaporadora', 'ferramentas', 'upload'];

    /**
     * Campos que todo registro tem (registros antigos da sessão podem não ter).
     */
    private const DEFAULTS = [
        'quote_id' => null,
        'address' => null,
        'scheduled_at' => null,
        'total' => 0.0,
        'description' => null,
        'materials' => [],
        'responsible' => null,
        'notes' => null,
        'photos' => [],
        'started_at' => null,
        'completed_at' => null,
        'completion_notes' => null,
        'cancelled_at' => null,
        'cancel_reason' => null,
        'history' => [],
    ];

    protected function collection(): string
    {
        return 'service_orders';
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function all(): Collection
    {
        return parent::all()->map(fn (array $order): array => $order + self::DEFAULTS);
    }

    /**
     * Ações possíveis para a situação atual.
     * Aguardando execução → agendar, iniciar, cancelar; Agendado → iniciar (no dia ou depois), cancelar;
     * Em andamento → concluir, cancelar; Cancelado → reabrir; Concluído → nada.
     *
     * @param  array<string, mixed>  $order
     * @return list<string>
     */
    public static function availableActions(array $order): array
    {
        $scheduledAt = $order['scheduled_at'] ?? null;
        $canStart = ! $scheduledAt instanceof CarbonInterface || $scheduledAt->lessThanOrEqualTo(now()->endOfDay());

        return match ($order['status']) {
            'Aguardando execução' => ['schedule', 'start', 'cancel'],
            'Agendado' => array_values(array_filter([$canStart ? 'start' : null, 'cancel'])),
            'Em andamento' => ['complete', 'cancel'],
            'Cancelado' => ['reopen'],
            default => [],
        };
    }

    /**
     * Ordem cujos dados (cliente, serviço, valor, materiais) ainda podem ser alterados: só as que não terminaram.
     *
     * @param  array<string, mixed>  $order
     */
    public static function isEditable(array $order): bool
    {
        return in_array($order['status'], self::OPEN_STATUSES, true);
    }

    /**
     * Ordem que ainda recebe fotos e observações (canceladas ficam só no histórico).
     *
     * @param  array<string, mixed>  $order
     */
    public static function acceptsEvidence(array $order): bool
    {
        return $order['status'] !== 'Cancelado';
    }

    /**
     * Ordens de serviço com a situação informada.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function withStatus(string $status): Collection
    {
        return $this->all()->where('status', $status)->values();
    }

    /**
     * Ordens em aberto (aguardando, agendadas ou em andamento).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function open(): Collection
    {
        return $this->all()->whereIn('status', self::OPEN_STATUSES)->values();
    }

    /**
     * Ordens aprovadas que ainda não têm data ("Aguardando execução" sem scheduled_at).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function withoutDate(): Collection
    {
        return $this->withStatus('Aguardando execução')
            ->filter(fn (array $order): bool => $order['scheduled_at'] === null)
            ->values();
    }

    /**
     * Lista filtrada e buscada (cliente, serviço ou endereço). Ordem: em andamento, agendadas (pela data),
     * sem data, depois concluídas e canceladas (mais recentes primeiro).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function search(string $filter = 'todas', string $term = ''): Collection
    {
        $term = mb_strtolower(trim($term));
        $statusOrder = ['Em andamento' => 0, 'Agendado' => 1, 'Aguardando execução' => 2, 'Concluído' => 3, 'Cancelado' => 4];

        return $this->all()
            ->filter(fn (array $order): bool => $this->matchesFilter($order, $filter))
            ->filter(fn (array $order): bool => $term === ''
                || str_contains(mb_strtolower($order['client_name']), $term)
                || str_contains(mb_strtolower($order['service']), $term)
                || str_contains(mb_strtolower((string) $order['address']), $term))
            ->sortBy([
                fn (array $a, array $b): int => $statusOrder[$a['status']] <=> $statusOrder[$b['status']],
                fn (array $a, array $b): int => in_array($a['status'], self::OPEN_STATUSES, true)
                    ? $this->timestamp($a['scheduled_at']) <=> $this->timestamp($b['scheduled_at'])
                    : $this->timestamp($b['completed_at'] ?? $b['cancelled_at']) <=> $this->timestamp($a['completed_at'] ?? $a['cancelled_at']),
            ])
            ->values();
    }

    /**
     * @return array<string, int>
     */
    public function filterCounts(): array
    {
        $orders = $this->all();

        return collect(self::FILTERS)
            ->map(fn (array $definition, string $filter): int => $orders->filter(fn (array $order): bool => $this->matchesFilter($order, $filter))->count())
            ->all();
    }

    /**
     * Cria a ordem de serviço de um orçamento aprovado (ainda sem data: "Aguardando execução").
     * Produtos do orçamento viram materiais; os serviços formam a descrição.
     *
     * @param  array<string, mixed>  $quote
     * @return array<string, mixed>
     */
    public function createFromQuote(array $quote, float $total, ?string $address): array
    {
        $items = collect($quote['items']);
        $mainItem = $items->firstWhere('type', 'service') ?? $items->first();
        $services = $items->reject(fn (array $item): bool => ($item['type'] ?? null) === 'product');

        return $this->save([
            ...self::DEFAULTS,
            'client_id' => $quote['client_id'],
            'client_name' => $quote['client_name'],
            'quote_id' => $quote['id'],
            'service' => $mainItem['name'] ?? __('Serviço do orçamento'),
            'address' => $address,
            'scheduled_at' => null,
            'status' => 'Aguardando execução',
            'total' => $total,
            'description' => $services->map(fn (array $item): string => ((int) $item['quantity'] > 1 ? $item['quantity'].'x ' : '').$item['name'])->implode(', ').'. '.__('Conforme o orçamento #:id.', ['id' => $quote['id']]),
            'materials' => $items->where('type', 'product')
                ->map(fn (array $item): array => ['name' => $item['name'], 'quantity' => (int) $item['quantity']])
                ->values()
                ->all(),
            'history' => [$this->event('clipboard-check', 'Ordem criada', __('Orçamento #:id aprovado.', ['id' => $quote['id']]))],
        ]);
    }

    /**
     * Cria uma ordem de serviço sem orçamento (serviço combinado direto com o cliente). Começa sem data.
     *
     * @param  array{client_id: int, client_name: string, service: string, address: ?string, total: float, description: ?string, materials: list<array{name: string, quantity: int}>, notes?: ?string}  $data
     * @return array<string, mixed>
     */
    public function create(array $data): array
    {
        return $this->save([
            ...self::DEFAULTS,
            ...$data,
            'quote_id' => null,
            'scheduled_at' => null,
            'status' => 'Aguardando execução',
            'history' => [$this->event('clipboard-check', 'Ordem criada', __('Criada por você, sem orçamento.'))],
        ]);
    }

    /**
     * Altera os dados da ordem (cliente, serviço, endereço, valor, descrição e materiais) e registra no histórico.
     *
     * @param  array{client_id: int, client_name: string, service: string, address: ?string, total: float, description: ?string, materials: list<array{name: string, quantity: int}>}  $data
     * @return array<string, mixed>
     */
    public function updateDetails(int $id, array $data): array
    {
        $order = $this->findOrFail($id);

        if (! self::isEditable($order)) {
            throw new InvalidArgumentException('Ordem de serviço '.$order['status'].' não pode ser alterada.');
        }

        $labels = [
            'client_id' => __('cliente'),
            'service' => __('serviço'),
            'address' => __('endereço'),
            'total' => __('valor'),
            'description' => __('descrição'),
            'materials' => __('materiais'),
        ];
        $changed = collect($labels)
            ->filter(fn (string $label, string $field): bool => $field === 'total'
                ? round((float) $order['total'], 2) !== round((float) $data['total'], 2)
                : $order[$field] != $data[$field])
            ->values();

        if ($changed->isEmpty()) {
            return $order;
        }

        $description = Str::ucfirst($changed->count() > 1 ? __(':items e :last', ['items' => $changed->slice(0, -1)->implode(', '), 'last' => $changed->last()]) : $changed->first()).'.';

        return $this->save([
            'id' => $id,
            ...collect($data)->only([...array_keys($labels), 'client_name'])->all(),
            'history' => [...$order['history'], $this->event('pencil', 'Ordem alterada', $description)],
        ]);
    }

    /**
     * Marca a data da ordem de serviço (compromisso criado na agenda). Ordens em andamento ou encerradas só mudam a data.
     *
     * @return array<string, mixed>
     */
    public function schedule(int $id, CarbonInterface $startsAt): array
    {
        $order = $this->findOrFail($id);
        $changesStatus = in_array($order['status'], ['Aguardando execução', 'Agendado'], true);

        return $this->save([
            'id' => $id,
            'scheduled_at' => $startsAt->copy(),
            'status' => $changesStatus ? 'Agendado' : $order['status'],
            'history' => [...$order['history'], $this->event('calendar', $order['scheduled_at'] ? 'Data alterada' : 'Serviço agendado', Formatter::dateTime($startsAt))],
        ]);
    }

    /**
     * Tira a data da ordem de serviço (compromisso cancelado): volta a "Aguardando execução" se ainda não começou.
     *
     * @return array<string, mixed>
     */
    public function unschedule(int $id): array
    {
        $order = $this->findOrFail($id);

        if ($order['status'] !== 'Agendado') {
            return $order;
        }

        return $this->save([
            'id' => $id,
            'scheduled_at' => null,
            'status' => 'Aguardando execução',
            'history' => [...$order['history'], $this->event('calendar', 'Compromisso cancelado', __('A ordem voltou a esperar uma data.'))],
        ]);
    }

    /**
     * Começa o serviço (→ "Em andamento").
     *
     * @return array<string, mixed>
     */
    public function start(int $id): array
    {
        $order = $this->ensureAllowed($id, 'start');

        return $this->save([
            'id' => $id,
            'status' => 'Em andamento',
            'started_at' => now(),
            'history' => [...$order['history'], $this->event('wrench', 'Serviço iniciado')],
        ]);
    }

    /**
     * Conclui o serviço, registrando as observações finais para o histórico do cliente.
     *
     * @return array<string, mixed>
     */
    public function complete(int $id, ?string $notes = null, string $origin = 'Concluído pela ordem de serviço.'): array
    {
        $order = $this->ensureAllowed($id, 'complete');
        $notes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;

        return $this->save([
            'id' => $id,
            'status' => 'Concluído',
            'completed_at' => now(),
            'completion_notes' => $notes,
            'history' => [...$order['history'], $this->event('check-circle', 'Serviço concluído', $notes ?? __($origin))],
        ]);
    }

    /**
     * Cancela a ordem de serviço.
     *
     * @return array<string, mixed>
     */
    public function cancel(int $id, ?string $reason = null): array
    {
        $order = $this->ensureAllowed($id, 'cancel');
        $reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;

        return $this->save([
            'id' => $id,
            'status' => 'Cancelado',
            'cancelled_at' => now(),
            'cancel_reason' => $reason,
            'history' => [...$order['history'], $this->event('x', 'Ordem cancelada', $reason)],
        ]);
    }

    /**
     * Reabre uma ordem cancelada: volta a esperar uma data.
     *
     * @return array<string, mixed>
     */
    public function reopen(int $id): array
    {
        $order = $this->ensureAllowed($id, 'reopen');

        return $this->save([
            'id' => $id,
            'status' => 'Aguardando execução',
            'scheduled_at' => null,
            'started_at' => null,
            'cancelled_at' => null,
            'cancel_reason' => null,
            'history' => [...$order['history'], $this->event('arrow-path', 'Ordem reaberta', __('Falta combinar a data.'))],
        ]);
    }

    /**
     * Guarda as observações do serviço.
     *
     * @return array<string, mixed>
     */
    public function updateNotes(int $id, ?string $notes): array
    {
        $this->findOrFail($id);

        return $this->save(['id' => $id, 'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null]);
    }

    /**
     * Acrescenta uma foto de evidência. path = arquivo já gravado por ServiceOrderPhotos.
     *
     * @return array<string, mixed>
     */
    public function addPhoto(int $id, string $label, string $kind = 'upload', ?string $path = null): array
    {
        $order = $this->findOrFail($id);
        $photos = $order['photos'];
        $nextId = ((int) collect($photos)->max('id')) + 1;

        $photos[] = [
            'id' => $nextId,
            'label' => trim($label) !== '' ? trim($label) : __('Foto :id', ['id' => $nextId]),
            'kind' => in_array($kind, self::PHOTO_KINDS, true) ? $kind : 'upload',
            'path' => $path,
            'added_at' => now(),
        ];

        return $this->save(['id' => $id, 'photos' => $photos]);
    }

    /**
     * Foto da ordem pelo id.
     *
     * @return array<string, mixed>|null
     */
    public function photo(int $id, int $photoId): ?array
    {
        $order = $this->find($id);

        return $order === null ? null : collect($order['photos'])->firstWhere('id', $photoId);
    }

    /**
     * Remove uma foto de evidência (e o arquivo, se houver).
     *
     * @return array<string, mixed>
     */
    public function removePhoto(int $id, int $photoId): array
    {
        $order = $this->findOrFail($id);
        $photo = collect($order['photos'])->firstWhere('id', $photoId);

        if (($photo['path'] ?? null) !== null) {
            app(ServiceOrderPhotos::class)->delete($photo['path']);
        }

        return $this->save([
            'id' => $id,
            'photos' => collect($order['photos'])->reject(fn (array $photo): bool => $photo['id'] === $photoId)->values()->all(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $order
     */
    private function matchesFilter(array $order, string $filter): bool
    {
        $statuses = self::FILTERS[$filter]['statuses'] ?? null;

        return $statuses === null || in_array($order['status'], $statuses, true);
    }

    /**
     * @return array<string, mixed>
     */
    private function ensureAllowed(int $id, string $action): array
    {
        $order = $this->findOrFail($id);

        if (! in_array($action, self::availableActions($order), true)) {
            throw new InvalidArgumentException('Ação "'.$action.'" não permitida para ordem de serviço '.$order['status'].'.');
        }

        return $order;
    }

    private function timestamp(?CarbonInterface $date): int
    {
        return $date?->getTimestamp() ?? PHP_INT_MAX;
    }

    /**
     * @return array{date: CarbonInterface, icon: string, title: string, description: ?string}
     */
    private function event(string $icon, string $title, ?string $description = null, ?CarbonInterface $date = null): array
    {
        return ['date' => $date ?? now(), 'icon' => $icon, 'title' => $title, 'description' => $description];
    }

    protected function seed(): array
    {
        $today = now()->startOfDay();

        return [
            [
                'id' => 1,
                'client_id' => 1,
                'client_name' => 'Carlos Souza',
                'quote_id' => null,
                'service' => 'Instalação de ar-condicionado',
                'address' => 'Rua das Palmeiras, 120',
                'scheduled_at' => $today->copy()->setTime(8, 0),
                'status' => 'Em andamento',
                'total' => 530.0,
                'description' => 'Instalação de split 12.000 BTUs no quarto do casal, com suporte metálico para a condensadora, tubulação de até 3 metros e teste de funcionamento.',
                'materials' => [
                    ['name' => 'Suporte metálico', 'quantity' => 1],
                    ['name' => 'Tubulação de cobre (metro)', 'quantity' => 3],
                    ['name' => 'Fita PVC', 'quantity' => 1],
                ],
                'responsible' => null,
                'notes' => 'Cliente pediu para passar a tubulação por dentro da parede.',
                'photos' => [
                    ['id' => 1, 'label' => 'Condensadora instalada', 'kind' => 'condensadora', 'added_at' => $today->copy()->setTime(9, 10)],
                    ['id' => 2, 'label' => 'Aparelho no quarto', 'kind' => 'evaporadora', 'added_at' => $today->copy()->setTime(9, 25)],
                ],
                'started_at' => $today->copy()->setTime(8, 5),
                'completed_at' => null,
                'completion_notes' => null,
                'cancelled_at' => null,
                'cancel_reason' => null,
                'history' => [
                    $this->event('clipboard-check', 'Ordem criada', 'Cliente aprovou pelo WhatsApp.', $today->copy()->subDays(3)->setTime(17, 40)),
                    $this->event('calendar', 'Serviço agendado', $today->format('d/m/Y').' às 08:00', $today->copy()->subDays(3)->setTime(17, 45)),
                    $this->event('wrench', 'Serviço iniciado', null, $today->copy()->setTime(8, 5)),
                ],
            ],
            [
                'id' => 2,
                'client_id' => 2,
                'client_name' => 'Fernanda Lima',
                'quote_id' => null,
                'service' => 'Limpeza de ar-condicionado',
                'address' => 'Av. Brasil, 560',
                'scheduled_at' => $today->copy()->setTime(10, 30),
                'status' => 'Agendado',
                'total' => 300.0,
                'description' => 'Limpeza completa de dois aparelhos de 12.000 BTUs (sala e quarto), com higienização da serpentina e do dreno.',
                'materials' => [
                    ['name' => 'Bactericida para ar-condicionado', 'quantity' => 1],
                ],
                'responsible' => null,
                'notes' => null,
                'photos' => [],
                'started_at' => null,
                'completed_at' => null,
                'completion_notes' => null,
                'cancelled_at' => null,
                'cancel_reason' => null,
                'history' => [
                    $this->event('clipboard-check', 'Ordem criada', null, $today->copy()->subDays(2)->setTime(11, 0)),
                    $this->event('calendar', 'Serviço agendado', $today->format('d/m/Y').' às 10:30', $today->copy()->subDays(2)->setTime(11, 5)),
                ],
            ],
            [
                'id' => 3,
                'client_id' => 3,
                'client_name' => 'Roberto Alves',
                'quote_id' => null,
                'service' => 'Manutenção preventiva',
                'address' => 'Rua São Pedro, 87',
                'scheduled_at' => $today->copy()->setTime(14, 0),
                'status' => 'Agendado',
                'total' => 150.0,
                'description' => 'Manutenção preventiva do split da sala: limpeza dos filtros, verificação do gás e da parte elétrica.',
                'materials' => [],
                'responsible' => null,
                'notes' => null,
                'photos' => [],
                'started_at' => null,
                'completed_at' => null,
                'completion_notes' => null,
                'cancelled_at' => null,
                'cancel_reason' => null,
                'history' => [
                    $this->event('clipboard-check', 'Ordem criada', null, $today->copy()->subDays(1)->setTime(16, 20)),
                    $this->event('calendar', 'Serviço agendado', $today->format('d/m/Y').' às 14:00', $today->copy()->subDays(1)->setTime(16, 25)),
                ],
            ],
            $this->completedSeed(4, 5, 'Marcos Silva', 5, 'Limpeza de ar-condicionado', 'Rua Dom Pedro II, 33', 5, [9, 0], [10, 0], 180.0,
                'Limpeza do split do escritório.', [], 'Filtro estava muito sujo. Recomendei limpeza a cada 6 meses.', ['evaporadora']),
            $this->completedSeed(5, 2, 'Fernanda Lima', null, 'Instalação de dois aparelhos split', 'Av. Brasil, 560', 10, [8, 0], [13, 0], 1250.0,
                'Instalação de dois splits 9.000 BTUs nos quartos das crianças.', [['name' => 'Suporte metálico', 'quantity' => 2], ['name' => 'Tubulação de cobre (metro)', 'quantity' => 6]],
                'Tudo funcionando. Cliente gostou do acabamento.', ['condensadora', 'evaporadora']),
            $this->completedSeed(6, 3, 'Roberto Alves', null, 'Troca de capacitor e carga de gás', 'Rua São Pedro, 87', 8, [15, 0], [16, 30], 720.0,
                'Aparelho não gelava. Trocar capacitor e completar o gás.', [['name' => 'Capacitor 35 µF', 'quantity' => 1], ['name' => 'Gás R410A (kg)', 'quantity' => 1]],
                'Capacitor queimado trocado. Garantia de 90 dias na peça.', ['ferramentas']),
            $this->completedSeed(7, 4, 'Juliana Mendes', null, 'Manutenção preventiva', 'Rua Barão de Jaguara, 1450', 3, [11, 0], [12, 0], 300.0,
                'Manutenção preventiva de dois aparelhos.', [], null, []),
        ];
    }

    /**
     * Ordem concluída de exemplo, presa ao mês atual.
     *
     * @param  list<array{name: string, quantity: int}>  $materials
     * @param  array{int, int}  $start
     * @param  array{int, int}  $end
     * @param  list<string>  $photoKinds
     * @return array<string, mixed>
     */
    private function completedSeed(int $id, int $clientId, string $clientName, ?int $quoteId, string $service, string $address, int $daysAgo, array $start, array $end, float $total, string $description, array $materials, ?string $completionNotes, array $photoKinds): array
    {
        $scheduledAt = $this->dayThisMonth($daysAgo)->setTime(...$start);
        $completedAt = $this->dayThisMonth($daysAgo)->setTime(...$end);
        $labels = ['condensadora' => 'Condensadora', 'evaporadora' => 'Aparelho limpo', 'ferramentas' => 'Peça trocada'];

        return [
            'id' => $id,
            'client_id' => $clientId,
            'client_name' => $clientName,
            'quote_id' => $quoteId,
            'service' => $service,
            'address' => $address,
            'scheduled_at' => $scheduledAt,
            'status' => 'Concluído',
            'total' => $total,
            'description' => $description,
            'materials' => $materials,
            'responsible' => null,
            'notes' => null,
            'photos' => collect($photoKinds)->values()->map(fn (string $kind, int $index): array => [
                'id' => $index + 1,
                'label' => $labels[$kind],
                'kind' => $kind,
                'added_at' => $completedAt->copy()->subMinutes(10),
            ])->all(),
            'started_at' => $scheduledAt->copy(),
            'completed_at' => $completedAt,
            'completion_notes' => $completionNotes,
            'cancelled_at' => null,
            'cancel_reason' => null,
            'history' => [
                $this->event('clipboard-check', 'Ordem criada', $quoteId ? 'Orçamento #'.$quoteId.' aprovado.' : null, $scheduledAt->copy()->subDays(2)),
                $this->event('calendar', 'Serviço agendado', Formatter::dateTime($scheduledAt), $scheduledAt->copy()->subDays(2)->addMinutes(5)),
                $this->event('wrench', 'Serviço iniciado', null, $scheduledAt->copy()),
                $this->event('check-circle', 'Serviço concluído', $completionNotes, $completedAt->copy()),
            ],
        ];
    }

    /**
     * Data de alguns dias atrás, sem sair do mês atual (para o faturamento do mês fazer sentido em qualquer dia).
     */
    private function dayThisMonth(int $daysAgo): CarbonInterface
    {
        return now()->startOfDay()->subDays(min($daysAgo, now()->day - 1));
    }
}
