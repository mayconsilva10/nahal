<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;

/**
 * Caixa de entrada da tela Mensagens. Implementada pela demonstração (sessão) e pelas conversas reais do WhatsApp.
 *
 * Conversa (array): id, client_id, contact_name, phone, topic, is_new_contact, needs_human, human_reason, unread,
 * suggestion, triage (ficha de triagem: {script_name, fields, answers, status, summary, decision} ou nulo — ver TriageCard)
 * e messages ({from, body, sent_at, via_assistant?, failed?, status?, media?}). As conversas reais também trazem
 * window_open e window_closes_at (janela de 24 h da Meta).
 */
interface ConversationInbox
{
    /**
     * Filtros da caixa de entrada.
     */
    public const FILTERS = [
        'todas' => 'Todas',
        'clientes' => 'Clientes',
        'orcamentos' => 'Orçamentos',
        'novos' => 'Novos',
        'fichas' => 'Fichas prontas',
    ];

    /**
     * Conversas reais de um número conectado (true) ou dados de demonstração (false).
     */
    public function isLive(): bool;

    /**
     * Número do WhatsApp conectado, quando houver.
     */
    public function connectedNumber(): ?string;

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function all(): Collection;

    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id): ?array;

    /**
     * @return array<string, mixed>
     */
    public function findOrFail(int $id): array;

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function search(string $filter = 'todas', string $term = ''): Collection;

    /**
     * @return array<string, int>
     */
    public function filterCounts(): array;

    /**
     * @param  array<string, mixed>  $conversation
     * @return array<string, mixed>
     */
    public function lastMessage(array $conversation): array;

    public function unreadTotal(): int;

    /**
     * @param  array<string, mixed>  $conversation
     * @return array{body: string, reason: string}|null
     */
    public function pendingSuggestion(array $conversation): ?array;

    public function markAsRead(int $id): void;

    /**
     * Envia uma mensagem do prestador. $failed só é usado pela simulação de falha da demonstração.
     *
     * @return array<string, mixed>
     */
    public function send(int $id, string $body, bool $fromSuggestion = false, bool $failed = false): array;

    /**
     * Envia um arquivo do prestador (foto, vídeo, áudio ou documento), com legenda opcional.
     *
     * @return array<string, mixed>
     */
    public function sendFile(int $id, UploadedFile $file, string $caption = ''): array;

    public function retry(int $id, int $messageIndex): void;

    public function dismissSuggestion(int $id): void;

    public function resolveHumanAttention(int $id): void;

    public function confirmContact(int $id): void;

    /**
     * Decisão do prestador sobre a ficha de triagem (TriageDecision) ou nulo para desfazer.
     * "Vou atender" também salva o contato nos clientes, com o nome informado na ficha.
     */
    public function decideTriage(int $id, ?string $decision): void;

    /**
     * Resposta automática (Modo Copiloto): o assistente responde sozinho o que sabe. Só existe nas conversas reais.
     */
    public function autoReplyEnabled(): bool;

    public function setAutoReply(bool $enabled): void;
}
