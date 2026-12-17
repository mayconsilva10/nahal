<?php

namespace App\Support;

use App\Support\Demo\AppointmentRepository;
use App\Support\Demo\DemoStore;
use App\Support\Demo\PaymentRepository;
use App\Support\Demo\QuoteRepository;
use App\Support\Demo\ServiceOrderRepository;
use App\Support\Live\CurrentOrganization;
use Illuminate\Support\Collection;

/**
 * Resumo do Início (§7.1): números do dia, sugestões do assistente, o que precisa de atenção e próximos compromissos.
 *
 * Tudo é derivado dos repositórios; nenhum número fica fixo nas telas. Com um número do WhatsApp conectado, as conversas
 * vêm do banco (LiveConversationInbox) e os itens marcados como vistos ficam gravados na organização.
 */
class Dashboard
{
    private const STORE_KEY = 'dashboard';

    /**
     * Orçamento enviado sem resposta há este número de dias (ou mais) vira item de atenção.
     */
    public const QUOTE_FOLLOW_UP_DAYS = 2;

    /**
     * @var Collection<int, array<string, mixed>>|null
     */
    private ?Collection $latestConversations = null;

    public function __construct(
        private ConversationInbox $conversations,
        private QuoteRepository $quotes,
        private AppointmentRepository $appointments,
        private ServiceOrderRepository $serviceOrders,
        private PaymentRepository $payments,
        private DemoStore $store,
        private CurrentOrganization $organization,
    ) {}

    /**
     * Conta sem nenhum movimento: sem conversas, orçamentos, compromissos nem ordens de serviço.
     */
    public function isEmpty(): bool
    {
        return $this->latestConversations()->isEmpty()
            && $this->quotes->all()->isEmpty()
            && $this->appointments->all()->isEmpty()
            && $this->serviceOrders->all()->isEmpty();
    }

    /**
     * Cartões de resumo; cada um leva à área correspondente.
     *
     * @return list<array{key: string, icon: string, value: string, label: string, note: ?string, route: string}>
     */
    public function stats(): array
    {
        $conversationsToday = $this->latestConversations()
            ->filter(fn (array $conversation): bool => $this->conversations->lastMessage($conversation)['sent_at']->isToday());
        $unreadConversations = $this->latestConversations()->filter(fn (array $conversation): bool => $conversation['unread'] > 0)->count();

        return [
            [
                'key' => 'conversas',
                'icon' => 'chat',
                'value' => (string) $conversationsToday->count(),
                'label' => trans_choice('Conversa hoje|Conversas hoje', $conversationsToday->count()),
                'note' => $unreadConversations > 0 ? trans_choice('+:count nova|+:count novas', $unreadConversations) : null,
                'route' => 'mensagens.index',
            ],
            [
                'key' => 'orcamentos',
                'icon' => 'document',
                'value' => (string) $this->quotes->open()->count(),
                'label' => __('Orçamentos em aberto'),
                'note' => null,
                'route' => 'orcamentos.index',
            ],
            [
                'key' => 'agenda',
                'icon' => 'calendar',
                'value' => (string) $this->appointments->today()->count(),
                'label' => __('Serviços na agenda hoje'),
                'note' => null,
                'route' => 'agenda.index',
            ],
            [
                'key' => 'entrou',
                'icon' => 'banknotes',
                'value' => Formatter::money($this->payments->totalInMonth(now())),
                'label' => __('Entrou este mês'),
                'note' => null,
                'route' => 'financeiro.index',
            ],
        ];
    }

    /**
     * Quanto os clientes ainda devem de serviços já concluídos (de qualquer mês).
     */
    public function outstandingTotal(): float
    {
        return round((float) $this->payments->outstanding($this->serviceOrders->withStatus('Concluído'))->sum('remaining'), 2);
    }

    /**
     * Conversas em que o assistente tem uma sugestão de resposta pendente (ver ConversationInbox::pendingSuggestion()).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function assistantSuggestions(): Collection
    {
        return $this->latestConversations()
            ->filter(fn (array $conversation): bool => $this->conversations->pendingSuggestion($conversation) !== null)
            ->values();
    }

    /**
     * Itens que precisam de uma ação do prestador, dos mais importantes para os menos, sem os já marcados como vistos.
     *
     * @return list<array{key: string, icon: string, tone: string, title: string, description: string, action: string, url: string}>
     */
    public function attentionItems(): array
    {
        $items = [];

        foreach ($this->latestConversations() as $conversation) {
            $lastMessage = $this->conversations->lastMessage($conversation);

            if ($conversation['needs_human']) {
                $items[] = [
                    'key' => 'conversa-'.$conversation['id'],
                    'icon' => 'alert',
                    'tone' => 'warning',
                    'title' => __(':name precisa de você', ['name' => $conversation['contact_name']]),
                    'description' => __('O assistente não sabe responder: “:message”', ['message' => $lastMessage['body']]),
                    'action' => __('Responder'),
                    'url' => route('mensagens.show', $conversation['id']),
                ];
            } elseif ($conversation['is_new_contact']) {
                $items[] = [
                    'key' => 'contato-'.$conversation['id'],
                    'icon' => 'user',
                    'tone' => 'info',
                    'title' => __('Novo contato: :name', ['name' => $conversation['contact_name']]),
                    'description' => '“'.$lastMessage['body'].'”',
                    'action' => __('Ver conversa'),
                    'url' => route('mensagens.show', $conversation['id']),
                ];
            }
        }

        foreach ($this->quotes->all()->filter(fn (array $quote): bool => QuoteRepository::awaitsReview($quote)) as $quote) {
            $approved = $quote['status'] === 'Aprovado';

            $items[] = [
                'key' => 'orcamento-ia-'.$quote['id'].'-'.$quote['answered_at']->getTimestamp(),
                'icon' => 'sparkles',
                'tone' => $approved ? 'success' : 'danger',
                'title' => __($approved ? ':name aprovou o orçamento' : ':name recusou o orçamento', ['name' => $quote['client_name']]),
                'description' => __('Marcado pelo assistente').' · '.Formatter::money($this->quotes->total($quote)).(empty($quote['assistant_evidence']) ? '' : ' · “'.$quote['assistant_evidence'].'”'),
                'action' => __('Conferir'),
                'url' => route('orcamentos.show', $quote['id']),
            ];
        }

        foreach ($this->appointments->awaitingReview() as $appointment) {
            $items[] = [
                'key' => 'agenda-ia-'.$appointment['id'].'-'.$appointment['assistant_acted_at']?->getTimestamp(),
                'icon' => 'sparkles',
                'tone' => $appointment['assistant_action'] === AppointmentRepository::ASSISTANT_CANCELLED ? 'danger' : 'info',
                'title' => match ($appointment['assistant_action']) {
                    AppointmentRepository::ASSISTANT_RESCHEDULED => __('O assistente remarcou :name', ['name' => $appointment['client_name']]),
                    AppointmentRepository::ASSISTANT_CANCELLED => __(':name desmarcou o horário', ['name' => $appointment['client_name']]),
                    default => __('O assistente marcou :name', ['name' => $appointment['client_name']]),
                },
                'description' => $appointment['service'].' · '.Formatter::dayAndTime($appointment['starts_at'])
                    .(empty($appointment['assistant_evidence']) ? '' : ' · “'.$appointment['assistant_evidence'].'”'),
                'action' => __('Conferir'),
                'url' => route('agenda.show', $appointment['id']),
            ];
        }

        foreach ($this->quotes->open() as $quote) {
            $total = Formatter::money($this->quotes->total($quote));

            if ($quote['status'] === 'Aguardando resposta' && $quote['sent_at']->diffInDays(now()) >= self::QUOTE_FOLLOW_UP_DAYS) {
                $days = (int) $quote['sent_at']->copy()->startOfDay()->diffInDays(now()->startOfDay());

                $items[] = [
                    'key' => 'orcamento-'.$quote['id'],
                    'icon' => 'document',
                    'tone' => 'warning',
                    'title' => __('Orçamento sem resposta'),
                    'description' => $quote['client_name'].' · '.$total.' · '.trans_choice('enviado há :count dia|enviado há :count dias', $days),
                    'action' => __('Lembrar cliente'),
                    'url' => route('orcamentos.show', $quote['id']),
                ];
            } elseif ($quote['status'] === 'Rascunho') {
                $items[] = [
                    'key' => 'orcamento-'.$quote['id'],
                    'icon' => 'pencil',
                    'tone' => 'neutral',
                    'title' => __('Orçamento em rascunho'),
                    'description' => $quote['client_name'].' · '.$total.' · '.__('ainda não enviado'),
                    'action' => __('Revisar e enviar'),
                    'url' => route('orcamentos.show', $quote['id']),
                ];
            }
        }

        foreach ($this->serviceOrders->withStatus('Aguardando execução') as $order) {
            $items[] = [
                'key' => 'ordem-'.$order['id'],
                'icon' => 'clipboard-check',
                'tone' => 'neutral',
                'title' => __('Serviço aprovado sem data'),
                'description' => $order['client_name'].' · '.$order['service'],
                'action' => __('Agendar'),
                'url' => route('agenda.create', ['ordem' => $order['id']]),
            ];
        }

        $dismissed = $this->dismissed();

        return array_values(array_filter($items, fn (array $item): bool => ! in_array($item['key'], $dismissed, true)));
    }

    /**
     * Ordens de serviço em andamento agora.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function servicesInProgress(): Collection
    {
        return $this->serviceOrders->withStatus('Em andamento');
    }

    /**
     * Próximos compromissos, a partir de hoje.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function upcomingAppointments(int $limit = 4): Collection
    {
        return $this->appointments->upcoming($limit);
    }

    /**
     * Marca um item de atenção como visto.
     */
    public function dismiss(string $key): void
    {
        $this->saveDismissed(array_values(array_unique([...$this->dismissed(), $key])));
    }

    /**
     * Volta a mostrar os itens marcados como vistos.
     */
    public function restoreDismissed(): void
    {
        $this->saveDismissed([]);
    }

    /**
     * Conversas ordenadas pela mensagem mais recente.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function latestConversations(): Collection
    {
        return $this->latestConversations ??= $this->conversations->all()
            ->sortByDesc(fn (array $conversation): int => $this->conversations->lastMessage($conversation)['sent_at']->getTimestamp())
            ->values();
    }

    /**
     * @return list<string>
     */
    private function dismissed(): array
    {
        $organization = $this->organization->get();

        if ($organization !== null) {
            return $organization->dismissed_alerts ?? [];
        }

        return $this->store->value(self::STORE_KEY)['dismissed'] ?? [];
    }

    /**
     * @param  list<string>  $keys
     */
    private function saveDismissed(array $keys): void
    {
        $organization = $this->organization->get();

        if ($organization !== null) {
            $organization->update(['dismissed_alerts' => $keys === [] ? null : $keys]);

            return;
        }

        if ($keys === []) {
            $this->store->reset(self::STORE_KEY);

            return;
        }

        $this->store->putValue(self::STORE_KEY, ['dismissed' => $keys]);
    }
}
