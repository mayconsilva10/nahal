<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Plano do ServiceFlow
    |--------------------------------------------------------------------------
    |
    | Plano único, cobrado na moeda de assinatura do país da organização (`currency` em `config/serviceflow.php`).
    | Cada moeda tem o valor mensal exibido nas telas e o Price ID do Stripe (só no `.env`). Acrescentar uma moeda
    | (MXN, COP, ARS...) é só configuração: um item aqui e o Price ID no `.env`.
    |
    */

    'prices' => [
        'BRL' => [
            'amount' => 69,
            'stripe_price' => env('STRIPE_PRICE_BRL'),
        ],
        'USD' => [
            'amount' => 14,
            'stripe_price' => env('STRIPE_PRICE_USD'),
        ],
        'EUR' => [
            'amount' => 14,
            'stripe_price' => env('STRIPE_PRICE_EUR'),
        ],
    ],

    'default_currency' => 'BRL',

    /*
    | Dias de teste grátis a partir da criação da conta (sem cartão) e o dia do teste em que o aviso aparece.
    */

    'trial_days' => 14,

    'trial_warning_day' => 10,

    /*
    | Conversas por mês atendidas pelo assistente e a porcentagem do limite em que o aviso aparece.
    */

    'conversation_limit' => 300,

    'conversation_warning_percent' => 80,

    /*
    |--------------------------------------------------------------------------
    | Custos estimados (só para o admin conferir a margem)
    |--------------------------------------------------------------------------
    |
    | Custo estimado por unidade de `usage_events`, em `costs.currency`: cada chamada de IA (Gemini) que deu certo e
    | cada template do WhatsApp aceito pela Meta. `exchange_rates` converte o que foi recebido em outras moedas para
    | `costs.currency` (valor aproximado: 1 unidade da moeda = X na moeda dos custos). Ajuste conforme as faturas reais.
    |
    */

    'costs' => [
        'currency' => 'BRL',
        'ai_call' => (float) env('COST_AI_CALL', 0.007),
        'whatsapp_template' => (float) env('COST_WHATSAPP_TEMPLATE', 0.05),
        'exchange_rates' => [
            'BRL' => 1.0,
            'USD' => (float) env('COST_RATE_USD', 5.5),
            'EUR' => (float) env('COST_RATE_EUR', 6.0),
        ],
    ],

];
