<?php

namespace App\Support\Demo;

use App\Enums\TriageDecision;
use App\Enums\TriageStatus;
use App\Support\ConversationInbox;
use App\Support\Formatter;
use App\Support\Triage\TriageCard;
use App\Support\Triage\TriageTemplates;
use Carbon\CarbonInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;

/**
 * Conversas fictícias do WhatsApp.
 *
 * Registro: id, client_id (nulo para contato novo ainda não cadastrado), contact_name, phone, topic ("cliente" | "orcamento"),
 * is_new_contact, needs_human, human_reason (por que precisa de atendimento humano), unread,
 * suggestion ({body, reason} — sugestão de resposta do assistente, nunca enviada sem ação do prestador),
 * triage (ficha de triagem, opcional — ver ConversationInbox) e
 * messages (lista de {from: "client"|"business"|"assistant", body, sent_at, via_assistant?, failed?}).
 */
class ConversationRepository extends DemoRepository implements ConversationInbox
{
    public function isLive(): bool
    {
        return false;
    }

    /**
     * Na demonstração as sugestões só saem com ação do prestador.
     */
    public function autoReplyEnabled(): bool
    {
        return false;
    }

    public function setAutoReply(bool $enabled): void {}

    public function connectedNumber(): ?string
    {
        return null;
    }

    protected function collection(): string
    {
        return 'conversations';
    }

    /**
     * Conversas ordenadas pela mensagem mais recente.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function latest(): Collection
    {
        return $this->all()
            ->sortByDesc(fn (array $conversation): int => $this->lastMessage($conversation)['sent_at']->getTimestamp())
            ->values();
    }

    /**
     * @param  array<string, mixed>  $conversation
     * @return array{from: string, body: string, sent_at: CarbonInterface}
     */
    public function lastMessage(array $conversation): array
    {
        return $conversation['messages'][array_key_last($conversation['messages'])];
    }

    /**
     * Total de mensagens não lidas.
     */
    public function unreadTotal(): int
    {
        return (int) $this->all()->sum('unread');
    }

    /**
     * Conversas do filtro escolhido que combinam com a busca (nome, telefone ou texto das mensagens).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function search(string $filter = 'todas', string $term = ''): Collection
    {
        $term = mb_strtolower(trim($term));
        $digits = preg_replace('/\D/', '', $term);

        return $this->latest()
            ->filter(fn (array $conversation): bool => $this->matchesFilter($conversation, $filter))
            ->filter(function (array $conversation) use ($term, $digits): bool {
                if ($term === '') {
                    return true;
                }

                if (str_contains(mb_strtolower($conversation['contact_name']), $term)) {
                    return true;
                }

                if ($digits !== '' && strlen($digits) >= 3 && str_contains(preg_replace('/\D/', '', $conversation['phone']), $digits)) {
                    return true;
                }

                return collect($conversation['messages'])
                    ->contains(fn (array $message): bool => str_contains(mb_strtolower($message['body']), $term));
            })
            ->values();
    }

    /**
     * Quantidade de conversas em cada filtro.
     *
     * @return array<string, int>
     */
    public function filterCounts(): array
    {
        $conversations = $this->all();

        return collect(self::FILTERS)
            ->map(fn (string $label, string $filter): int => $conversations->filter(fn (array $conversation): bool => $this->matchesFilter($conversation, $filter))->count())
            ->all();
    }

    /**
     * Sugestão de resposta do assistente ainda pendente: existe, não foi descartada, o cliente escreveu por último
     * e a conversa não depende de atendimento humano. O assistente nunca envia a sugestão sozinho.
     *
     * @param  array<string, mixed>  $conversation
     * @return array{body: string, reason: string}|null
     */
    public function pendingSuggestion(array $conversation): ?array
    {
        if (empty($conversation['suggestion']) || $conversation['needs_human']) {
            return null;
        }

        return $this->lastMessage($conversation)['from'] === 'client' ? $conversation['suggestion'] : null;
    }

    /**
     * Marca as mensagens da conversa como lidas.
     */
    public function markAsRead(int $id): void
    {
        $conversation = $this->findOrFail($id);

        if ($conversation['unread'] > 0) {
            $this->save(['id' => $id, 'unread' => 0]);
        }
    }

    /**
     * Envia (simulação) uma mensagem do prestador. Responder encerra o alerta de atendimento humano.
     *
     * @return array<string, mixed>
     */
    public function send(int $id, string $body, bool $fromSuggestion = false, bool $failed = false): array
    {
        $conversation = $this->findOrFail($id);

        $conversation['messages'][] = [
            'from' => 'business',
            'body' => trim($body),
            'sent_at' => now(),
            'via_assistant' => $fromSuggestion,
            'failed' => $failed,
        ];

        return $this->save([
            'id' => $id,
            'messages' => $conversation['messages'],
            'unread' => 0,
            'needs_human' => $failed ? $conversation['needs_human'] : false,
            'human_reason' => $failed ? $conversation['human_reason'] : null,
        ]);
    }

    /**
     * Envia (simulação) um arquivo: só registra o nome, o arquivo não é guardado.
     *
     * @return array<string, mixed>
     */
    public function sendFile(int $id, UploadedFile $file, string $caption = ''): array
    {
        $body = '📎 '.$file->getClientOriginalName();

        return $this->send($id, trim($caption) !== '' ? $body."\n".trim($caption) : $body);
    }

    /**
     * Tenta de novo o envio de uma mensagem que falhou.
     */
    public function retry(int $id, int $messageIndex): void
    {
        $conversation = $this->findOrFail($id);

        if (empty($conversation['messages'][$messageIndex]['failed'])) {
            return;
        }

        $conversation['messages'][$messageIndex]['failed'] = false;
        $conversation['messages'][$messageIndex]['sent_at'] = now();

        $this->save(['id' => $id, 'messages' => $conversation['messages'], 'needs_human' => false, 'human_reason' => null]);
    }

    /**
     * Descarta a sugestão de resposta do assistente.
     */
    public function dismissSuggestion(int $id): void
    {
        $this->findOrFail($id);
        $this->save(['id' => $id, 'suggestion' => null]);
    }

    /**
     * Encerra o alerta de atendimento humano sem responder pelo aplicativo.
     */
    public function resolveHumanAttention(int $id): void
    {
        $this->findOrFail($id);
        $this->save(['id' => $id, 'needs_human' => false, 'human_reason' => null]);
    }

    /**
     * Confirma um contato novo como cliente.
     */
    public function confirmContact(int $id): void
    {
        $this->findOrFail($id);
        $this->save(['id' => $id, 'is_new_contact' => false]);
    }

    /**
     * Guarda a decisão do prestador sobre a ficha; "Vou atender" salva o contato nos clientes com o nome da ficha.
     */
    public function decideTriage(int $id, ?string $decision): void
    {
        $conversation = $this->findOrFail($id);
        $triage = $conversation['triage'] ?? null;

        if ($triage === null) {
            return;
        }

        $decision = $decision !== null ? TriageDecision::from($decision)->value : null;
        $changes = ['id' => $id, 'triage' => array_merge($triage, ['decision' => $decision])];

        if ($decision === TriageDecision::Accepted->value && $conversation['is_new_contact']) {
            $changes['is_new_contact'] = false;
            $changes['contact_name'] = TriageCard::clientName($triage) ?? $conversation['contact_name'];
        }

        $this->save($changes);
    }

    /**
     * Ficha de triagem fictícia, com as perguntas do roteiro de demonstração (instalação de ar-condicionado).
     *
     * @param  array<string, string>  $answers  chave do campo => resposta
     * @return array<string, mixed>
     */
    private function demoTriage(array $answers, string $status, string $summary): array
    {
        $template = TriageTemplates::find('ar-condicionado');

        return [
            'script_name' => $template['name'],
            'fields' => $template['fields'],
            'answers' => array_map(fn (string $value): array => ['value' => $value, 'valid' => true], $answers),
            'status' => $status,
            'summary' => $summary,
            'decision' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $conversation
     */
    private function matchesFilter(array $conversation, string $filter): bool
    {
        return match ($filter) {
            'clientes' => $conversation['topic'] === 'cliente' && ! $conversation['is_new_contact'],
            'orcamentos' => $conversation['topic'] === 'orcamento',
            'novos' => $conversation['is_new_contact'],
            'fichas' => TriageCard::awaitsDecision($conversation['triage'] ?? null),
            default => true,
        };
    }

    protected function seed(): array
    {
        $today = now()->startOfDay();
        $yesterday = $today->copy()->subDay();

        return [
            [
                'id' => 1,
                'client_id' => 1,
                'contact_name' => 'Carlos Souza',
                'phone' => '(19) 99812-3344',
                'topic' => 'orcamento',
                'is_new_contact' => false,
                'needs_human' => false,
                'unread' => 1,
                'messages' => [
                    ['from' => 'client', 'body' => 'Bom dia! Vocês fazem a instalação de ar-condicionado split de 12.000 BTUs?', 'sent_at' => $today->copy()->setTime(9, 20)],
                    ['from' => 'assistant', 'body' => 'Bom dia, Carlos! Fazemos sim. A instalação começa em '.Formatter::money(450).' e leva cerca de 2 horas. Posso montar um orçamento?', 'sent_at' => $today->copy()->setTime(9, 22)],
                    ['from' => 'client', 'body' => 'Vocês fazem a instalação ainda esta semana? Precisaria do suporte também.', 'sent_at' => $today->copy()->setTime(9, 24)],
                ],
                'human_reason' => null,
                'suggestion' => [
                    'body' => 'Fazemos sim, Carlos! O suporte metálico sai por '.Formatter::money(80).', então fica '.Formatter::money(530).' com a instalação. Vou conferir a agenda desta semana e já te passo os horários livres. Posso montar o orçamento?',
                    'reason' => 'Preços cadastrados: instalação a partir de '.Formatter::money(450).' e suporte metálico '.Formatter::money(80).'. O horário não foi confirmado: a agenda depende de você.',
                ],
                'triage' => $this->demoTriage(
                    [
                        'nome' => 'Carlos Souza',
                        'endereco_com_bairro' => 'Rua das Palmeiras, 120 – Taquaral, Campinas',
                        'potencia_do_aparelho_btus' => '12.000',
                        'andar_do_imovel' => '3',
                        'ja_tem_ponto_eletrico' => 'Sim',
                    ],
                    TriageStatus::Ready->value,
                    'Split de 12.000 BTUs no Taquaral, em Campinas, com ponto elétrico pronto. Dentro da região e da potência que você atende.',
                ),
            ],
            [
                'id' => 2,
                'client_id' => 2,
                'contact_name' => 'Fernanda Lima',
                'phone' => '(19) 99734-5566',
                'topic' => 'orcamento',
                'is_new_contact' => false,
                'needs_human' => false,
                'unread' => 2,
                'messages' => [
                    ['from' => 'client', 'body' => 'Oi, Maycon! Tudo bem?', 'sent_at' => $today->copy()->setTime(8, 45)],
                    ['from' => 'client', 'body' => 'Qual o valor da limpeza? São dois aparelhos.', 'sent_at' => $today->copy()->setTime(8, 47)],
                ],
                'human_reason' => null,
                'suggestion' => [
                    'body' => 'Oi, Fernanda! Tudo bem, sim. O valor da limpeza depende do modelo e de como os aparelhos estão instalados, então passo o preço depois de uma avaliação rápida. Quer que eu marque uma visita?',
                    'reason' => 'A limpeza está cadastrada como "sob avaliação": o assistente não informa preço sem ver o serviço.',
                ],
            ],
            [
                'id' => 3,
                'client_id' => 6,
                'contact_name' => 'Patrícia Rocha',
                'phone' => '(19) 99356-4477',
                'topic' => 'cliente',
                'is_new_contact' => true,
                'needs_human' => false,
                'unread' => 1,
                'messages' => [
                    ['from' => 'client', 'body' => 'Olá, peguei seu contato com uma vizinha. Vocês atendem no Cambuí?', 'sent_at' => $today->copy()->setTime(7, 58)],
                ],
                'human_reason' => null,
                'suggestion' => [
                    'body' => 'Olá, Patrícia! Que bom que a sua vizinha indicou. Atendemos em Campinas, inclusive no Cambuí. Qual serviço você precisa?',
                    'reason' => 'Região de atendimento cadastrada: Campinas e cidades vizinhas.',
                ],
                'triage' => $this->demoTriage(
                    ['endereco_com_bairro' => 'Cambuí, Campinas'],
                    TriageStatus::Collecting->value,
                    'Mora no Cambuí, em Campinas. Ainda falta saber o nome, a potência do aparelho e se tem ponto elétrico.',
                ),
            ],
            [
                'id' => 4,
                'client_id' => 3,
                'contact_name' => 'Roberto Alves',
                'phone' => '(19) 99621-7788',
                'topic' => 'cliente',
                'is_new_contact' => false,
                'needs_human' => false,
                'unread' => 0,
                'messages' => [
                    ['from' => 'business', 'body' => 'Roberto, a manutenção preventiva está confirmada.', 'sent_at' => $yesterday->copy()->setTime(17, 2)],
                    ['from' => 'client', 'body' => 'Pode agendar para sexta?', 'sent_at' => $yesterday->copy()->setTime(17, 10)],
                ],
                'human_reason' => null,
                'suggestion' => null,
            ],
            [
                'id' => 5,
                'client_id' => 4,
                'contact_name' => 'Juliana Mendes',
                'phone' => '(19) 99545-9900',
                'topic' => 'orcamento',
                'is_new_contact' => false,
                'needs_human' => true,
                'unread' => 0,
                'messages' => [
                    ['from' => 'client', 'body' => 'Recebi o orçamento, obrigada.', 'sent_at' => $yesterday->copy()->setTime(14, 30)],
                    ['from' => 'client', 'body' => 'Tem garantia do serviço?', 'sent_at' => $yesterday->copy()->setTime(14, 32)],
                ],
                'human_reason' => 'A garantia do serviço ainda não foi informada. O assistente não responde sobre garantia sem essa informação.',
                'suggestion' => null,
            ],
            [
                'id' => 6,
                'client_id' => 5,
                'contact_name' => 'Marcos Silva',
                'phone' => '(19) 99487-1122',
                'topic' => 'cliente',
                'is_new_contact' => false,
                'needs_human' => false,
                'unread' => 0,
                'messages' => [
                    ['from' => 'business', 'body' => 'Serviço concluído, Marcos. Qualquer coisa é só chamar.', 'sent_at' => $today->copy()->subDays(5)->setTime(11, 0)],
                    ['from' => 'client', 'body' => 'Obrigado pelo atendimento!', 'sent_at' => $today->copy()->subDays(5)->setTime(11, 5)],
                ],
                'human_reason' => null,
                'suggestion' => null,
            ],
        ];
    }
}
