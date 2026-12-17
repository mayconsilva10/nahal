<?php

namespace App\Models;

use App\Enums\ChargeStatus;
use Database\Factories\SubscriptionChargeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cobrança do plano feita pelo Stripe (paga ou recusada). Valores em centavos da moeda.
 */
class SubscriptionCharge extends Model
{
    /** @use HasFactory<SubscriptionChargeFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'organization_id',
        'stripe_invoice_id',
        'status',
        'amount',
        'currency',
        'discount_amount',
        'stripe_discount_id',
        'coupon_id',
        'payment_method',
        'charged_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ChargeStatus::class,
            'amount' => 'integer',
            'discount_amount' => 'integer',
            'charged_at' => 'datetime',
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
     * @return BelongsTo<Coupon, $this>
     */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }
}
