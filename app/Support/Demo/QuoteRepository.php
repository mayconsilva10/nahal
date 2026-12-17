<?php

namespace App\Support\Demo;

use App\Support\Formatter;
use App\Support\Localization;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Orçamentos fictícios (§7.5).
 *
 * Registro: id, client_id, client_name, conversation_id (nulo se criado à mão),
 * items (lista de {type: service|product|custom, catalog_id, name, quantity, unit_price}),
 * discount_type (amount|percent), discount_value, discount_reason, conditions, valid_until,
 * status, created_at, sent_at (nulo em rascunho), reminded_at, answered_at, refusal_reason, service_order_id.
 */
class QuoteRepository extends DemoRepository
{
    public const STATUSES = ['Rascunho', 'Enviado', 'Aguardando resposta', 'Aprovado', 'Recusado', 'Expirado', 'Cancelado'];

    /**
     * Situações em que o orçamento ainda espera uma ação (sua ou do cliente).
     */
    public const OPEN_STATUSES = ['Rascunho', 'Enviado', 'Aguardando resposta'];

    /**
     * Situações em que o orçamento já foi enviado e espera a resposta do cliente.
     */
    public const WAITING_STATUSES = ['Enviado', 'Aguardando resposta'];

    /**
     * Filtros da lista: chave da URL => [rótulo, situações (nulo = todas)].
     */
    public const FILTERS = [
        'todos' => ['label' => 'Todos', 'statuses' => null],
        'rascunhos' => ['label' => 'Rascunhos', 'statuses' => ['Rascunho']],
        'enviados' => ['label' => 'Enviados', 'statuses' => ['Enviado']],
        'aguardando' => ['label' => 'Aguardando resposta', 'statuses' => ['Aguardando resposta']],
        'aprovados' => ['label' => 'Aprovados', 'statuses' => ['Aprovado']],
        'recusados' => ['label' => 'Recusados', 'statuses' => ['Recusado']],
        'encerrados' => ['label' => 'Expirados ou cancelados', 'statuses' => ['Expirado', 'Cancelado']],
    ];

    /**
     * Tipos de desconto: chave => rótulo (o rótulo de valor é o símbolo da moeda do país: "R$", "$" ou "€").
     *
     * @return array{amount: string, percent: string}
     */
    public static function discountTypes(): array
    {
        return [
            'amount' => Formatter::currencySymbol(),
            'percent' => '%',
        ];
    }

    /**
     * Prazos de validade oferecidos no formulário (dias).
     */
    public const VALIDITY_DAYS = [7, 15, 30];

    protected function collection(): string
    {
        return 'quotes';
    }

    /**
     * Calcula subtotal, desconto e total. O desconto nunca passa do subtotal nem fica negativo.
     *
     * @param  iterable<array{quantity: int|float, unit_price: int|float|null}>  $items
     * @return array{subtotal: float, discount: float, total: float}
     */
    public static function calculate(iterable $items, string $discountType = 'amount', float $discountValue = 0.0): array
    {
        $subtotal = round((float) collect($items)->sum(
            fn (array $item): float => max(0, (float) $item['quantity']) * max(0, (float) ($item['unit_price'] ?? 0))
        ), 2);

        $discount = $discountType === 'percent'
            ? $subtotal * min(100, max(0, $discountValue)) / 100
            : max(0, $discountValue);

        $discount = round(min($discount, $subtotal), 2);

        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'total' => round($subtotal - $discount, 2),
        ];
    }

    /**
     * Subtotal, desconto e total de um orçamento salvo.
     *
     * @param  array<string, mixed>  $quote
     * @return array{subtotal: float, discount: float, total: float}
     */
    public function summary(array $quote): array
    {
        return self::calculate($quote['items'], $quote['discount_type'] ?? 'amount', (float) ($quote['discount_value'] ?? 0));
    }

    /**
     * Valor total do orçamento (itens menos o desconto).
     *
     * @param  array<string, mixed>  $quote
     */
    public function total(array $quote): float
    {
        return $this->summary($quote)['total'];
    }

    /**
     * Orçamentos em aberto, do mais recente para o mais antigo.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function open(): Collection
    {
        return $this->all()
            ->filter(fn (array $quote): bool => in_array($quote['status'], self::OPEN_STATUSES, true))
            ->sortByDesc(fn (array $quote): int => $quote['created_at']->getTimestamp())
            ->values();
    }

    /**
     * Orçamento mais recente do cliente que ainda está em andamento (rascunho, enviado, aguardando ou aprovado),
     * mostrado no topo da conversa.
     *
     * @return array<string, mixed>|null
     */
    public function latestInProgressFor(int $clientId): ?array
    {
        return $this->all()
            ->filter(fn (array $quote): bool => $quote['client_id'] === $clientId
                && in_array($quote['status'], [...self::OPEN_STATUSES, 'Aprovado'], true))
            ->sortByDesc(fn (array $quote): string => $quote['created_at']->format('U').str_pad((string) $quote['id'], 10, '0', STR_PAD_LEFT))
            ->first();
    }

    /**
     * Orçamentos do filtro escolhido que combinam com a busca (cliente ou item), do mais recente para o mais antigo.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function search(string $filter = 'todos', string $term = ''): Collection
    {
        $term = mb_strtolower(trim($term));

        return $this->all()
            ->filter(fn (array $quote): bool => $this->matchesFilter($quote, $filter))
            ->filter(fn (array $quote): bool => $term === ''
                || str_contains(mb_strtolower($quote['client_name']), $term)
                || collect($quote['items'])->contains(fn (array $item): bool => str_contains(mb_strtolower($item['name']), $term)))
            ->sortByDesc(fn (array $quote): int => $quote['created_at']->getTimestamp())
            ->values();
    }

    /**
     * Quantidade de orçamentos em cada filtro.
     *
     * @return array<string, int>
     */
    public function filterCounts(): array
    {
        $quotes = $this->all();

        return collect(self::FILTERS)
            ->map(fn (array $definition, string $filter): int => $quotes->filter(fn (array $quote): bool => $this->matchesFilter($quote, $filter))->count())
            ->all();
    }

    /**
     * Pode ser alterado (ainda não foi aprovado, recusado ou encerrado).
     *
     * @param  array<string, mixed>  $quote
     */
    public static function isEditable(array $quote): bool
    {
        return in_array($quote['status'], self::OPEN_STATUSES, true);
    }

    /**
     * Ações possíveis na situação atual: send, remind, approve, refuse, cancel, delete, generate_order, duplicate.
     *
     * @param  array<string, mixed>  $quote
     * @return list<string>
     */
    public static function availableActions(array $quote, bool $withServiceOrders = true): array
    {
        return match ($quote['status']) {
            'Rascunho' => ['send', 'delete'],
            'Enviado', 'Aguardando resposta' => ['approve', 'refuse', 'remind', 'cancel'],
            'Aprovado' => match (true) {
                ! empty($quote['service_order_id']) => [],
                $withServiceOrders => ['generate_order', 'cancel'],
                default => ['cancel'],
            },
            default => ['duplicate'],
        };
    }

    /**
     * Ações possíveis para este orçamento, considerando se as ordens de serviço estão disponíveis.
     *
     * @param  array<string, mixed>  $quote
     * @return list<string>
     */
    public function actionsFor(array $quote): array
    {
        return self::availableActions($quote, $this->supportsServiceOrders());
    }

    /**
     * A aprovação pode gerar ordem de serviço.
     */
    public function supportsServiceOrders(): bool
    {
        return true;
    }

    /**
     * Marca como enviado ao cliente.
     *
     * @return array<string, mixed>
     */
    public function markAsSent(int $id): array
    {
        $this->ensureAllowed($id, 'send');

        return $this->save(['id' => $id, 'status' => 'Enviado', 'sent_at' => now()]);
    }

    /**
     * Registra o lembrete enviado: o orçamento passa a aguardar a resposta do cliente.
     *
     * @return array<string, mixed>
     */
    public function markAsReminded(int $id): array
    {
        $this->ensureAllowed($id, 'remind');

        return $this->save(['id' => $id, 'status' => 'Aguardando resposta', 'reminded_at' => now()]);
    }

    /**
     * @return array<string, mixed>
     */
    public function approve(int $id): array
    {
        $this->ensureAllowed($id, 'approve');

        return $this->save(['id' => $id, 'status' => 'Aprovado', 'answered_at' => now()]);
    }

    /**
     * @return array<string, mixed>
     */
    public function refuse(int $id, ?string $reason = null): array
    {
        $this->ensureAllowed($id, 'refuse');

        $reason = trim((string) $reason);

        return $this->save(['id' => $id, 'status' => 'Recusado', 'answered_at' => now(), 'refusal_reason' => $reason === '' ? null : $reason]);
    }

    /**
     * @return array<string, mixed>
     */
    public function cancel(int $id): array
    {
        $this->ensureAllowed($id, 'cancel');

        return $this->save(['id' => $id, 'status' => 'Cancelado', 'answered_at' => now()]);
    }

    /**
     * O assistente marcou a resposta do cliente (aprovado/recusado) e o prestador ainda não conferiu.
     *
     * @param  array<string, mixed>  $quote
     */
    public static function awaitsReview(array $quote): bool
    {
        return ! empty($quote['answered_by_assistant'])
            && empty($quote['answer_reviewed_at'])
            && in_array($quote['status'], ['Aprovado', 'Recusado'], true);
    }

    /**
     * O assistente marcou a resposta e ainda dá para voltar atrás (sem ordem de serviço gerada).
     *
     * @param  array<string, mixed>  $quote
     */
    public static function canUndoAssistantAnswer(array $quote): bool
    {
        return ! empty($quote['answered_by_assistant'])
            && in_array($quote['status'], ['Aprovado', 'Recusado'], true)
            && empty($quote['service_order_id']);
    }

    /**
     * O prestador conferiu a decisão do assistente.
     *
     * @return array<string, mixed>
     */
    public function confirmAssistantAnswer(int $id): array
    {
        $quote = $this->findOrFail($id);

        if (empty($quote['answered_by_assistant'])) {
            throw new InvalidArgumentException('O orçamento não foi marcado pelo assistente.');
        }

        return $this->save(['id' => $id, 'answer_reviewed_at' => now()]);
    }

    /**
     * Desfaz a decisão do assistente: o orçamento volta a esperar a resposta do cliente.
     *
     * @return array<string, mixed>
     */
    public function undoAssistantAnswer(int $id): array
    {
        if (! self::canUndoAssistantAnswer($this->findOrFail($id))) {
            throw new InvalidArgumentException('Não dá para desfazer a resposta deste orçamento.');
        }

        return $this->save([
            'id' => $id,
            'status' => 'Aguardando resposta',
            'answered_at' => null,
            'refusal_reason' => null,
            'answered_by_assistant' => false,
            'assistant_evidence' => null,
            'answer_reviewed_at' => null,
        ]);
    }

    /**
     * Liga o orçamento aprovado à ordem de serviço gerada a partir dele.
     *
     * @return array<string, mixed>
     */
    public function attachServiceOrder(int $id, int $serviceOrderId): array
    {
        $this->ensureAllowed($id, 'generate_order');

        return $this->save(['id' => $id, 'service_order_id' => $serviceOrderId]);
    }

    /**
     * Cria um rascunho novo com o mesmo cliente, itens e condições.
     *
     * @return array<string, mixed>
     */
    public function duplicate(int $id): array
    {
        $quote = $this->findOrFail($id);
        $this->ensureAllowed($id, 'duplicate');

        return $this->save([
            ...$this->blank(),
            'client_id' => $quote['client_id'],
            'client_name' => $quote['client_name'],
            'conversation_id' => $quote['conversation_id'] ?? null,
            'items' => $quote['items'],
            'discount_type' => $quote['discount_type'] ?? 'amount',
            'discount_value' => $quote['discount_value'] ?? 0.0,
            'discount_reason' => $quote['discount_reason'] ?? null,
            'conditions' => $quote['conditions'] ?? null,
        ]);
    }

    /**
     * Campos de um orçamento novo (rascunho criado agora, válido por 7 dias).
     *
     * @return array<string, mixed>
     */
    public function blank(): array
    {
        return [
            'client_id' => null,
            'client_name' => '',
            'conversation_id' => null,
            'items' => [],
            'discount_type' => 'amount',
            'discount_value' => 0.0,
            'discount_reason' => null,
            'conditions' => null,
            'valid_until' => now()->addDays(self::VALIDITY_DAYS[0])->endOfDay(),
            'status' => 'Rascunho',
            'created_at' => now(),
            'sent_at' => null,
            'reminded_at' => null,
            'answered_at' => null,
            'refusal_reason' => null,
            'service_order_id' => null,
        ];
    }

    /**
     * Texto enviado ao cliente pelo WhatsApp.
     *
     * @param  array<string, mixed>  $quote
     */
    public function whatsappMessage(array $quote, string $businessName): string
    {
        $summary = $this->summary($quote);
        $firstName = strtok($quote['client_name'], ' ');
        $locale = Localization::assistantLocale();

        $lines = [__('Olá, :name! Segue o orçamento de :business:', ['name' => $firstName, 'business' => $businessName], $locale), ''];

        foreach ($quote['items'] as $item) {
            $lines[] = '• '.$item['quantity'].'x '.$item['name'].' — '.Formatter::money($item['quantity'] * $item['unit_price']);
        }

        $lines[] = '';

        if ($summary['discount'] > 0) {
            $lines[] = __('Subtotal', [], $locale).': '.Formatter::money($summary['subtotal']);
            $lines[] = __('Desconto', [], $locale).': - '.Formatter::money($summary['discount']);
        }

        $lines[] = __('Total', [], $locale).': '.Formatter::money($summary['total']);

        if (! empty($quote['conditions'])) {
            $lines[] = __('Condições', [], $locale).': '.$quote['conditions'];
        }

        if ($quote['valid_until'] instanceof CarbonInterface) {
            $lines[] = __('Válido até :date', ['date' => Formatter::date($quote['valid_until'])], $locale).'.';
        }

        $lines[] = '';
        $lines[] = __('Posso confirmar?', [], $locale);

        return implode("\n", $lines);
    }

    /**
     * Texto do lembrete para quem ainda não respondeu.
     *
     * @param  array<string, mixed>  $quote
     */
    public function reminderMessage(array $quote): string
    {
        return __('Olá, :name! Passando para saber se conseguiu ver o orçamento de :amount. Qualquer dúvida, é só me chamar.', [
            'name' => strtok($quote['client_name'], ' '),
            'amount' => Formatter::money($this->total($quote)),
        ], Localization::assistantLocale());
    }

    /**
     * O que aconteceu com o orçamento, em ordem.
     *
     * @param  array<string, mixed>  $quote
     * @return list<array{date: CarbonInterface, icon: string, title: string, description: ?string}>
     */
    public function history(array $quote): array
    {
        $events = [['date' => $quote['created_at'], 'icon' => 'document', 'title' => 'Orçamento criado', 'description' => null]];

        if (($quote['sent_at'] ?? null) instanceof CarbonInterface) {
            $events[] = ['date' => $quote['sent_at'], 'icon' => 'whatsapp', 'title' => 'Enviado pelo WhatsApp', 'description' => null];
        }

        if (($quote['reminded_at'] ?? null) instanceof CarbonInterface) {
            $events[] = ['date' => $quote['reminded_at'], 'icon' => 'bell', 'title' => 'Cliente lembrado', 'description' => null];
        }

        if (($quote['answered_at'] ?? null) instanceof CarbonInterface && ! empty($quote['answered_by_assistant'])) {
            $events[] = [
                'date' => $quote['answered_at'],
                'icon' => 'sparkles',
                'title' => $quote['status'] === 'Aprovado' ? 'Assistente marcou como aprovado' : 'Assistente marcou como recusado',
                'description' => $quote['assistant_evidence'] ?? null,
            ];

            if (($quote['answer_reviewed_at'] ?? null) instanceof CarbonInterface) {
                $events[] = ['date' => $quote['answer_reviewed_at'], 'icon' => 'check', 'title' => 'Você conferiu', 'description' => null];
            }
        } elseif (($quote['answered_at'] ?? null) instanceof CarbonInterface) {
            $events[] = match ($quote['status']) {
                'Aprovado' => ['date' => $quote['answered_at'], 'icon' => 'check-circle', 'title' => 'Cliente aprovou', 'description' => null],
                'Recusado' => ['date' => $quote['answered_at'], 'icon' => 'x', 'title' => 'Cliente recusou', 'description' => $quote['refusal_reason'] ?? null],
                default => ['date' => $quote['answered_at'], 'icon' => 'x', 'title' => 'Orçamento cancelado', 'description' => null],
            };
        } elseif ($quote['status'] === 'Expirado' && ($quote['valid_until'] ?? null) instanceof CarbonInterface) {
            $events[] = ['date' => $quote['valid_until'], 'icon' => 'clock', 'title' => 'Prazo de validade acabou', 'description' => null];
        }

        return $events;
    }

    /**
     * @param  array<string, mixed>  $quote
     */
    private function matchesFilter(array $quote, string $filter): bool
    {
        $statuses = self::FILTERS[$filter]['statuses'] ?? null;

        return $statuses === null || in_array($quote['status'], $statuses, true);
    }

    protected function ensureAllowed(int $id, string $action): void
    {
        $quote = $this->findOrFail($id);

        if (! in_array($action, $this->actionsFor($quote), true)) {
            throw new InvalidArgumentException('Ação "'.$action.'" não permitida para orçamento "'.$quote['status'].'".');
        }
    }

    protected function seed(): array
    {
        $now = now();

        $quote = fn (array $fields): array => [
            'conversation_id' => null,
            'discount_type' => 'amount',
            'discount_value' => 0.0,
            'discount_reason' => null,
            'conditions' => 'Pagamento via Pix ou cartão na conclusão do serviço. Garantia de 90 dias.',
            'reminded_at' => null,
            'answered_at' => null,
            'refusal_reason' => null,
            'service_order_id' => null,
            ...$fields,
            'valid_until' => $fields['created_at']->copy()->addDays(7)->endOfDay(),
        ];

        $installation = ['type' => 'service', 'catalog_id' => 1, 'name' => 'Instalação de ar-condicionado', 'quantity' => 1, 'unit_price' => 450.0];
        $bracket = ['type' => 'product', 'catalog_id' => 1, 'name' => 'Suporte metálico', 'quantity' => 1, 'unit_price' => 80.0];

        return [
            $quote([
                'id' => 1,
                'client_id' => 1,
                'client_name' => 'Carlos Souza',
                'conversation_id' => 1,
                'items' => [$installation, $bracket],
                'status' => 'Rascunho',
                'created_at' => $now->copy()->setTime(9, 30),
                'sent_at' => null,
            ]),
            $quote([
                'id' => 2,
                'client_id' => 2,
                'client_name' => 'Fernanda Lima',
                'conversation_id' => 2,
                'items' => [
                    ['type' => 'service', 'catalog_id' => 2, 'name' => 'Limpeza de ar-condicionado', 'quantity' => 2, 'unit_price' => 150.0],
                ],
                'status' => 'Enviado',
                'created_at' => $now->copy()->setTime(8, 50),
                'sent_at' => $now->copy()->setTime(8, 52),
            ]),
            $quote([
                'id' => 3,
                'client_id' => 4,
                'client_name' => 'Juliana Mendes',
                'conversation_id' => 5,
                'items' => [
                    $installation,
                    $bracket,
                    ['type' => 'custom', 'catalog_id' => null, 'name' => 'Tubulação extra (metro)', 'quantity' => 3, 'unit_price' => 60.0],
                ],
                'status' => 'Aguardando resposta',
                'created_at' => $now->copy()->subDays(3)->setTime(15, 10),
                'sent_at' => $now->copy()->subDays(3)->setTime(15, 15),
            ]),
            $quote([
                'id' => 4,
                'client_id' => 3,
                'client_name' => 'Roberto Alves',
                'conversation_id' => 4,
                'items' => [
                    ['type' => 'service', 'catalog_id' => 3, 'name' => 'Manutenção preventiva', 'quantity' => 2, 'unit_price' => 150.0],
                ],
                'status' => 'Aguardando resposta',
                'created_at' => $now->copy()->subDay()->setTime(16, 40),
                'sent_at' => $now->copy()->subDay()->setTime(16, 45),
            ]),
            $quote([
                'id' => 5,
                'client_id' => 5,
                'client_name' => 'Marcos Silva',
                'conversation_id' => 6,
                'items' => [
                    ['type' => 'service', 'catalog_id' => 2, 'name' => 'Limpeza de ar-condicionado', 'quantity' => 1, 'unit_price' => 180.0],
                ],
                'status' => 'Aprovado',
                'created_at' => $now->copy()->subDays(9)->setTime(10, 0),
                'sent_at' => $now->copy()->subDays(9)->setTime(10, 5),
                'answered_at' => $now->copy()->subDays(8)->setTime(11, 20),
                'service_order_id' => 4,
            ]),
            $quote([
                'id' => 6,
                'client_id' => 7,
                'client_name' => 'Antônio Ferreira',
                'items' => [
                    ['type' => 'service', 'catalog_id' => 3, 'name' => 'Manutenção preventiva', 'quantity' => 1, 'unit_price' => 150.0],
                ],
                'status' => 'Expirado',
                'created_at' => $now->copy()->subMonths(2),
                'sent_at' => $now->copy()->subMonths(2),
            ]),
            $quote([
                'id' => 7,
                'client_id' => 5,
                'client_name' => 'Marcos Silva',
                'conversation_id' => 6,
                'items' => [
                    ['type' => 'service', 'catalog_id' => 4, 'name' => 'Higienização completa', 'quantity' => 2, 'unit_price' => 220.0],
                ],
                'discount_value' => 40.0,
                'discount_reason' => 'Cliente antigo',
                'status' => 'Recusado',
                'created_at' => $now->copy()->subDays(20)->setTime(14, 0),
                'sent_at' => $now->copy()->subDays(20)->setTime(14, 10),
                'answered_at' => $now->copy()->subDays(18)->setTime(9, 0),
                'refusal_reason' => 'Achou caro. Preferiu fazer só a limpeza.',
            ]),
        ];
    }
}
