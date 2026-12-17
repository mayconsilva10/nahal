<?php

namespace App\Support\Billing;

use App\Models\Organization;
use App\Support\Formatter;
use App\Support\Localization;

/**
 * Plano único do ServiceFlow: preço por moeda, Price ID do Stripe, teste grátis e limite de conversas
 * (tudo lido de `config/billing.php`).
 */
class Plan
{
    /**
     * Moeda de cobrança da organização, ou a padrão quando ela não tiver preço configurado.
     */
    public static function currencyFor(Organization $organization): string
    {
        $currency = strtoupper((string) $organization->currency);

        return array_key_exists($currency, self::prices()) ? $currency : (string) config('billing.default_currency');
    }

    /**
     * Valor mensal do plano na moeda da organização (69 no Brasil, 14 no México, na Colômbia e na Espanha).
     */
    public static function amountFor(Organization $organization): int|float
    {
        return self::prices()[self::currencyFor($organization)]['amount'];
    }

    /**
     * Price ID do Stripe da moeda da organização (nulo enquanto o `.env` não tiver o valor).
     */
    public static function stripePriceFor(Organization $organization): ?string
    {
        return self::prices()[self::currencyFor($organization)]['stripe_price'] ?: null;
    }

    /**
     * Preço formatado para as telas e e-mails: "R$ 69", "US$ 14", "14 €".
     */
    public static function formattedPriceFor(Organization $organization): string
    {
        return Formatter::subscriptionPrice(self::amountFor($organization), self::currencyFor($organization), $organization->country);
    }

    /**
     * Preço formatado para quem ainda não tem conta (landing page), pela moeda de assinatura do país.
     */
    public static function formattedPriceForCountry(string $countryCode): string
    {
        $currency = strtoupper(Localization::country($countryCode)['currency']);
        $currency = array_key_exists($currency, self::prices()) ? $currency : (string) config('billing.default_currency');

        return Formatter::subscriptionPrice(self::prices()[$currency]['amount'], $currency, $countryCode);
    }

    public static function trialDays(): int
    {
        return (int) config('billing.trial_days');
    }

    public static function trialWarningDay(): int
    {
        return (int) config('billing.trial_warning_day');
    }

    /**
     * Dias que faltam do teste quando o aviso começa (14 - 10 = 4).
     */
    public static function trialWarningDaysLeft(): int
    {
        return self::trialDays() - self::trialWarningDay();
    }

    public static function conversationLimit(): int
    {
        return (int) config('billing.conversation_limit');
    }

    /**
     * Quantidade de conversas a partir da qual o aviso de limite aparece (80% de 300 = 240).
     */
    public static function conversationWarningThreshold(): int
    {
        return (int) ceil(self::conversationLimit() * (int) config('billing.conversation_warning_percent') / 100);
    }

    /**
     * @return array<string, array{amount: int|float, stripe_price: ?string}>
     */
    private static function prices(): array
    {
        return config('billing.prices');
    }
}
