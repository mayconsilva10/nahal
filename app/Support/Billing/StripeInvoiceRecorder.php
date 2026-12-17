<?php

namespace App\Support\Billing;

use App\Enums\ChargeStatus;
use App\Enums\PlanPauseReason;
use App\Enums\PlanStatus;
use App\Models\Coupon;
use App\Models\Organization;
use App\Models\SubscriptionCharge;
use Illuminate\Support\Carbon;

/**
 * Grava no histórico as cobranças do plano que chegam pelos webhooks do Stripe e, quando o pagamento é aprovado,
 * deixa o plano ativo (reativando o assistente pausado) e começa o ciclo mensal (no primeiro pagamento e a cada renovação).
 * Pagamento recusado pausa o assistente. Cobrança com cupom do admin guarda o cupom e conta um uso dele.
 */
class StripeInvoiceRecorder
{
    public function __construct(private InvoiceCoupon $invoiceCoupon) {}

    /**
     * Forma de pagamento: o Checkout só aceita cartão (Pix do Stripe não faz cobrança mensal automática).
     */
    private const PAYMENT_METHOD = 'card';

    /**
     * @param  array<string, mixed>  $invoice  Objeto `invoice` do Stripe.
     */
    public function paid(Organization $organization, array $invoice): SubscriptionCharge
    {
        $paidAt = $this->timestamp($invoice['status_transitions']['paid_at'] ?? null)
            ?? $this->timestamp($invoice['created'] ?? null)
            ?? now();

        $charge = $this->record($organization, $invoice, ChargeStatus::Paid, (int) ($invoice['amount_paid'] ?? 0), $paidAt);

        $this->countCouponUse($charge);

        // Pausa feita pela equipe no admin só sai pelo admin: o pagamento não reativa sozinho.
        if ($organization->plan_pause_reason !== PlanPauseReason::Admin) {
            $organization->plan_status = PlanStatus::Active;
            $organization->plan_pause_reason = null;
            $organization->plan_paused_at = null;
        }

        $cycleStartedAt = $this->cycleStart($invoice);

        if ($cycleStartedAt !== null && ($organization->billing_cycle_started_at === null || $cycleStartedAt->greaterThan($organization->billing_cycle_started_at))) {
            $organization->billing_cycle_started_at = $cycleStartedAt;
        }

        $organization->save();

        return $charge;
    }

    /**
     * Pagamento recusado: entra no histórico e pausa o assistente de quem já pagava. Quem ainda está no teste grátis
     * segue no teste até ele acabar.
     *
     * @param  array<string, mixed>  $invoice  Objeto `invoice` do Stripe.
     */
    public function failed(Organization $organization, array $invoice): SubscriptionCharge
    {
        $charge = $this->record($organization, $invoice, ChargeStatus::Failed, (int) ($invoice['amount_due'] ?? 0), now());

        if ($organization->plan_status !== PlanStatus::Trial) {
            $organization->pausePlan(PlanPauseReason::PaymentFailed);
        }

        return $charge;
    }

    /**
     * Uma linha por cobrança e situação: o Stripe pode reenviar o mesmo aviso, e a mesma cobrança pode falhar e depois passar.
     *
     * @param  array<string, mixed>  $invoice
     */
    private function record(Organization $organization, array $invoice, ChargeStatus $status, int $amount, Carbon $chargedAt): SubscriptionCharge
    {
        $discounts = collect($invoice['total_discount_amounts'] ?? []);

        return SubscriptionCharge::query()->updateOrCreate(
            ['stripe_invoice_id' => (string) $invoice['id'], 'status' => $status],
            [
                'organization_id' => $organization->id,
                'amount' => $amount,
                'currency' => strtoupper((string) ($invoice['currency'] ?? Plan::currencyFor($organization))),
                'discount_amount' => (int) $discounts->sum('amount'),
                'stripe_discount_id' => $discounts->pluck('discount')->first(fn (mixed $discount): bool => is_string($discount)),
                'coupon_id' => $this->invoiceCoupon->for($invoice)?->id,
                'payment_method' => self::PAYMENT_METHOD,
                'charged_at' => $chargedAt,
            ],
        );
    }

    /**
     * Um uso por cliente, como o Stripe conta: só a primeira cobrança paga com o cupom soma (renovações com o mesmo
     * desconto e reenvios do mesmo aviso não contam de novo).
     */
    private function countCouponUse(SubscriptionCharge $charge): void
    {
        if ($charge->coupon_id === null || ! $charge->wasRecentlyCreated) {
            return;
        }

        $usedBefore = SubscriptionCharge::query()
            ->where('organization_id', $charge->organization_id)
            ->where('coupon_id', $charge->coupon_id)
            ->where('status', ChargeStatus::Paid)
            ->whereKeyNot($charge->getKey())
            ->exists();

        if (! $usedBefore) {
            Coupon::query()->whereKey($charge->coupon_id)->increment('times_redeemed');
        }
    }

    /**
     * Início do período pago da assinatura (linha da cobrança); só cobranças da assinatura mexem no ciclo.
     *
     * @param  array<string, mixed>  $invoice
     */
    private function cycleStart(array $invoice): ?Carbon
    {
        if (! str_starts_with((string) ($invoice['billing_reason'] ?? ''), 'subscription')) {
            return null;
        }

        return $this->timestamp($invoice['lines']['data'][0]['period']['start'] ?? null)
            ?? $this->timestamp($invoice['period_end'] ?? null);
    }

    private function timestamp(mixed $value): ?Carbon
    {
        return is_numeric($value) ? Carbon::createFromTimestamp((int) $value, config('app.timezone')) : null;
    }
}
