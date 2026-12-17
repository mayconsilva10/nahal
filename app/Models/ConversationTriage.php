<?php

namespace App\Models;

use App\Enums\TriageDecision;
use App\Enums\TriageStatus;
use Database\Factories\ConversationTriageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ficha de triagem de uma conversa, preenchida pelo assistente a partir do que o cliente respondeu.
 *
 * fields: cópia das perguntas do roteiro usado. answers (criptografado, pode ter CPF): {chave do campo => {value, valid}}.
 */
class ConversationTriage extends Model
{
    /** @use HasFactory<ConversationTriageFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'conversation_id',
        'triage_script_id',
        'script_name',
        'fields',
        'answers',
        'status',
        'summary',
        'decision',
        'decided_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'answers' => 'encrypted:array',
            'status' => TriageStatus::class,
            'decision' => TriageDecision::class,
            'decided_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * @return BelongsTo<TriageScript, $this>
     */
    public function script(): BelongsTo
    {
        return $this->belongsTo(TriageScript::class, 'triage_script_id');
    }

    /**
     * Ficha no formato usado pela caixa de entrada (o mesmo da demonstração).
     *
     * @return array{script_name: string, fields: list<array<string, mixed>>, answers: array<string, array{value: string, valid: bool}>, status: string, summary: ?string, decision: ?string}
     */
    public function toInboxArray(): array
    {
        return [
            'script_name' => $this->script_name,
            'fields' => $this->fields ?? [],
            'answers' => $this->answers ?? [],
            'status' => $this->status->value,
            'summary' => $this->summary,
            'decision' => $this->decision?->value,
        ];
    }
}
