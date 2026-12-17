<?php

namespace App\Support\Billing;

use App\Enums\CouponDuration;
use App\Models\Coupon;
use App\Models\Organization;

/**
 * Cupom que o cliente vai usar ao assinar: chega pelo link (`?cupom=AMIGO20`) ou pelo campo "Tem um cupom?" em
 * "Meu plano" e fica guardado na sessão até o pagamento. Só um cupom válido vai para o Checkout.
 */
class CouponCode
{
    public const SESSION_KEY = 'coupon_code';

    public const PROBLEM_INVALID = 'invalid';

    public const PROBLEM_EXPIRED = 'expired';

    public const PROBLEM_EXHAUSTED = 'exhausted';

    /**
     * Código no formato do admin: maiúsculas, sem espaços (" amigo 20 " => "AMIGO20").
     */
    public static function normalize(?string $code): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/', '', (string) $code));
    }

    /**
     * Guarda o código na sessão (já normalizado). Código vazio não muda nada.
     */
    public function remember(?string $code): void
    {
        $code = self::normalize($code);

        if ($code !== '' && mb_strlen($code) <= 40) {
            session()->put(self::SESSION_KEY, $code);
        }
    }

    public function forget(): void
    {
        session()->forget(self::SESSION_KEY);
    }

    public function stored(): ?string
    {
        $code = session()->get(self::SESSION_KEY);

        return is_string($code) && $code !== '' ? $code : null;
    }

    public function find(string $code): ?Coupon
    {
        return Coupon::query()->where('code', self::normalize($code))->first();
    }

    /**
     * Motivo para o cupom não valer agora (nulo se vale): não existe ou foi desativado, venceu ou esgotou.
     *
     * @return self::PROBLEM_*|null
     */
    public function problemWith(?Coupon $coupon): ?string
    {
        return match (true) {
            $coupon === null || ! $coupon->active || $coupon->stripe_promotion_code_id === null => self::PROBLEM_INVALID,
            $coupon->isExpired() => self::PROBLEM_EXPIRED,
            $coupon->isExhausted() => self::PROBLEM_EXHAUSTED,
            default => null,
        };
    }

    /**
     * Cupom guardado na sessão, se ainda valer (o que vai para o Checkout).
     */
    public function current(): ?Coupon
    {
        $code = $this->stored();

        if ($code === null) {
            return null;
        }

        $coupon = $this->find($code);

        return $this->problemWith($coupon) === null ? $coupon : null;
    }

    /**
     * Mensagem amigável para o cliente, no idioma da tela.
     *
     * @param  self::PROBLEM_*  $problem
     */
    public static function problemMessage(string $problem): string
    {
        return match ($problem) {
            self::PROBLEM_EXPIRED => __('Este cupom já venceu.'),
            self::PROBLEM_EXHAUSTED => __('Este cupom já foi usado o máximo de vezes.'),
            default => __('Não achamos esse cupom. Confira as letras e os números.'),
        };
    }

    /**
     * Desconto por extenso na moeda da organização (ex.: "20% de desconto por 3 meses").
     */
    public static function describe(Coupon $coupon, Organization $organization): string
    {
        $discount = CouponDiscount::label($coupon, $organization);

        return match ($coupon->duration) {
            CouponDuration::Forever => __(':discount de desconto todo mês', ['discount' => $discount]),
            CouponDuration::Repeating => trans_choice(
                ':discount de desconto por :count mês|:discount de desconto por :count meses',
                (int) $coupon->duration_in_months,
                ['discount' => $discount],
            ),
            default => __(':discount de desconto no 1º mês', ['discount' => $discount]),
        };
    }
}
