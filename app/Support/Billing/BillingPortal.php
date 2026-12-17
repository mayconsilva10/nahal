<?php

namespace App\Support\Billing;

use App\Models\Organization;

/**
 * Página do Stripe para o cliente trocar o cartão ou cancelar o plano (Customer Portal), no idioma do cliente e
 * já aberta no passo certo. O que muda lá volta pelos webhooks do Stripe.
 */
class BillingPortal
{
    /**
     * A organização já é cliente do Stripe e tem uma assinatura para cuidar.
     */
    public function canOpen(Organization $organization): bool
    {
        return $organization->hasStripeId() && $organization->subscription(SubscriptionCheckout::SUBSCRIPTION) !== null;
    }

    /**
     * Endereço da página do Stripe para trocar o cartão.
     */
    public function changeCardUrl(Organization $organization, string $locale): string
    {
        return $organization->billingPortalUrl(route('meu-plano'), [
            'locale' => SubscriptionCheckout::stripeLocale($locale),
            'flow_data' => [
                'type' => 'payment_method_update',
                'after_completion' => ['type' => 'redirect', 'redirect' => ['return_url' => route('meu-plano')]],
            ],
        ]);
    }

    /**
     * Endereço da página do Stripe para cancelar o plano (o cliente confirma lá).
     */
    public function cancelUrl(Organization $organization, string $locale): string
    {
        return $organization->billingPortalUrl(route('meu-plano'), [
            'locale' => SubscriptionCheckout::stripeLocale($locale),
            'flow_data' => [
                'type' => 'subscription_cancel',
                'subscription_cancel' => ['subscription' => $organization->subscription(SubscriptionCheckout::SUBSCRIPTION)->stripe_id],
                'after_completion' => ['type' => 'redirect', 'redirect' => ['return_url' => route('meu-plano')]],
            ],
        ]);
    }
}
