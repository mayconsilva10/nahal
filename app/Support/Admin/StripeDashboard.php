<?php

namespace App\Support\Admin;

/**
 * Links para o painel do Stripe (só no admin). Com chave de teste (ou sem chave), aponta para o modo de teste.
 */
class StripeDashboard
{
    public static function invoiceUrl(string $invoiceId): string
    {
        return self::baseUrl().'/invoices/'.rawurlencode($invoiceId);
    }

    public static function isTestMode(): bool
    {
        return ! str_starts_with((string) config('cashier.secret'), 'sk_live_');
    }

    private static function baseUrl(): string
    {
        return 'https://dashboard.stripe.com'.(self::isTestMode() ? '/test' : '');
    }
}
