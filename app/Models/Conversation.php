<?php

namespace App\Models;

use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Conversa entre um número da organização e um contato.
 */
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    /**
     * Duração da janela de atendimento da Meta, contada da última mensagem recebida do cliente.
     */
    public const SERVICE_WINDOW_HOURS = 24;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'whatsapp_account_id',
        'contact_id',
        'last_inbound_at',
        'last_message_at',
        'unread_count',
        'suggestion_body',
        'suggestion_reason',
        'suggestion_message_id',
        'needs_human',
        'human_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_inbound_at' => 'datetime',
            'last_message_at' => 'datetime',
            'unread_count' => 'integer',
            'needs_human' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return BelongsTo<WhatsAppAccount, $this>
     */
    public function whatsappAccount(): BelongsTo
    {
        return $this->belongsTo(WhatsAppAccount::class, 'whatsapp_account_id');
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /**
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * @return HasOne<ConversationTriage, $this>
     */
    public function triage(): HasOne
    {
        return $this->hasOne(ConversationTriage::class);
    }

    /**
     * Limpa a sugestão e o pedido de atendimento humano (depois de responder ou de o prestador resolver).
     */
    public function clearAssistant(): void
    {
        $this->update([
            'suggestion_body' => null,
            'suggestion_reason' => null,
            'suggestion_message_id' => null,
            'needs_human' => false,
            'human_reason' => null,
        ]);
    }

    /**
     * Mensagens livres só podem ser enviadas até 24 h depois da última mensagem do cliente.
     */
    public function isServiceWindowOpen(): bool
    {
        return $this->last_inbound_at !== null
            && $this->last_inbound_at->greaterThan(now()->subHours(self::SERVICE_WINDOW_HOURS));
    }
}
