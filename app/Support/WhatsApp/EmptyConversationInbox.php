<?php

namespace App\Support\WhatsApp;

use App\Support\ConversationInbox;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Caixa de entrada de uma organização real que ainda não conectou o número do WhatsApp: nenhuma conversa.
 *
 * Nunca mostra as conversas da demonstração a quem tem conta de verdade; a tela Mensagens convida a conectar o WhatsApp.
 */
class EmptyConversationInbox implements ConversationInbox
{
    public function isLive(): bool
    {
        return false;
    }

    public function connectedNumber(): ?string
    {
        return null;
    }

    public function all(): Collection
    {
        return collect();
    }

    public function find(int $id): ?array
    {
        return null;
    }

    public function findOrFail(int $id): array
    {
        throw new NotFoundHttpException;
    }

    public function search(string $filter = 'todas', string $term = ''): Collection
    {
        return collect();
    }

    public function filterCounts(): array
    {
        return array_map(fn (): int => 0, self::FILTERS);
    }

    public function lastMessage(array $conversation): array
    {
        return end($conversation['messages']) ?: [];
    }

    public function unreadTotal(): int
    {
        return 0;
    }

    public function pendingSuggestion(array $conversation): ?array
    {
        return null;
    }

    public function markAsRead(int $id): void
    {
        throw new NotFoundHttpException;
    }

    public function send(int $id, string $body, bool $fromSuggestion = false, bool $failed = false): array
    {
        throw new NotFoundHttpException;
    }

    public function sendFile(int $id, UploadedFile $file, string $caption = ''): array
    {
        throw new NotFoundHttpException;
    }

    public function retry(int $id, int $messageIndex): void
    {
        throw new NotFoundHttpException;
    }

    public function dismissSuggestion(int $id): void
    {
        throw new NotFoundHttpException;
    }

    public function resolveHumanAttention(int $id): void
    {
        throw new NotFoundHttpException;
    }

    public function confirmContact(int $id): void
    {
        throw new NotFoundHttpException;
    }

    public function decideTriage(int $id, ?string $decision): void
    {
        throw new NotFoundHttpException;
    }

    public function autoReplyEnabled(): bool
    {
        return false;
    }

    public function setAutoReply(bool $enabled): void {}
}
