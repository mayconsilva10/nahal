<?php

namespace App\Support\Admin;

use App\Enums\CouponDiscountType;
use App\Enums\CouponDuration;
use App\Models\Coupon;
use Carbon\CarbonInterface;
use Laravel\Cashier\Cashier;
use Stripe\Exception\ApiErrorException;
use Throwable;

/**
 * Conversa com o Stripe sobre cupons: cria o Coupon (o desconto) e o Promotion Code (o código que o cliente usa)
 * e liga/desliga o código. O Stripe não deixa mudar desconto, duração, limite nem validade depois de criado.
 */
class CouponGateway
{
    /**
     * Cria o cupom no Stripe. Se o código não puder ser criado, o Coupon já criado é apagado (nada fica pela metade).
     *
     * @param  array{code: string, discount_type: CouponDiscountType, percent_off: ?int, amounts_off: ?array<string, int>, duration: CouponDuration, duration_in_months: ?int, max_redemptions: ?int, expires_at: ?CarbonInterface}  $coupon
     * @return array{coupon: string, promotion_code: string}
     *
     * @throws ApiErrorException
     */
    public function create(array $coupon): array
    {
        $stripe = Cashier::stripe();

        $stripeCoupon = $stripe->coupons->create($this->couponPayload($coupon));

        try {
            $promotionCode = $stripe->promotionCodes->create($this->promotionCodePayload($coupon, $stripeCoupon->id));
        } catch (Throwable $exception) {
            rescue(fn () => $stripe->coupons->delete($stripeCoupon->id), report: false);

            throw $exception;
        }

        return ['coupon' => $stripeCoupon->id, 'promotion_code' => $promotionCode->id];
    }

    /**
     * Liga ou desliga o código do cupom no Stripe.
     *
     * @throws ApiErrorException
     */
    public function setActive(Coupon $coupon, bool $active): void
    {
        Cashier::stripe()->promotionCodes->update($coupon->stripe_promotion_code_id, ['active' => $active]);
    }

    /**
     * @param  array{code: string, discount_type: CouponDiscountType, percent_off: ?int, amounts_off: ?array<string, int>, duration: CouponDuration, duration_in_months: ?int}  $coupon
     * @return array<string, mixed>
     */
    public function couponPayload(array $coupon): array
    {
        $payload = [
            'name' => $coupon['code'],
            'duration' => $coupon['duration']->value,
            'metadata' => ['source' => 'serviceflow_admin'],
        ];

        if ($coupon['duration'] === CouponDuration::Repeating) {
            $payload['duration_in_months'] = $coupon['duration_in_months'];
        }

        if ($coupon['discount_type'] === CouponDiscountType::Percent) {
            $payload['percent_off'] = $coupon['percent_off'];

            return $payload;
        }

        $amounts = $coupon['amounts_off'] ?? [];
        $mainCurrency = array_key_exists(config('billing.default_currency'), $amounts)
            ? config('billing.default_currency')
            : array_key_first($amounts);

        $payload['amount_off'] = $amounts[$mainCurrency];
        $payload['currency'] = strtolower($mainCurrency);

        foreach ($amounts as $currency => $cents) {
            if ($currency !== $mainCurrency) {
                $payload['currency_options'][strtolower($currency)] = ['amount_off' => $cents];
            }
        }

        return $payload;
    }

    /**
     * @param  array{code: string, max_redemptions: ?int, expires_at: ?CarbonInterface}  $coupon
     * @return array<string, mixed>
     */
    public function promotionCodePayload(array $coupon, string $stripeCouponId): array
    {
        return array_filter([
            'promotion' => ['type' => 'coupon', 'coupon' => $stripeCouponId],
            'code' => $coupon['code'],
            'max_redemptions' => $coupon['max_redemptions'],
            'expires_at' => $coupon['expires_at']?->getTimestamp(),
            'metadata' => ['source' => 'serviceflow_admin'],
        ], fn (mixed $value): bool => $value !== null);
    }
}
