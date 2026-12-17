<?php

namespace App\Models;

use App\Enums\UsageEventType;
use Database\Factories\UsageEventFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Um uso que gera custo (chamada de IA, template do WhatsApp), por organização.
 */
class UsageEvent extends Model
{
    /** @use HasFactory<UsageEventFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'organization_id',
        'type',
        'units',
        'tokens',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => UsageEventType::class,
            'units' => 'integer',
            'tokens' => 'integer',
            'occurred_at' => 'datetime',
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
