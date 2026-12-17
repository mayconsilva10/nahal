<?php

namespace App\Models;

use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mensagem recebida ou enviada numa conversa. wa_message_id (wamid) garante a deduplicação dos eventos.
 */
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    /**
     * Tipos de mensagem que trazem um arquivo (foto, vídeo, áudio, documento ou figurinha).
     */
    public const MEDIA_TYPES = ['image', 'video', 'audio', 'voice', 'document', 'sticker'];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'conversation_id',
        'direction',
        'wa_message_id',
        'type',
        'body',
        'media_text',
        'media_path',
        'media_mime_type',
        'media_name',
        'payload',
        'status',
        'sent_by_assistant',
        'sent_by_system',
        'error',
        'sent_at',
        'status_updated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direction' => MessageDirection::class,
            'status' => MessageStatus::class,
            'sent_by_assistant' => 'boolean',
            'sent_by_system' => 'boolean',
            'payload' => 'array',
            'error' => 'array',
            'sent_at' => 'datetime',
            'status_updated_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function hasMedia(): bool
    {
        return in_array($this->type, self::MEDIA_TYPES, true)
            && ($this->media_path !== null || $this->whatsappMediaId() !== null);
    }

    /**
     * Identificador da mídia na Meta, quando a mensagem veio do cliente.
     */
    public function whatsappMediaId(): ?string
    {
        $mediaId = data_get($this->payload, "{$this->type}.id");

        return is_string($mediaId) && $mediaId !== '' ? $mediaId : null;
    }

    /**
     * Nome do arquivo: o que foi enviado ou, se não houver, o informado pelo WhatsApp.
     */
    public function mediaFileName(): ?string
    {
        $name = $this->media_name ?? data_get($this->payload, "{$this->type}.filename");

        return is_string($name) && $name !== '' ? $name : null;
    }
}
