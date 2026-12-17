<?php

namespace App\Support\Live;

use App\Enums\MessageStatus;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Organization;
use App\Support\QuoteDeliveryFailed;
use App\Support\QuoteRecipients;
use App\Support\WhatsApp\MessageSender;
use App\Support\WhatsApp\ServiceWindowClosed;
use Illuminate\Database\Eloquent\Builder;

/**
 * Contatos do WhatsApp da organização; o orçamento vai de verdade pela conversa com o cliente.
 */
class LiveQuoteRecipients implements QuoteRecipients
{
    public const WINDOW_CLOSED = 'Faz mais de 24 horas que este cliente não manda mensagem, e o WhatsApp só deixa responder dentro desse prazo. Peça para ele mandar um “oi” e envie de novo.';

    public const NO_CONVERSATION = 'Ainda não há conversa com este cliente no WhatsApp. Ele precisa mandar uma mensagem primeiro.';

    public const REQUEST_FAILED = 'O WhatsApp não aceitou a mensagem agora. Tente de novo em instantes.';

    public function __construct(
        private Organization $organization,
        private MessageSender $sender,
    ) {}

    public function search(string $term, int $limit = 8): array
    {
        $term = trim($term);
        $digits = preg_replace('/\D/', '', $term);

        return $this->organization->contacts()
            ->when($term !== '', fn (Builder $query): Builder => $query->where(function (Builder $query) use ($term, $digits): void {
                $like = '%'.mb_strtolower($term).'%';
                $query->whereRaw('lower(name) like ?', [$like])->orWhereRaw('lower(profile_name) like ?', [$like]);

                if (strlen($digits) >= 3) {
                    $query->orWhere('wa_id', 'like', '%'.$digits.'%');
                }
            }))
            ->orderByDesc(Conversation::query()->select('last_message_at')->whereColumn('contact_id', 'contacts.id')->latest('last_message_at')->limit(1))
            ->orderBy('name')
            ->limit($limit)
            ->get()
            ->map(fn (Contact $contact): array => $this->toRecipient($contact))
            ->all();
    }

    public function hasAny(): bool
    {
        return $this->organization->contacts()->exists();
    }

    public function find(int $clientId): ?array
    {
        $contact = $this->organization->contacts()->find($clientId);

        return $contact === null ? null : $this->toRecipient($contact);
    }

    /**
     * @return array{id: int, name: string, phone: string, details: ?string, interest: ?string, url: ?string}
     */
    private function toRecipient(Contact $contact): array
    {
        return [
            'id' => $contact->id,
            'name' => $contact->displayName(),
            'phone' => $contact->formattedPhone(),
            'details' => collect([$contact->address, $contact->neighborhood])->filter()->implode(' - ') ?: null,
            'interest' => $contact->interest,
            'url' => $contact->name !== null ? route('clientes.show', $contact->id) : null,
        ];
    }

    public function createUrl(): ?string
    {
        return null;
    }

    public function resolveLink(?int $clientId, ?int $conversationId): array
    {
        $conversation = $conversationId ? $this->organization->conversations()->find($conversationId) : null;
        $clientId = $clientId ?: $conversation?->contact_id;

        if ($clientId === null || ! $this->organization->contacts()->whereKey($clientId)->exists()) {
            return ['client_id' => null, 'conversation_id' => null];
        }

        return [
            'client_id' => $clientId,
            'conversation_id' => $conversation?->contact_id === $clientId ? $conversation->id : null,
        ];
    }

    public function conversationFor(int $clientId, ?int $conversationId): ?array
    {
        $conversation = $this->conversation($clientId, $conversationId);

        return $conversation === null ? null : ['id' => $conversation->id];
    }

    public function deliveryProblem(int $clientId, ?int $conversationId): ?string
    {
        $conversation = $this->conversation($clientId, $conversationId);

        return match (true) {
            $conversation === null => __(self::NO_CONVERSATION),
            ! $conversation->isServiceWindowOpen() => __(self::WINDOW_CLOSED),
            default => null,
        };
    }

    public function deliver(int $clientId, ?int $conversationId, string $message): void
    {
        $conversation = $this->conversation($clientId, $conversationId)
            ?? throw new QuoteDeliveryFailed(__(self::NO_CONVERSATION));

        try {
            $sent = $this->sender->sendText($conversation, $message, sentBySystem: true);
        } catch (ServiceWindowClosed) {
            throw new QuoteDeliveryFailed(__(self::WINDOW_CLOSED));
        }

        if ($sent->status === MessageStatus::Failed) {
            throw new QuoteDeliveryFailed(__(self::REQUEST_FAILED));
        }
    }

    public function markAsActiveClient(int $clientId): void
    {
        $contact = $this->organization->contacts()->find($clientId);

        $contact?->update(['name' => $contact->displayName(), 'status' => 'Cliente ativo']);
    }

    /**
     * Conversa ligada ao orçamento (se ainda for do cliente) ou a mais recente com ele.
     */
    private function conversation(int $clientId, ?int $conversationId): ?Conversation
    {
        $conversations = $this->organization->conversations()->where('contact_id', $clientId);

        return ($conversationId ? (clone $conversations)->find($conversationId) : null)
            ?? $conversations->latest('last_message_at')->latest('id')->first();
    }
}
