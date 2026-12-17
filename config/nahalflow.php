<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Domínios do site e do aplicativo
    |--------------------------------------------------------------------------
    |
    | Com os dois preenchidos (servidor), a landing, as páginas legais e o sitemap ficam no domínio do site e o
    | aplicativo (entrada, painel, admin e webhooks) no do painel. Use `SESSION_DOMAIN=.<domínio>` para a sessão valer
    | nos dois. Vazios (máquina local e testes), tudo responde no mesmo endereço.
    |
    */

    'domains' => [
        'landing' => env('LANDING_DOMAIN'),
        'app' => env('APP_DOMAIN'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Idiomas da interface
    |--------------------------------------------------------------------------
    |
    | Para acrescentar um idioma: criar `lang/<código>.json` e `lang/<código>/` e incluir o código aqui.
    | O nome do idioma aparece sempre na própria língua (quem não entende a tela ainda reconhece a sua).
    |
    */

    /*
    |--------------------------------------------------------------------------
    | WhatsApp comercial da landing page
    |--------------------------------------------------------------------------
    |
    | Número (só dígitos, com o DDI, ex.: 5511999998888) para quem quer conversar antes de testar. Vazio: a landing
    | não mostra o botão "Falar no WhatsApp".
    |
    */

    'sales_whatsapp' => env('NAHALFLOW_SALES_WHATSAPP'),

    'locales' => [
        'pt_BR' => 'Português',
        'es' => 'Español',
    ],

    'default_locale' => 'pt_BR',

    /*
    |--------------------------------------------------------------------------
    | Países atendidos
    |--------------------------------------------------------------------------
    |
    | O nome do país é traduzido com `__()`. Cada país define idioma padrão, moeda (ISO 4217), DDI, fuso padrão e o
    | formato do telefone (máscara do Alpine `x-mask`, em que 9 é um dígito, e um exemplo). `phone_formats` lista os
    | formatos aceitos do número nacional (sem o DDI); a quantidade de 9 de cada um é um tamanho válido e o primeiro
    | que tiver o tamanho do número é usado para exibir (ver `App\Support\Phone`). Opcionais: `phone_ninth_digit` (Brasil:
    | celular vale com e sem o nono dígito) e `phone_legacy_prefix` (México: o WhatsApp pode trazer o "1" antigo).
    | Acrescentar um país é só configuração (e a bandeira em `components/flag.blade.php`).
    | `currency` é a moeda da assinatura do NahalFlow; `local_currency` e `money_decimals` são a moeda e as casas
    | decimais dos valores que o prestador cobra dos clientes dele (orçamentos, financeiro, catálogo).
    |
    */

    'countries' => [
        'BR' => [
            'name' => 'Brasil',
            'locale' => 'pt_BR',
            'currency' => 'BRL',
            'local_currency' => 'BRL',
            'money_decimals' => 2,
            'dial_code' => '+55',
            'timezone' => 'America/Sao_Paulo',
            'phone_mask' => '(99) 99999-9999',
            'phone_example' => '(19) 99876-5432',
            'id_document' => 'CPF',
            'phone_formats' => ['(99) 99999-9999', '(99) 9999-9999'],
            'phone_ninth_digit' => true,
        ],
        'MX' => [
            'name' => 'México',
            'locale' => 'es',
            'currency' => 'USD',
            'local_currency' => 'MXN',
            'money_decimals' => 2,
            'dial_code' => '+52',
            'timezone' => 'America/Mexico_City',
            'phone_mask' => '99 9999 9999',
            'phone_example' => '55 1234 5678',
            'id_document' => 'CURP',
            'phone_formats' => ['99 9999 9999'],
            'phone_legacy_prefix' => '1',
        ],
        'CO' => [
            'name' => 'Colômbia',
            'locale' => 'es',
            'currency' => 'USD',
            'local_currency' => 'COP',
            'money_decimals' => 0,
            'dial_code' => '+57',
            'timezone' => 'America/Bogota',
            'phone_mask' => '999 999 9999',
            'phone_example' => '300 123 4567',
            'id_document' => 'Cédula',
            'phone_formats' => ['999 999 9999'],
        ],
        'ES' => [
            'name' => 'Espanha',
            'locale' => 'es',
            'currency' => 'EUR',
            'local_currency' => 'EUR',
            'money_decimals' => 2,
            'dial_code' => '+34',
            'timezone' => 'Europe/Madrid',
            'phone_mask' => '999 99 99 99',
            'phone_example' => '612 34 56 78',
            'id_document' => 'DNI/NIE',
            'phone_formats' => ['999 99 99 99'],
        ],
    ],

    'default_country' => 'BR',

    /*
    |--------------------------------------------------------------------------
    | Templates do WhatsApp
    |--------------------------------------------------------------------------
    |
    | Mensagens prontas, aprovadas pela Meta, para falar com o cliente fora da janela de 24 h. Cada template
    | é registrado na Meta (manualmente) com o mesmo nome em cada idioma; o texto aqui precisa ser idêntico ao
    | aprovado. "{{1}}", "{{2}}"... são os parâmetros, na ordem. O envio usa o idioma do assistente da
    | organização; "whatsapp_template_languages" traduz o idioma do sistema para o código de idioma da Meta.
    |
    */

    'whatsapp_template_languages' => [
        'pt_BR' => 'pt_BR',
        'es' => 'es',
    ],

    'whatsapp_templates' => [
        'retomar_conversa' => [
            'pt_BR' => 'Olá! Aqui é da {{1}}. Podemos continuar nossa conversa? É só responder esta mensagem.',
            'es' => '¡Hola! Te escribimos de {{1}}. ¿Seguimos con nuestra conversación? Solo responde este mensaje.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Páginas legais (Política de Privacidade e Termos de Uso)
    |--------------------------------------------------------------------------
    |
    | "version" identifica o texto em vigor e é gravado na aceitação do cadastro: ao mudar o texto das páginas
    | (resources/views/legal), troque a versão e a data. "updated_at" é a data mostrada no topo (AAAA-MM-DD).
    |
    */

    'legal' => [
        'version' => '2026-12-16',
        'updated_at' => '2026-12-16',
    ],

];
