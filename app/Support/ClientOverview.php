<?php

namespace App\Support;

use App\Support\Demo\AppointmentRepository;
use App\Support\Demo\ClientRepository;
use App\Support\Demo\QuoteRepository;
use App\Support\Demo\ServiceOrderRepository;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Tudo o que se sabe de um cliente (§7.3 e §7.8): conversas, orçamentos, serviços, compromissos,
 * último contato e a linha do tempo das interações. Derivado dos repositórios; nada fixo nas telas.
 *
 * Com o WhatsApp conectado, tudo vem dos dados reais da organização; sem ele, da demonstração.
 */
class ClientOverview
{
    public function __construct(
        private ClientRepository $clients,
        private ConversationInbox $conversations,
        private QuoteRepository $quotes,
        private ServiceOrderRepository $serviceOrders,
        private AppointmentRepository $appointments,
    ) {}

    /**
     * Clientes do filtro e da busca, com o último contato calculado, do contato mais recente para o mais antigo.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function list(string $filter = 'todos', string $term = ''): Collection
    {
        return $this->clients->search($filter, $term)
            ->map(fn (array $client): array => [...$client, 'last_contact' => $this->lastContactAt($client)])
            ->sortByDesc(fn (array $client): int => $client['last_contact']?->getTimestamp() ?? 0)
            ->values();
    }

    /**
     * Momento do último contato: o mais recente entre o registrado no cliente e as mensagens das conversas dele.
     *
     * @param  array<string, mixed>  $client
     */
    public function lastContactAt(array $client): ?CarbonInterface
    {
        $dates = $this->conversations($client['id'])
            ->map(fn (array $conversation): CarbonInterface => $this->conversations->lastMessage($conversation)['sent_at'])
            ->push($client['last_contact_at'] ?? null)
            ->filter();

        return $dates->sortByDesc(fn (CarbonInterface $date): int => $date->getTimestamp())->first();
    }

    /**
     * Conversas do cliente, da mais recente para a mais antiga.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function conversations(int $clientId): Collection
    {
        return $this->conversations->all()
            ->where('client_id', $clientId)
            ->sortByDesc(fn (array $conversation): int => $this->conversations->lastMessage($conversation)['sent_at']->getTimestamp())
            ->values();
    }

    /**
     * Primeira conversa do cliente (a mais recente), se houver.
     *
     * @return array<string, mixed>|null
     */
    public function latestConversation(int $clientId): ?array
    {
        return $this->conversations($clientId)->first();
    }

    /**
     * Orçamentos do cliente, do mais recente para o mais antigo, com o total calculado.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function quotes(int $clientId): Collection
    {
        return $this->quotes->all()
            ->where('client_id', $clientId)
            ->map(fn (array $quote): array => [...$quote, 'total' => $this->quotes->total($quote)])
            ->sortByDesc(fn (array $quote): int => $quote['created_at']->getTimestamp())
            ->values();
    }

    /**
     * Serviços (ordens de serviço) realizados ou em andamento: primeiro os que ainda não terminaram, depois os mais recentes.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function serviceOrders(int $clientId): Collection
    {
        return $this->serviceOrders->all()
            ->where('client_id', $clientId)
            ->sortBy([
                fn (array $a, array $b): int => $this->isFinished($a) <=> $this->isFinished($b),
                fn (array $a, array $b): int => ($b['scheduled_at']?->getTimestamp() ?? PHP_INT_MAX) <=> ($a['scheduled_at']?->getTimestamp() ?? PHP_INT_MAX),
            ])
            ->values();
    }

    /**
     * Próximos compromissos do cliente (de hoje em diante, sem cancelados e concluídos).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function upcomingAppointments(int $clientId): Collection
    {
        return $this->appointments->upcoming(limit: 50)->where('client_id', $clientId)->values();
    }

    /**
     * Histórico de interações (§7.8), do mais recente para o mais antigo. Só eventos que já aconteceram.
     *
     * @param  array<string, mixed>  $client
     * @return Collection<int, array{date: CarbonInterface, icon: string, title: string, description: ?string, url: ?string}>
     */
    public function timeline(array $client): Collection
    {
        $events = collect();
        $clientId = $client['id'];

        foreach ($this->conversations($clientId) as $conversation) {
            $url = route('mensagens.show', $conversation['id']);
            $fromClient = collect($conversation['messages'])->where('from', 'client');
            $replies = collect($conversation['messages'])->whereIn('from', ['business', 'assistant'])->reject(fn (array $message): bool => ! empty($message['failed']));

            if ($first = $fromClient->first()) {
                $events->push($this->event($first['sent_at'], 'whatsapp', __('Mensagem recebida'), $first['body'], $url));
            }

            if ($fromClient->count() > 1) {
                $last = $fromClient->last();
                $events->push($this->event($last['sent_at'], 'whatsapp', __('Mensagem recebida'), $last['body'], $url));
            }

            if ($reply = $replies->last()) {
                $title = $reply['from'] === 'assistant' ? __('Resposta do assistente') : __('Você respondeu');
                $events->push($this->event($reply['sent_at'], $reply['from'] === 'assistant' ? 'sparkles' : 'send', $title, $reply['body'], $url));
            }
        }

        foreach ($this->quotes($clientId) as $quote) {
            $url = route('orcamentos.show', $quote['id']);
            $total = Formatter::money($quote['total']);

            $events->push($this->event($quote['created_at'], 'document', __('Orçamento criado'), $total.' · '.__($quote['status']), $url));

            if ($quote['sent_at'] instanceof CarbonInterface) {
                $events->push($this->event($quote['sent_at'], 'send', __('Orçamento enviado'), $total, $url));
            }
        }

        foreach ($this->serviceOrders($clientId) as $order) {
            $url = route('ordens-de-servico.show', $order['id']);

            if ($order['completed_at'] instanceof CarbonInterface) {
                $description = $order['service'].' · '.Formatter::money($order['total']).($order['completion_notes'] ? ' · '.$order['completion_notes'] : '');
                $events->push($this->event($order['completed_at'], 'check-circle', __('Serviço concluído'), $description, $url));
            } elseif ($order['status'] === 'Em andamento' && ($startedAt = $order['started_at'] ?? $order['scheduled_at']) instanceof CarbonInterface) {
                $events->push($this->event($startedAt, 'wrench', __('Serviço iniciado'), $order['service'], $url));
            } elseif ($order['status'] === 'Cancelado' && $order['cancelled_at'] instanceof CarbonInterface) {
                $events->push($this->event($order['cancelled_at'], 'x', __('Serviço cancelado'), $order['service'].($order['cancel_reason'] ? ' · '.$order['cancel_reason'] : ''), $url));
            }
        }

        $events->push($this->event($client['created_at'], 'user', __('Cliente cadastrado'), $client['interest'] ? __('Interesse: :interest', ['interest' => $client['interest']]) : null, null));

        return $events
            ->filter(fn (array $event): bool => $event['date']->lessThanOrEqualTo(now()))
            ->sortByDesc(fn (array $event): int => $event['date']->getTimestamp())
            ->values();
    }

    /**
     * @param  array<string, mixed>  $order
     */
    private function isFinished(array $order): bool
    {
        return in_array($order['status'], ['Concluído', 'Cancelado'], true);
    }

    /**
     * @return array{date: CarbonInterface, icon: string, title: string, description: ?string, url: ?string}
     */
    private function event(CarbonInterface $date, string $icon, string $title, ?string $description, ?string $url): array
    {
        return compact('date', 'icon', 'title', 'description', 'url');
    }
}
