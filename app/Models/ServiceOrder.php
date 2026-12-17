<?php

namespace App\Models;

use App\Support\Concerns\StoresDatesInAppTimezone;
use Database\Factories\ServiceOrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ordem de serviço da organização (§7.7). O cliente é o contato do WhatsApp; client_name guarda o nome usado na ordem.
 *
 * materials: lista de {name, quantity}. photos: lista de {id, label, kind, path, added_at} (path no disco local).
 * history: lista de {date, icon, title, description}.
 */
class ServiceOrder extends Model
{
    /** @use HasFactory<ServiceOrderFactory> */
    use HasFactory, StoresDatesInAppTimezone;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'contact_id',
        'quote_id',
        'client_name',
        'service',
        'address',
        'scheduled_at',
        'status',
        'total',
        'description',
        'materials',
        'responsible',
        'notes',
        'photos',
        'started_at',
        'completed_at',
        'completion_notes',
        'cancelled_at',
        'cancel_reason',
        'history',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'total' => 'float',
            'materials' => 'array',
            'photos' => 'array',
            'history' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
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
     * @return BelongsTo<Quote, $this>
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    /**
     * @return HasMany<Appointment, $this>
     */
    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }
}
