<?php

namespace App\Models;

use App\Support\Phone;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pessoa que conversa com o negócio pelo WhatsApp, identificada pelo wa_id (telefone com DDI).
 */
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'wa_id',
        'name',
        'profile_name',
        'email',
        'address',
        'neighborhood',
        'city',
        'other_addresses',
        'interest',
        'status',
        'notes',
        'last_contact_at',
        'assistant_filled',
        'assistant_suggestions',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'other_addresses' => 'array',
            'last_contact_at' => 'datetime',
            'assistant_filled' => 'array',
            'assistant_suggestions' => 'array',
        ];
    }

    /**
     * Possíveis wa_id de um telefone digitado, com o DDI do país da organização (ver `Phone::waIdCandidates`).
     *
     * @return list<string>
     */
    public static function waIdCandidates(string $phone, ?string $country = null): array
    {
        return Phone::waIdCandidates($phone, $country);
    }

    /**
     * @return BelongsTo<Organization, $this>
     */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * @return HasMany<Conversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    /**
     * @return HasMany<Quote, $this>
     */
    public function quotes(): HasMany
    {
        return $this->hasMany(Quote::class);
    }

    /**
     * Telefone para exibir: formato nacional do país da organização, "+DDI ..." para os outros.
     */
    public function formattedPhone(?string $country = null): string
    {
        return Phone::format($this->wa_id, $country);
    }

    /**
     * Nome para exibir: cadastrado, do perfil do WhatsApp ou o próprio número.
     */
    public function displayName(): string
    {
        return $this->name ?? $this->profile_name ?? '+'.$this->wa_id;
    }
}
