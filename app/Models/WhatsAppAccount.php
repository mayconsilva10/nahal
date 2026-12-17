<?php

namespace App\Models;

use App\Enums\WhatsAppAccountStatus;
use Database\Factories\WhatsAppAccountFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Número de WhatsApp (Cloud API) conectado a uma organização.
 *
 * O token de acesso é guardado criptografado e nunca é serializado.
 */
class WhatsAppAccount extends Model
{
    /** @use HasFactory<WhatsAppAccountFactory> */
    use HasFactory;

    protected $table = 'whatsapp_accounts';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'business_account_id',
        'phone_number_id',
        'display_phone_number',
        'verified_name',
        'access_token',
        'status',
        'connected_at',
        'last_checked_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'access_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'status' => WhatsAppAccountStatus::class,
            'connected_at' => 'datetime',
            'last_checked_at' => 'datetime',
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
     * @return HasMany<Conversation, $this>
     */
    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'whatsapp_account_id');
    }

    public function isConnected(): bool
    {
        return $this->status === WhatsAppAccountStatus::Connected;
    }
}
