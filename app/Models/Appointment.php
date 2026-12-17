<?php

namespace App\Models;

use App\Support\Concerns\StoresDatesInAppTimezone;
use Database\Factories\AppointmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Compromisso da agenda da organização (§7.6), opcionalmente ligado a uma ordem de serviço.
 */
class Appointment extends Model
{
    /** @use HasFactory<AppointmentFactory> */
    use HasFactory, StoresDatesInAppTimezone;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'contact_id',
        'service_order_id',
        'client_name',
        'service',
        'address',
        'starts_at',
        'duration_minutes',
        'status',
        'notes',
        'conversation_id',
        'booked_by_assistant',
        'assistant_action',
        'assistant_evidence',
        'assistant_previous_starts_at',
        'assistant_previous_status',
        'assistant_acted_at',
        'assistant_reviewed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'duration_minutes' => 'integer',
            'booked_by_assistant' => 'boolean',
            'assistant_previous_starts_at' => 'datetime',
            'assistant_acted_at' => 'datetime',
            'assistant_reviewed_at' => 'datetime',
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
     * @return BelongsTo<ServiceOrder, $this>
     */
    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
