<?php

namespace App\Models;

use App\Enums\CouponDiscountType;
use App\Enums\CouponDuration;
use App\Support\Formatter;
use Database\Factories\CouponFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Cupom de desconto criado no admin (espelho do Coupon e do Promotion Code do Stripe).
 * Valores fixos em centavos, um por moeda (`amounts_off` = ['BRL' => 1000, 'USD' => 200, ...]).
 */
class Coupon extends Model
{
    /** @use HasFactory<CouponFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'stripe_coupon_id',
        'stripe_promotion_code_id',
        'discount_type',
        'percent_off',
        'amounts_off',
        'duration',
        'duration_in_months',
        'max_redemptions',
        'expires_at',
        'active',
        'times_redeemed',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'discount_type' => CouponDiscountType::class,
            'percent_off' => 'integer',
            'amounts_off' => 'array',
            'duration' => CouponDuration::class,
            'duration_in_months' => 'integer',
            'max_redemptions' => 'integer',
            'expires_at' => 'datetime',
            'active' => 'boolean',
            'times_redeemed' => 'integer',
        ];
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isExhausted(): bool
    {
        return $this->max_redemptions !== null && $this->times_redeemed >= $this->max_redemptions;
    }

    /**
     * Desconto por extenso para o admin (ex.: "20%" ou "R$ 10 · US$ 2 · € 2").
     */
    public function discountLabel(): string
    {
        if ($this->discount_type === CouponDiscountType::Percent) {
            return $this->percent_off.'%';
        }

        return collect($this->amounts_off ?? [])
            ->map(fn (int $cents, string $currency): string => Formatter::subscriptionPrice($cents / 100, $currency, 'BR'))
            ->implode(' · ');
    }

    public function durationLabel(): string
    {
        return match ($this->duration) {
            CouponDuration::Repeating => 'Por '.$this->duration_in_months.' '.($this->duration_in_months === 1 ? 'mês' : 'meses'),
            default => $this->duration->label(),
        };
    }

    /**
     * Usos (ex.: "3 de 10" ou "3 usos").
     */
    public function usageLabel(): string
    {
        if ($this->max_redemptions !== null) {
            return $this->times_redeemed.' de '.$this->max_redemptions;
        }

        return $this->times_redeemed.' '.($this->times_redeemed === 1 ? 'uso' : 'usos');
    }
}
