<?php

namespace App\Support\Billing;

use App\Enums\ChargeStatus;
use App\Enums\CouponDiscountType;
use App\Enums\CouponDuration;
use App\Models\Coupon;
use App\Models\Organization;
use App\Models\SubscriptionCharge;
use App\Support\Formatter;

/**
 * Desconto de cupom que ainda vale para a próxima cobrança do plano, calculado pelas cobranças pagas já gravadas
 * (sem chamar o Stripe): "só o 1º mês" acaba depois da primeira cobrança, "por N meses" depois de N cobranças e
 * "para sempre" não acaba.
 */
class CouponDiscount
{
    /**
     * @return array{coupon: Coupon, months_left: ?int}|null `months_left` nulo = para sempre.
     */
    public function inEffectFor(Organization $organization): ?array
    {
        $latestCharge = SubscriptionCharge::query()
            ->with('coupon')
            ->where('organization_id', $organization->id)
            ->where('status', ChargeStatus::Paid)
            ->latest('charged_at')
            ->latest('id')
            ->first();

        $coupon = $latestCharge?->coupon;

        if ($coupon === null) {
            return null;
        }

        if ($coupon->duration === CouponDuration::Forever) {
            return ['coupon' => $coupon, 'months_left' => null];
        }

        $chargesWithCoupon = SubscriptionCharge::query()
            ->where('organization_id', $organization->id)
            ->where('status', ChargeStatus::Paid)
            ->where('coupon_id', $coupon->id)
            ->count();

        $monthsLeft = ($coupon->duration === CouponDuration::Repeating ? (int) $coupon->duration_in_months : 1) - $chargesWithCoupon;

        return $monthsLeft > 0 ? ['coupon' => $coupon, 'months_left' => $monthsLeft] : null;
    }

    /**
     * Valor do plano com o desconto do cupom, na moeda da organização (nunca abaixo de zero).
     */
    public static function discountedAmount(Coupon $coupon, Organization $organization): float
    {
        $amount = (float) Plan::amountFor($organization);

        if ($coupon->discount_type === CouponDiscountType::Percent) {
            return round($amount * (100 - (int) $coupon->percent_off) / 100, 2);
        }

        $amountOff = ($coupon->amounts_off[Plan::currencyFor($organization)] ?? 0) / 100;

        return max(0.0, round($amount - $amountOff, 2));
    }

    /**
     * Tamanho do desconto na moeda da organização: "20%" ou "R$ 10".
     */
    public static function label(Coupon $coupon, Organization $organization): string
    {
        if ($coupon->discount_type === CouponDiscountType::Percent) {
            return $coupon->percent_off.'%';
        }

        return Formatter::subscriptionPrice(
            ($coupon->amounts_off[Plan::currencyFor($organization)] ?? 0) / 100,
            Plan::currencyFor($organization),
            $organization->country,
        );
    }

    /**
     * Valor com desconto formatado: "R$ 55,20", "US$ 11,20".
     */
    public static function formattedDiscountedPrice(Coupon $coupon, Organization $organization): string
    {
        return Formatter::subscriptionPrice(
            self::discountedAmount($coupon, $organization),
            Plan::currencyFor($organization),
            $organization->country,
        );
    }
}
