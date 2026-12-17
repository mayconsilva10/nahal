<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Aviso de webhook recusado (assinatura inválida) ou que deu erro ao ser tratado. Base dos logs do admin.
 */
class WebhookFailure extends Model
{
    public const STRIPE = 'stripe';

    public const WHATSAPP = 'whatsapp';

    public const UPDATED_AT = null;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'source',
        'event_id',
        'event_type',
        'reason',
        'payload',
    ];

    /**
     * Grava a falha com o id e o tipo do evento, quando o corpo é um JSON legível.
     */
    public static function record(string $source, string $payload, string $reason): self
    {
        $event = json_decode($payload, true);

        return self::query()->create([
            'source' => $source,
            'event_id' => is_array($event) && is_string($event['id'] ?? null) ? $event['id'] : null,
            'event_type' => is_array($event) && is_string($event['type'] ?? null) ? $event['type'] : null,
            'reason' => Str::limit($reason, 1000),
            'payload' => $payload === '' ? null : Str::limit($payload, 60000),
        ]);
    }
}
