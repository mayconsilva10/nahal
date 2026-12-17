<?php

use App\Http\Middleware\RememberCouponCode;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Webhooks vêm de serviços externos, validados por assinatura própria. O retorno da Apple chega por POST
        // de outro site e é conferido pelo nonce do login (cookie criptografado).
        // Idioma das telas: o do usuário que entrou ou, para visitantes, o do navegador.
        $middleware->web(append: [SetLocale::class, RememberCouponCode::class]);

        $middleware->validateCsrfTokens(except: ['webhooks/*', 'stripe/webhook', 'entrar/apple/retorno']);

        // Túnel local (cloudflared) repassa as requisições HTTPS: confia no cabeçalho X-Forwarded-Proto vindo da própria máquina.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);

        // Quem não entrou vai para a tela de entrada; quem já entrou e abre a entrada vai ao Início.
        $middleware->redirectGuestsTo(fn () => route('entrar'));
        $middleware->redirectUsersTo(fn () => route('inicio'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
