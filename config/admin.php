<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Área administrativa
    |--------------------------------------------------------------------------
    |
    | Caminho secreto do admin (ex.: "painel-7f3k"). Sem ADMIN_PATH no .env o admin não existe (nenhuma rota).
    | Não há link para ele no app, na landing page, no sitemap nem no robots.txt.
    |
    | Pode entrar quem tem `users.is_admin` ou o e-mail em ADMIN_EMAILS (separados por vírgula).
    | Quem não é admin recebe 404, como se a página não existisse.
    |
    */

    'path' => trim((string) env('ADMIN_PATH', ''), '/'),

    'emails' => array_values(array_filter(array_map(
        fn (string $email): string => mb_strtolower(trim($email)),
        explode(',', (string) env('ADMIN_EMAILS', '')),
    ))),

    // Tentativas de entrada erradas por minuto (por e-mail + IP) antes de pedir para esperar.
    'login_max_attempts' => 5,

];
