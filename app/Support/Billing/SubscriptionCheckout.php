<?php

namespace App\Support\Billing;

use App\Models\Coupon;
use App\Models\Organization;

/**
 * Ponto de entrada único do Stripe Checkout do plano: cartão, mensal, no idioma do cliente e no Price da moeda da
 * organização. O retorno do navegador só mostra um aviso; quem confirma o pagamento são os webhooks do Stripe.
 */
class SubscriptionCheckout
{
    /**
     * Nome da assinatura do plano no Cashier.
     */
    public const SUBSCRIPTION = 'default';

    /**
     * Idiomas da tela do Stripe por idioma do ServiceFlow (o resto fica em "auto").
     *
     * @var array<string, string>
     */
    private const STRIPE_LOCALES = [
        'pt_BR' => 'pt-BR',
        'es' => 'es',
    ];

    /**
     * Situações do Stripe em que a assinatura existe, mas a cobrança ficou em aberto.
     *
     * @var list<string>
     */
    private const UNPAID_STATUSES = ['past_due', 'incomplete', 'unpaid'];

    /**
     * Idioma das páginas do Stripe para o idioma da tela (`pt-BR`, `es`, senão `auto`).
     */
    public static function stripeLocale(string $locale): string
    {
        return self::STRIPE_LOCALES[$locale] ?? 'auto';
    }

    /**
     * A organização pode começar a assinar: tem Price configurado para a moeda dela, ainda não assina e não tem
     * cobrança em aberto (nesse caso, uma nova assinatura seria uma segunda cobrança).
     */
    public function canStart(Organization $organization): bool
    {
        return Plan::stripePriceFor($organization) !== null
            && ! $organization->subscribed(self::SUBSCRIPTION)
            && ! $this->hasUnpaidSubscription($organization);
    }

    /**
     * A assinatura existe, mas o pagamento ficou em aberto (recusado ou aguardando): "Pagar e reativar" leva à fatura.
     */
    public function hasUnpaidSubscription(Organization $organization): bool
    {
        $subscription = $organization->subscription(self::SUBSCRIPTION);

        return $subscription !== null && in_array($subscription->stripe_status, self::UNPAID_STATUSES, true);
    }

    /**
     * Endereço da página do Stripe para pagar a última fatura em aberto da assinatura (nulo se não houver).
     */
    public function unpaidInvoiceUrl(Organization $organization): ?string
    {
        $invoice = $organization->subscription(self::SUBSCRIPTION)?->latestInvoice()?->asStripeInvoice();

        return $invoice !== null && $invoice->status === 'open' ? $invoice->hosted_invoice_url : null;
    }

    /**
     * Cria a sessão do Stripe Checkout e devolve o endereço para onde o cliente vai.
     */
    public function start(Organization $organization, string $locale, ?Coupon $coupon = null): string
    {
        return $organization
            ->newSubscription(self::SUBSCRIPTION, Plan::stripePriceFor($organization))
            ->checkout($this->sessionOptions($organization, $locale, $coupon))
            ->asStripeCheckoutSession()
            ->url;
    }

    /**
     * Opções da sessão do Checkout. Com cupom, ele já vai aplicado (Promotion Code); sem cupom, a página do Stripe
     * aceita que o cliente digite um código. O Stripe não aceita as duas coisas juntas.
     *
     * @return array{success_url: string, cancel_url: string, locale: string, payment_method_types: list<string>, client_reference_id: string, metadata: array<string, int|string>, subscription_data: array{metadata: array<string, int|string>}, discounts?: list<array{promotion_code: string}>, allow_promotion_codes?: bool}
     */
    public function sessionOptions(Organization $organization, string $locale, ?Coupon $coupon = null): array
    {
        $metadata = ['organization_id' => $organization->id, 'currency' => Plan::currencyFor($organization)];

        $discount = $coupon?->stripe_promotion_code_id === null
            ? ['allow_promotion_codes' => true]
            : ['discounts' => [['promotion_code' => $coupon->stripe_promotion_code_id]]];

        return [
            'success_url' => route('inicio', ['assinatura' => 'enviada']),
            'cancel_url' => route('inicio', ['assinatura' => 'cancelada']),
            'locale' => self::stripeLocale($locale),
            'payment_method_types' => ['card'],
            'client_reference_id' => (string) $organization->id,
            'metadata' => $metadata,
            'subscription_data' => ['metadata' => $metadata],
            ...$discount,
        ];
    }
}
