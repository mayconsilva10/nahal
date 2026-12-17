<?php

namespace App\Support\Billing;

use App\Models\Coupon;
use Laravel\Cashier\Cashier;

/**
 * Descobre qual cupom do admin deu desconto numa cobrança do Stripe. O aviso do Stripe só traz o id do desconto
 * (`di_...`), então a cobrança é buscada de novo com os descontos abertos para achar o Promotion Code ou o Coupon.
 * Qualquer falha devolve nulo: a cobrança fica gravada sem o cupom, sem travar o aviso.
 */
class InvoiceCoupon
{
    /**
     * @param  array<string, mixed>  $invoice  Objeto `invoice` do Stripe.
     */
    public function for(array $invoice): ?Coupon
    {
        $hasDiscount = collect($invoice['total_discount_amounts'] ?? [])->sum('amount') > 0;

        if (! $hasDiscount || blank(config('cashier.secret')) || ! Coupon::query()->exists()) {
            return null;
        }

        $discounts = rescue(
            fn (): array => Cashier::stripe()->invoices
                ->retrieve((string) $invoice['id'], ['expand' => ['discounts']])
                ->toArray()['discounts'] ?? [],
            [],
        );

        foreach ($discounts as $discount) {
            $coupon = $this->match(is_array($discount) ? $discount : []);

            if ($coupon !== null) {
                return $coupon;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $discount  Objeto `discount` do Stripe.
     */
    private function match(array $discount): ?Coupon
    {
        $promotionCodeId = $this->id($discount['promotion_code'] ?? null);
        $couponId = $this->id($discount['source']['coupon'] ?? $discount['coupon'] ?? null);

        return match (true) {
            $promotionCodeId !== null && ($coupon = Coupon::query()->where('stripe_promotion_code_id', $promotionCodeId)->first()) !== null => $coupon,
            $couponId !== null => Coupon::query()->where('stripe_coupon_id', $couponId)->first(),
            default => null,
        };
    }

    /**
     * Id de um campo do Stripe que pode vir como texto ou como objeto aberto.
     */
    private function id(mixed $value): ?string
    {
        $id = is_array($value) ? ($value['id'] ?? null) : $value;

        return is_string($id) && $id !== '' ? $id : null;
    }
}
