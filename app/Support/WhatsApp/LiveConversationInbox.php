<?php

namespace App\Support\WhatsApp;

use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Enums\TriageDecision;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsAppAccount;
use App\Support\Clients\ClientDetailsRecorder;
use App\Support\ConversationInbox;
use App\Support\Triage\TriageCard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Conversas reais do WhatsApp da organização dona do número conectado, no formato usado pela tela Mensagens.
 *
 * Ainda não há login real ligado a uma organização: usa a organização do primeiro número conectado.
 * Sugestões, respostas automáticas (quando a organização liga a resposta automática) e pedidos de atendimento
 * humano vêm do ConversationAssistant.
 */
class LiveConversationInbox implements ConversationInbox
{
    /**
     * Rótulos das mensagens sem texto (mídia, localização...).
     */
    private const TYPE_LABELS = [
        'image' => '📷 Foto',
        'video' => '🎬 Vídeo',
        'audio' => '🎤 Áudio',
        'voice' => '🎤 Áudio',
        'document' => '📄 Documento',
        'sticker' => 'Figurinha',
        'location' => '📍 Localização',
        'contacts' => '👤 Contato',
        'reaction' => 'Reação',
    ];

    public function __construct(
        private WhatsAppAccount $account,
        private MessageSender $sender,
    ) {}

    public function isLive(): bool
    {
        return true;
    }

    public function autoReplyEnabled(): bool
    {
        return (bool) $this->account->organization?->auto_reply;
    }

    public function setAutoReply(bool $enabled): void
    {
        $this->account->organization?->update(['auto_reply' => $enabled]);
    }

    public function connectedNumber(): ?string
    {
        return $this->account->display_phone_number ?? $this->account->phone_number_id;
    }

    public function all(): Collection
    {
        return $this->query()
            ->get()
            ->map(fn (Conversation $conversation): array => $this->toArray($conversation))
            ->sortByDesc(fn (array $conversation): int => $this->lastMessage($conversation)['sent_at']->getTimestamp())
            ->values();
    }

    public function find(int $id): ?array
    {
        $conversation = $this->query()->find($id);

        return $conversation === null ? null : $this->toArray($conversation);
    }

    public function findOrFail(int $id): array
    {
        return $this->find($id) ?? throw new NotFoundHttpException;
    }

    public function search(string $filter = 'todas', string $term = ''): Collection
    {
        $term = mb_strtolower(trim($term));
        $digits = (string) preg_replace('/\D/', '', $term);

        return $this->all()
            ->filter(fn (array $conversation): bool => match ($filter) {
                'novos' => $conversation['is_new_contact'],
                'clientes' => ! $conversation['is_new_contact'],
                'orcamentos' => false,
                'fichas' => TriageCard::awaitsDecision($conversation['triage']),
                default => true,
            })
            ->filter(function (array $conversation) use ($term, $digits): bool {
                if ($term === '' || str_contains(mb_strtolower($conversation['contact_name']), $term)) {
                    return true;
                }

                if (strlen($digits) >= 3 && str_contains($conversation['wa_id'], $digits)) {
                    return true;
                }

                return collect($conversation['messages'])
                    ->contains(fn (array $message): bool => str_contains(mb_strtolower($message['body']), $term));
            })
            ->values();
    }

    public function filterCounts(): array
    {
        return collect(self::FILTERS)
            ->map(fn (string $label, string $filter): int => $this->search($filter)->count())
            ->all();
    }

    public function lastMessage(array $conversation): array
    {
        return $conversation['messages'][array_key_last($conversation['messages'])];
    }

    public function unreadTotal(): int
    {
        return (int) $this->conversations()->sum('unread_count');
    }

    public function pendingSuggestion(array $conversation): ?array
    {
        if ($conversation['suggestion'] === null || $conversation['needs_human'] || ! $conversation['window_open']) {
            return null;
        }

        return $this->lastMessage($conversation)['from'] === 'client' ? $conversation['suggestion'] : null;
    }

    public function markAsRead(int $id): void
    {
        $this->conversations()->whereKey($id)->where('unread_count', '>', 0)->update(['unread_count' => 0]);
    }

    /**
     * @throws ServiceWindowClosed
     */
    public function send(int $id, string $body, bool $fromSuggestion = false, bool $failed = false): array
    {
        $conversation = $this->conversations()->findOrFail($id);

        $message = $this->sender->sendText($conversation, trim($body));
        $conversation->update(['unread_count' => 0]);

        if ($message->status !== MessageStatus::Failed) {
            $conversation->clearAssistant();
        }

        return $this->findOrFail($id);
    }

    /**
     * Envia o arquivo; como áudio não tem legenda no WhatsApp, o texto vai logo depois, numa mensagem própria.
     *
     * @throws ServiceWindowClosed
     */
    public function sendFile(int $id, UploadedFile $file, string $caption = ''): array
    {
        $conversation = $this->conversations()->findOrFail($id);
        $caption = trim($caption);

        $message = $this->sender->sendFile($conversation, $file, $caption);

        if ($message->type === 'audio' && $caption !== '' && $message->status !== MessageStatus::Failed) {
            $message = $this->sender->sendText($conversation, $caption);
        }

        $conversation->update(['unread_count' => 0]);

        if ($message->status !== MessageStatus::Failed) {
            $conversation->clearAssistant();
        }

        return $this->findOrFail($id);
    }

    /**
     * @throws ServiceWindowClosed
     */
    public function retry(int $id, int $messageIndex): void
    {
        $message = $this->conversations()->findOrFail($id)->messages()
            ->orderBy('sent_at')->orderBy('id')
            ->skip($messageIndex)->first();

        if ($message !== null) {
            $this->sender->retry($message);
        }
    }

    public function dismissSuggestion(int $id): void
    {
        $this->conversations()->whereKey($id)->update(['suggestion_body' => null, 'suggestion_reason' => null]);
    }

    public function resolveHumanAttention(int $id): void
    {
        $this->conversations()->whereKey($id)->update(['needs_human' => false, 'human_reason' => null]);
    }

    /**
     * Confirma o contato: passa a usar como nome cadastrado o nome que o cliente disse na conversa
     * (mostrado no botão) ou, sem ele, o nome do perfil do WhatsApp.
     */
    public function confirmContact(int $id): void
    {
        $contact = $this->conversations()->findOrFail($id)->contact;
        $suggestedName = ClientDetailsRecorder::pendingName($contact);

        $contact->update([
            'name' => $suggestedName ?? $contact->displayName(),
            'assistant_suggestions' => collect($contact->assistant_suggestions ?? [])->reject(fn (array $item): bool => $item['type'] === 'name')->values()->all() ?: null,
        ]);
    }

    public function decideTriage(int $id, ?string $decision): void
    {
        $conversation = $this->conversations()->with(['contact', 'triage'])->findOrFail($id);
        $triage = $conversation->triage;

        if ($triage === null) {
            return;
        }

        $decision = $decision !== null ? TriageDecision::from($decision) : null;
        $triage->update(['decision' => $decision, 'decided_at' => $decision !== null ? now() : null]);

        if ($decision === TriageDecision::Accepted && $conversation->contact->name === null) {
            $conversation->contact->update(['name' => TriageCard::clientName($triage->toInboxArray()) ?? $conversation->contact->displayName()]);
        }
    }

    /**
     * Conversas da organização do número conectado.
     *
     * @return Builder<Conversation>
     */
    private function conversations(): Builder
    {
        return Conversation::query()->where('organization_id', $this->account->organization_id);
    }

    /**
     * @return Builder<Conversation>
     */
    private function query(): Builder
    {
        return $this->conversations()
            ->whereHas('messages')
            ->with(['contact', 'triage', 'messages' => fn (HasMany $query): HasMany => $query->orderBy('sent_at')->orderBy('id')]);
    }

    /**
     * @return array<string, mixed>
     */
    private function toArray(Conversation $conversation): array
    {
        $contact = $conversation->contact;
        $windowOpen = $conversation->isServiceWindowOpen();

        return [
            'id' => $conversation->id,
            'client_id' => $contact->name !== null ? $contact->id : null,
            'contact_name' => $contact->displayName(),
            'phone' => $contact->formattedPhone(),
            'wa_id' => $contact->wa_id,
            'topic' => 'cliente',
            'is_new_contact' => $contact->name === null,
            'suggested_name' => $contact->name === null ? ClientDetailsRecorder::pendingName($contact) : null,
            'needs_human' => $conversation->needs_human,
            'human_reason' => $conversation->human_reason,
            'unread' => $conversation->unread_count,
            'suggestion' => $conversation->suggestion_body !== null
                ? ['body' => $conversation->suggestion_body, 'reason' => (string) $conversation->suggestion_reason]
                : null,
            'triage' => $conversation->triage?->toInboxArray(),
            'window_open' => $windowOpen,
            'window_closes_at' => $windowOpen ? $conversation->last_inbound_at->copy()->addHours(Conversation::SERVICE_WINDOW_HOURS) : null,
            'messages' => $conversation->messages->map(fn (Message $message): array => [
                'from' => match (true) {
                    $message->direction === MessageDirection::Inbound => 'client',
                    $message->sent_by_assistant => 'assistant',
                    default => 'business',
                },
                'body' => $this->bodyOf($message),
                'media_note' => filled($message->media_text)
                    ? ['label' => in_array($message->type, ['audio', 'voice'], true) ? __('Transcrição') : __('Resumo do assistente'), 'text' => $message->media_text]
                    : null,
                'media' => $this->mediaOf($message),
                'sent_at' => $message->sent_at,
                'failed' => $message->status === MessageStatus::Failed,
                'status' => $message->status->value,
            ])->all(),
        ];
    }

    /**
     * Arquivo da mensagem para a tela: tipo (image, video, audio, document ou sticker), endereços e nome.
     *
     * @return array{kind: string, url: string, download_url: string, name: ?string, caption: ?string}|null
     */
    private function mediaOf(Message $message): ?array
    {
        if (! $message->hasMedia()) {
            return null;
        }

        return [
            'kind' => $message->type === 'voice' ? 'audio' : $message->type,
            'url' => route('mensagens.arquivo', $message),
            'download_url' => route('mensagens.arquivo', ['message' => $message, 'baixar' => 1]),
            'name' => $message->mediaFileName(),
            'caption' => filled($message->body) ? $message->body : null,
        ];
    }

    private function bodyOf(Message $message): string
    {
        $label = self::TYPE_LABELS[$message->type] ?? null;

        if ($label === null) {
            return $message->body ?? __('Mensagem não suportada');
        }

        if ($message->type === 'reaction') {
            return __('Reagiu com :emoji', ['emoji' => $message->body ?? '']);
        }

        $label = __($label);

        return $message->body !== null && $message->body !== '' ? "{$label}: {$message->body}" : $label;
    }
}
