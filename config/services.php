<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    /*
    | Provedor de IA usado pelo assistente. Novos provedores implementam App\Support\Ai\AiProvider
    | e são registrados no AppServiceProvider.
    */
    'ai' => [
        'provider' => env('AI_PROVIDER', 'gemini'),
    ],

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
    ],

    /*
    | WhatsApp Cloud API — credenciais da plataforma (únicas). Token e número de cada prestador
    | ficam criptografados na tabela whatsapp_accounts, nunca aqui.
    */
    'whatsapp' => [
        'app_id' => env('WHATSAPP_APP_ID'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        'config_id' => env('WHATSAPP_CONFIG_ID'),
        'graph_api_version' => env('WHATSAPP_GRAPH_API_VERSION', 'v23.0'),
        // Formulário com Phone Number ID, WABA ID e token na tela de conexão: só para suporte/testes, nunca para o prestador.
        'manual_connection' => (bool) env('WHATSAPP_MANUAL_CONNECTION', false),
        // Com número conectado, as telas usam os dados reais da organização (desligado nos testes da demonstração).
        'live_mode' => (bool) env('WHATSAPP_LIVE_MODE', true),
    ],

    /*
    | Login social. Sem client_id e client_secret o botão do provedor não aparece.
    */
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI', '/entrar/google/retorno'),
    ],

    'facebook' => [
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => env('FACEBOOK_REDIRECT_URI', '/entrar/facebook/retorno'),
    ],

    /*
    | Entrar com a Apple: o client_secret é gerado a cada login a partir da chave .p8 (caminho absoluto ou o texto da chave).
    | O botão aparece com client_id + team_id + key_id + private_key (ou um APPLE_CLIENT_SECRET pronto).
    */
    'apple' => [
        'client_id' => env('APPLE_CLIENT_ID'),
        'client_secret' => env('APPLE_CLIENT_SECRET'),
        'team_id' => env('APPLE_TEAM_ID'),
        'key_id' => env('APPLE_KEY_ID'),
        'private_key' => env('APPLE_PRIVATE_KEY'),
        'redirect' => env('APPLE_REDIRECT_URI', '/entrar/apple/retorno'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
