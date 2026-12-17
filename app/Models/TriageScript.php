<?php

namespace App\Models;

use Database\Factories\TriageScriptFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Roteiro da ficha de triagem: o que o assistente pergunta aos novos clientes e quando o profissional atende ou não.
 *
 * fields: lista de {key, label, type (TriageFieldType), required, options}.
 */
class TriageScript extends Model
{
    /** @use HasFactory<TriageScriptFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'name',
        'fields',
        'accept_when',
        'reject_when',
        'active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fields' => 'array',
            'active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
