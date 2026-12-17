<?php

namespace App\Providers;

use App\Models\Organization;
use App\Support\Ai\AiContext;
use App\Support\Ai\AiProvider;
use App\Support\Ai\GeminiProvider;
use App\Support\ConversationInbox;
use App\Support\Demo\AppointmentRepository;
use App\Support\Demo\AssistantSettingsRepository;
use App\Support\Demo\BusinessRepository;
use App\Support\Demo\ClientRepository;
use App\Support\Demo\ConversationRepository;
use App\Support\Demo\DemoQuoteRecipients;
use App\Support\Demo\ExpenseRepository;
use App\Support\Demo\InterviewRepository;
use App\Support\Demo\PaymentRepository;
use App\Support\Demo\ProductRepository;
use App\Support\Demo\QuoteRepository;
use App\Support\Demo\ServiceOrderRepository;
use App\Support\Demo\ServiceRepository;
use App\Support\Demo\TriageScriptRepository;
use App\Support\Live\CurrentOrganization;
use App\Support\Live\LiveAppointmentRepository;
use App\Support\Live\LiveAssistantSettingsRepository;
use App\Support\Live\LiveBusinessRepository;
use App\Support\Live\LiveClientRepository;
use App\Support\Live\LiveExpenseRepository;
use App\Support\Live\LiveInterviewRepository;
use App\Support\Live\LivePaymentRepository;
use App\Support\Live\LiveProductRepository;
use App\Support\Live\LiveQuoteRecipients;
use App\Support\Live\LiveQuoteRepository;
use App\Support\Live\LiveServiceOrderRepository;
use App\Support\Live\LiveServiceRepository;
use App\Support\Live\LiveTriageScriptRepository;
use App\Support\QuoteRecipients;
use App\Support\UsageMeter;
use App\Support\WhatsApp\CloudApiClient;
use App\Support\WhatsApp\EmptyConversationInbox;
use App\Support\WhatsApp\LiveConversationInbox;
use App\Support\WhatsApp\MessageSender;
use Carbon\Carbon;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Laravel\Cashier\Cashier;
use Livewire\Livewire;
use SocialiteProviders\Apple\Provider as AppleProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // As rotas do Stripe ficam em routes/web.php: o webhook usa o StripeWebhookController do ServiceFlow.
        Cashier::ignoreRoutes();

        $this->app->bind(AiProvider::class, fn (): AiProvider => match (config('services.ai.provider')) {
            'gemini' => new GeminiProvider(
                config('services.gemini.key'),
                config('services.gemini.model'),
                $this->app->make(AiContext::class),
                $this->app->make(UsageMeter::class),
            ),
            default => throw new InvalidArgumentException('Provedor de IA desconhecido: '.config('services.ai.provider')),
        });

        $this->app->bind(CloudApiClient::class, fn (): CloudApiClient => new CloudApiClient(
            (string) config('services.whatsapp.graph_api_version'),
        ));

        $this->app->scoped(CurrentOrganization::class);

        $this->app->scoped(AiContext::class);

        // Número conectado: conversas reais. Organização real sem número: caixa vazia (nunca a demonstração).
        // Só sem organização real (modo real desligado, testes da demonstração) aparecem as conversas fictícias.
        $this->app->scoped(ConversationInbox::class, function (): ConversationInbox {
            $currentOrganization = $this->app->make(CurrentOrganization::class);
            $account = $currentOrganization->account();

            if ($account !== null) {
                return new LiveConversationInbox($account, $this->app->make(MessageSender::class));
            }

            return $currentOrganization->get() === null
                ? $this->app->make(ConversationRepository::class)
                : new EmptyConversationInbox;
        });

        $this->bindLiveRepository(BusinessRepository::class, LiveBusinessRepository::class);
        $this->bindLiveRepository(InterviewRepository::class, LiveInterviewRepository::class);
        $this->bindLiveRepository(ServiceRepository::class, LiveServiceRepository::class);
        $this->bindLiveRepository(ProductRepository::class, LiveProductRepository::class);
        $this->bindLiveRepository(AssistantSettingsRepository::class, LiveAssistantSettingsRepository::class);
        $this->bindLiveRepository(TriageScriptRepository::class, LiveTriageScriptRepository::class);
        $this->bindLiveRepository(QuoteRepository::class, LiveQuoteRepository::class);
        $this->bindLiveRepository(QuoteRecipients::class, LiveQuoteRecipients::class, DemoQuoteRecipients::class);
        $this->bindLiveRepository(ClientRepository::class, LiveClientRepository::class);
        $this->bindLiveRepository(ServiceOrderRepository::class, LiveServiceOrderRepository::class);
        $this->bindLiveRepository(AppointmentRepository::class, LiveAppointmentRepository::class);
        $this->bindLiveRepository(PaymentRepository::class, LivePaymentRepository::class);
        $this->bindLiveRepository(ExpenseRepository::class, LiveExpenseRepository::class);
    }

    /**
     * Usa a versão gravada no banco quando há organização real; senão, o repositório da demonstração.
     *
     * @param  class-string  $demo
     * @param  class-string  $live
     * @param  class-string|null  $demoImplementation  Classe da demonstração, quando $demo é uma interface.
     */
    private function bindLiveRepository(string $demo, string $live, ?string $demoImplementation = null): void
    {
        $this->app->scoped($demo, function () use ($demo, $live, $demoImplementation): object {
            $organization = $this->app->make(CurrentOrganization::class)->get();

            return $organization === null
                ? $this->app->build($demoImplementation ?? $demo)
                : $this->app->make($live, ['organization' => $organization]);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Carbon::setLocale(config('app.locale'));

        Cashier::useCustomerModel(Organization::class);

        $this->configurePasswordResetEmail();
        $this->configureAuthSecurity();

        // Entrar com a Apple (socialiteproviders/apple); Google e Facebook são nativos do Socialite.
        Event::listen(function (SocialiteWasCalled $event): void {
            $event->extendSocialite('apple', AppleProvider::class);
        });
    }

    /**
     * Limite de idas e voltas ao Google/Facebook/Apple por aparelho e, nas ações Livewire, a mesma conferência
     * de senha trocada das páginas (`auth.session`): quem trocou a senha tira os outros aparelhos da conta.
     */
    private function configureAuthSecurity(): void
    {
        RateLimiter::for('social-login', fn (Request $request): Limit => Limit::perMinute(20)->by($request->ip()));

        Livewire::addPersistentMiddleware([AuthenticateSession::class]);
    }

    /**
     * Link de "Esqueci minha senha": e-mail simples, no idioma da pessoa (`User::preferredLocale()`).
     */
    private function configurePasswordResetEmail(): void
    {
        ResetPassword::toMailUsing(function (object $notifiable, string $token): MailMessage {
            $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

            return (new MailMessage)
                ->subject(__('Crie uma nova senha'))
                ->greeting(__('Olá!'))
                ->line(__('Recebemos um pedido para criar uma nova senha para a sua conta.'))
                ->action(__('Criar nova senha'), route('senha.redefinir', [
                    'token' => $token,
                    'email' => $notifiable->getEmailForPasswordReset(),
                ]))
                ->line(__('Este link vale por :minutes minutos.', ['minutes' => $minutes]))
                ->line(__('Se não foi você que pediu, é só ignorar este e-mail. Sua senha continua a mesma.'))
                ->salutation(__('Até logo, equipe :app', ['app' => config('app.name')]));
        });
    }
}
