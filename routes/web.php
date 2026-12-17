<?php

use App\Http\Controllers\Admin\AdminLoginController;
use App\Http\Controllers\Admin\CostController as AdminCostController;
use App\Http\Controllers\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\LogController as AdminLogController;
use App\Http\Controllers\Admin\OrganizationController as AdminOrganizationController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\BillingPortalController;
use App\Http\Controllers\DataExportController;
use App\Http\Controllers\LandingPageController;
use App\Http\Controllers\LegalPageController;
use App\Http\Controllers\MessageMediaController;
use App\Http\Controllers\ServiceOrderPhotoController;
use App\Http\Controllers\SignOutController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SocialAuthController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\SubscriptionCheckoutController;
use App\Http\Controllers\WhatsAppWebhookController;
use App\Http\Middleware\EnsureBusinessProfileIsComplete;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\VerifyStripeSignature;
use App\Http\Middleware\VerifyWhatsAppSignature;
use App\Support\Auth\SocialProviders;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Cashier\Http\Controllers\PaymentController;

/*
|--------------------------------------------------------------------------
| NahalFlow — fase de interface
|--------------------------------------------------------------------------
|
| Telas Livewire do aplicativo (componentes de página em resources/views/pages)
| e os endpoints do WhatsApp.
|
*/

/*
| Domínios: com LANDING_DOMAIN e APP_DOMAIN no .env (servidor), a landing, as páginas legais e o sitemap respondem
| só no domínio do site (nahalflow.com) e o aplicativo só no do painel (dashboard.nahalflow.com). Sem eles (máquina
| local e testes), tudo responde no mesmo endereço.
*/
$landingDomain = config('nahalflow.domains.landing');
$appDomain = config('nahalflow.domains.app');
$splitDomains = filled($landingDomain) && filled($appDomain);

$landingRoutes = function () {
    // Landing page pública em português (/) e espanhol (/es); quem já entrou vai ao Início.
    Route::get('/', [LandingPageController::class, 'portuguese'])->name('landing');
    Route::get('/es', [LandingPageController::class, 'spanish'])->name('landing.es');

    // Buscadores: mapa do site (sem o admin) e robots.txt
    Route::get('/sitemap.xml', [SitemapController::class, 'sitemap'])->name('sitemap');
    Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');

    // Política de Privacidade e Termos de Uso: públicas (visitante e quem já entrou), em português ou espanhol (?idioma=es)
    Route::get('/privacidade', [LegalPageController::class, 'privacy'])->name('privacidade');
    Route::get('/termos', [LegalPageController::class, 'terms'])->name('termos');
};

$appRoutes = function () {

    // Entrada, cadastro e senha (layout sem navegação): só para quem ainda não entrou
    Route::middleware('guest')->group(function () {
        Route::view('/boas-vindas', 'boas-vindas')->name('boas-vindas');
        Route::livewire('/entrar', 'pages::auth.login')->name('entrar');
        Route::livewire('/cadastro', 'pages::auth.register')->name('cadastro');
        Route::livewire('/recuperar-senha', 'pages::auth.forgot-password')->name('senha.recuperar');
        Route::livewire('/redefinir-senha/{token}', 'pages::auth.reset-password')->name('senha.redefinir');

        // Login social: provedor sem credencial no .env responde 404 (o botão também some)
        Route::get('/entrar/{provider}', [SocialAuthController::class, 'redirect'])->whereIn('provider', SocialProviders::supported())->middleware('throttle:social-login')->name('entrar.social');
    });

    // Retorno do login social: serve para entrar e também para ligar outra conta a quem já entrou ("Como você entra").
    // Quem já entrou sem ter pedido para ligar volta ao Início, como no grupo guest.
    Route::get('/entrar/{provider}/retorno', [SocialAuthController::class, 'callback'])->whereIn('provider', SocialProviders::supported())->middleware('throttle:social-login')->name('entrar.social.retorno');
    // A Apple devolve a pessoa por POST (form_post); fora do CSRF só esta rota (bootstrap/app.php), protegida pelo nonce.
    Route::post('/entrar/apple/retorno', [SocialAuthController::class, 'callback'])->defaults('provider', 'apple')->middleware('throttle:social-login')->name('entrar.social.retorno.apple');

    // Sair da conta (botão do menu lateral; as telas "Mais" e "Configurações" usam a ação Livewire)
    Route::post('/sair', SignOutController::class)->middleware('auth')->name('sair');

    // Quem entrou pelo Google/Facebook/Apple conta sobre o negócio antes de usar o resto
    Route::livewire('/complete-seu-cadastro', 'pages::auth.complete-profile')->middleware(['auth', 'auth.session'])->name('cadastro.completar');

    // Áreas internas: exigem login e o cadastro do negócio completo. `auth.session` tira da conta os outros aparelhos
    // quando a senha é trocada.
    Route::middleware(['auth', 'auth.session', EnsureBusinessProfileIsComplete::class])->group(function () {
        Route::livewire('/entrevista', 'pages::interview')->name('entrevista');

        Route::livewire('/inicio', 'pages::home')->name('inicio');

        // Botão "Assinar": leva à página de pagamento do Stripe (a confirmação chega só pelos webhooks)
        Route::post('/assinar', SubscriptionCheckoutController::class)->middleware('throttle:10,1')->name('assinatura.iniciar');

        // Meu plano: situação, uso do mês, próxima cobrança; trocar cartão e cancelar na página do Stripe
        Route::livewire('/meu-plano', 'pages::more.plan')->name('meu-plano');
        Route::post('/meu-plano/trocar-cartao', [BillingPortalController::class, 'changeCard'])->middleware('throttle:10,1')->name('meu-plano.trocar-cartao');
        Route::post('/meu-plano/cancelar', [BillingPortalController::class, 'cancel'])->middleware('throttle:10,1')->name('meu-plano.cancelar');

        // Direitos do titular (LGPD/RGPD): baixar uma cópia dos dados da organização
        Route::post('/meus-dados/baixar', DataExportController::class)->middleware('throttle:5,1')->name('meus-dados.baixar');

        // Conexão do número do WhatsApp (Embedded Signup da Meta)
        Route::livewire('/whatsapp', 'pages::whatsapp.connect')->name('whatsapp.conexao');

        Route::livewire('/mensagens', 'pages::messages')->name('mensagens.index');
        Route::livewire('/mensagens/{conversation}', 'pages::messages')->whereNumber('conversation')->name('mensagens.show');
        Route::get('/mensagens/arquivos/{message}', MessageMediaController::class)->whereNumber('message')->name('mensagens.arquivo');

        Route::livewire('/clientes', 'pages::clients.index')->name('clientes.index');
        Route::livewire('/clientes/novo', 'pages::clients.form')->name('clientes.create');
        Route::livewire('/clientes/{client}', 'pages::clients.show')->whereNumber('client')->name('clientes.show');
        Route::livewire('/clientes/{client}/editar', 'pages::clients.form')->whereNumber('client')->name('clientes.edit');

        Route::livewire('/servicos', 'pages::catalog.index')->name('servicos.index');
        Route::livewire('/servicos/novo', 'pages::catalog.service-form')->name('servicos.create');
        Route::livewire('/servicos/importar', 'pages::catalog.import')->name('servicos.importar');
        Route::livewire('/servicos/{service}/editar', 'pages::catalog.service-form')->whereNumber('service')->name('servicos.edit');
        Route::livewire('/servicos/produtos/novo', 'pages::catalog.product-form')->name('servicos.produtos.create');
        Route::livewire('/servicos/produtos/{product}/editar', 'pages::catalog.product-form')->whereNumber('product')->name('servicos.produtos.edit');

        Route::livewire('/orcamentos', 'pages::quotes.index')->name('orcamentos.index');
        Route::livewire('/orcamentos/novo', 'pages::quotes.form')->name('orcamentos.create');
        Route::livewire('/orcamentos/{quote}', 'pages::quotes.show')->whereNumber('quote')->name('orcamentos.show');
        Route::livewire('/orcamentos/{quote}/editar', 'pages::quotes.form')->whereNumber('quote')->name('orcamentos.edit');

        Route::livewire('/agenda', 'pages::agenda.index')->name('agenda.index');
        Route::livewire('/agenda/novo', 'pages::agenda.form')->name('agenda.create');
        Route::livewire('/agenda/horarios', 'pages::agenda.hours')->name('agenda.hours');
        Route::livewire('/agenda/{appointment}', 'pages::agenda.show')->whereNumber('appointment')->name('agenda.show');
        Route::livewire('/agenda/{appointment}/editar', 'pages::agenda.form')->whereNumber('appointment')->name('agenda.edit');

        Route::livewire('/ordens-de-servico', 'pages::service-orders.index')->name('ordens-de-servico.index');
        Route::livewire('/ordens-de-servico/nova', 'pages::service-orders.form')->name('ordens-de-servico.create');
        Route::livewire('/ordens-de-servico/{serviceOrder}', 'pages::service-orders.show')->whereNumber('serviceOrder')->name('ordens-de-servico.show');
        Route::livewire('/ordens-de-servico/{serviceOrder}/editar', 'pages::service-orders.form')->whereNumber('serviceOrder')->name('ordens-de-servico.edit');
        Route::get('/ordens-de-servico/{serviceOrder}/fotos/{photo}', ServiceOrderPhotoController::class)->whereNumber(['serviceOrder', 'photo'])->name('ordens-de-servico.foto');

        // Financeiro: o mês (entrou, gastei, falta receber) e os gastos anotados pelo prestador
        Route::livewire('/financeiro', 'pages::finance.index')->name('financeiro.index');
        Route::livewire('/financeiro/gastos/novo', 'pages::finance.expense-form')->name('financeiro.gastos.create');
        Route::livewire('/financeiro/gastos/{expense}/editar', 'pages::finance.expense-form')->whereNumber('expense')->name('financeiro.gastos.edit');

        // Relatórios: como o negócio está indo no mês
        Route::livewire('/relatorios', 'pages::reports.index')->name('relatorios.index');

        // Ensine seu assistente: o que ele sabe, o que falta, ensinar falando e testar as respostas
        Route::livewire('/conhecimento', 'pages::knowledge')->name('conhecimento');

        // Mais: perfil, assistente, configurações e ajuda
        Route::livewire('/mais', 'pages::more.index')->name('mais');
        Route::livewire('/mais/perfil', 'pages::more.profile')->name('mais.perfil');
        Route::livewire('/mais/como-voce-entra', 'pages::more.sign-in-methods')->name('mais.acesso');
        Route::get('/mais/como-voce-entra/{provider}/ligar', [SocialAuthController::class, 'connect'])->whereIn('provider', SocialProviders::supported())->name('mais.acesso.ligar');
        Route::livewire('/mais/assistente', 'pages::more.assistant')->name('mais.assistente');
        Route::livewire('/mais/configuracoes', 'pages::more.settings')->name('mais.configuracoes');
        Route::livewire('/mais/ajuda', 'pages::more.help')->name('mais.ajuda');

        // Ficha de triagem: o que o assistente pergunta aos novos clientes antes de passar para o prestador
        Route::livewire('/mais/triagem', 'pages::triage.index')->name('triagem.index');
        Route::livewire('/mais/triagem/nova', 'pages::triage.form')->name('triagem.create');
        Route::livewire('/mais/triagem/{script}/editar', 'pages::triage.form')->whereNumber('script')->name('triagem.edit');
    });

    // Webhook único do WhatsApp (Cloud API) para todos os números conectados
    Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('webhooks.whatsapp.verify');
    Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive'])
        ->middleware(VerifyWhatsAppSignature::class)
        ->name('webhooks.whatsapp.receive');

    // Stripe: avisos de pagamento (só eles confirmam a cobrança) e a página do Cashier para confirmar um pagamento
    Route::post('/stripe/webhook', [StripeWebhookController::class, 'handleWebhook'])
        ->middleware(VerifyStripeSignature::class)
        ->name('cashier.webhook');
    Route::get('/stripe/payment/{id}', [PaymentController::class, 'show'])->name('cashier.payment');

    // Área administrativa: caminho secreto do .env (ADMIN_PATH; sem ele, não existe). Quem não é admin recebe 404.
    if (filled(config('admin.path'))) {
        Route::prefix(config('admin.path'))->name('admin.')->group(function () {
            Route::middleware(EnsureUserIsAdmin::class.':guest')->group(function () {
                Route::get('/entrar', [AdminLoginController::class, 'create'])->name('entrar');
                Route::post('/entrar', [AdminLoginController::class, 'store'])->name('entrar.enviar');
            });

            Route::middleware(EnsureUserIsAdmin::class)->group(function () {
                Route::get('/', AdminDashboardController::class)->name('inicio');
                Route::post('/sair', [AdminLoginController::class, 'destroy'])->name('sair');

                Route::get('/clientes', [AdminOrganizationController::class, 'index'])->name('clientes.index');
                Route::get('/clientes/{organization}', [AdminOrganizationController::class, 'show'])->whereNumber('organization')->name('clientes.show');
                Route::post('/clientes/{organization}/estender-teste', [AdminOrganizationController::class, 'extendTrial'])->name('clientes.estender-teste');
                Route::post('/clientes/{organization}/pausar', [AdminOrganizationController::class, 'pause'])->name('clientes.pausar');
                Route::post('/clientes/{organization}/reativar', [AdminOrganizationController::class, 'reactivate'])->name('clientes.reativar');

                Route::get('/pagamentos', AdminPaymentController::class)->name('pagamentos.index');
                Route::get('/custos', AdminCostController::class)->name('custos.index');

                Route::get('/cupons', [AdminCouponController::class, 'index'])->name('cupons.index');
                Route::get('/cupons/novo', [AdminCouponController::class, 'create'])->name('cupons.create');
                Route::post('/cupons', [AdminCouponController::class, 'store'])->name('cupons.store');
                Route::post('/cupons/{coupon}/desativar', [AdminCouponController::class, 'deactivate'])->whereNumber('coupon')->name('cupons.desativar');
                Route::post('/cupons/{coupon}/reativar', [AdminCouponController::class, 'activate'])->whereNumber('coupon')->name('cupons.reativar');

                Route::get('/logs', [AdminLogController::class, 'errors'])->name('logs.erros');
                Route::get('/logs/auditoria', [AdminLogController::class, 'audit'])->name('logs.auditoria');
                Route::get('/logs/webhooks', [AdminLogController::class, 'webhooks'])->name('logs.webhooks');
                Route::get('/logs/pedidos-de-dados', [AdminLogController::class, 'dataRequests'])->name('logs.pedidos');
            });
        });
    }

    // Página mostrada pelo service worker quando não há conexão
    Route::view('/offline', 'offline')->name('offline');

    // Vitrine de componentes (somente ambiente local e testes)
    if (app()->environment(['local', 'testing'])) {
        Route::livewire('/ui', 'pages::ui')->name('ui');
    }
};

if ($splitDomains) {
    Route::domain($landingDomain)->group(function () use ($landingRoutes, $appDomain) {
        $landingRoutes();

        // Endereço do aplicativo aberto no domínio do site (ex.: nahalflow.com/entrar): leva ao painel.
        Route::get('/{path}', fn (Request $request, string $path) => redirect()->away(
            $request->getScheme().'://'.$appDomain.'/'.$path.($request->getQueryString() ? '?'.$request->getQueryString() : ''),
            301,
        ))->where('path', '.*');
    });

    Route::domain($appDomain)->group(function () use ($appRoutes) {
        // Raiz do painel: Início (quem não entrou vai para a entrada).
        Route::redirect('/', '/inicio');
        Route::get('/robots.txt', [SitemapController::class, 'robotsForApp'])->name('robots.app');

        $appRoutes();
    });
} else {
    $landingRoutes();
    $appRoutes();
}
