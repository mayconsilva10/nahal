<?php

namespace App\Models;

use Database\Factories\QuoteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Orçamento da organização (§7.5). O cliente é o contato do WhatsApp; client_name guarda o nome usado no orçamento.
 *
 * items: lista de {type: service|product|custom, catalog_id, name, quantity, unit_price}.
 * answered_by_assistant: o assistente leu a resposta do cliente e marcou aprovado/recusado (assistant_evidence = o que o
 * cliente escreveu); answer_reviewed_at fica nulo até o prestador conferir.
 */
class Quote extends Model
{
    /** @use HasFactory<QuoteFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'contact_id',
        'conversation_id',
        'client_name',
        'items',
        'discount_type',
        'discount_value',
        'discount_reason',
        'conditions',
        'validity_days',
        'valid_until',
        'status',
        'sent_at',
        'reminded_at',
        'answered_at',
        'answered_by_assistant',
        'assistant_evidence',
        'answer_reviewed_at',
        'refusal_reason',
        'service_order_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'items' => 'array',
            'discount_value' => 'float',
            'validity_days' => 'integer',
            'valid_until' => 'datetime',
            'sent_at' => 'datetime',
            'reminded_at' => 'datetime',
            'answered_at' => 'datetime',
            'answered_by_assistant' => 'boolean',
            'answer_reviewed_at' => 'datetime',
            'service_order_id' => 'integer',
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
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
