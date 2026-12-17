<?php

namespace Tests\Feature;

use App\Enums\PlanPauseReason;
use App\Models\Organization;
use App\Models\User;
use App\Support\Billing\BillingPortal;
use App\Support\Billing\ConversationUsage;
use App\Support\Billing\SubscriptionCheckout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class PlanPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'billing.prices.BRL.stripe_price' => 'price_brl_test',
            'billing.prices.USD.stripe_price' => 'price_usd_test',
            'billing.prices.EUR.stripe_price' => 'price_eur_test',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_trial_shows_days_left_price_and_the_subscribe_button(): void
    {
        Carbon::setTestNow('2026-12-01 09:00:00');
        $organization = Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn($organization);

        Carbon::setTestNow('2026-12-06 09:00:00');
        $this->get(route('meu-plano'))
            ->assertOk()
            ->assertSee('data-plan-status="trial"', false)
            ->assertSee('Teste grátis — faltam 9 dias')
            ->assertSee('R$ 69 por mês')
            ->assertSee('Só quando você assinar')
            ->assertSee('data-plan-action="subscribe"', false)
            ->assertSee(route('assinatura.iniciar'))
            ->assertDontSee('data-plan-action="change-card"', false)
            ->assertDontSee('data-plan-action="cancel"', false);
    }

    public function test_active_plan_shows_next_charge_in_the_customer_currency_and_the_change_card_button(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $organization = Organization::factory()->active()->create([
            'country' => 'CO',
            'currency' => 'USD',
            'billing_cycle_started_at' => '2026-12-05 10:00:00',
            'stripe_id' => 'cus_test_123',
        ]);
        $this->subscribe($organization);
        $this->signIn($organization);

        $this->get(route('meu-plano'))
            ->assertOk()
            ->assertSee('data-plan-status="active"', false)
            ->assertSee('Seu assistente está respondendo no WhatsApp.')
            ->assertSee('US$ 14 por mês')
            ->assertSee('Próxima cobrança')
            ->assertSee('05/01/2027')
            ->assertSee('data-plan-action="change-card"', false)
            ->assertSee('Trocar cartão')
            ->assertSee('data-plan-action="cancel"', false)
            ->assertDontSee('data-plan-action="subscribe"', false);
    }

    public function test_cancelled_plan_shows_when_it_ends_and_hides_the_cancel_button(): void
    {
        Carbon::setTestNow('2026-12-10 09:00:00');
        $organization = Organization::factory()->active()->create(['country' => 'BR', 'currency' => 'BRL', 'stripe_id' => 'cus_test_123']);
        $this->subscribe($organization, ['ends_at' => '2027-01-05 10:00:00']);
        $this->signIn($organization);

        $this->get(route('meu-plano'))
            ->assertOk()
            ->assertSee('Seu plano termina em')
            ->assertSee('05/01/2027')
            ->assertDontSee('data-plan-action="cancel"', false);
    }

    public function test_paused_plan_shows_the_reason_and_the_pay_button_without_the_top_banner(): void
    {
        $organization = Organization::factory()->paused(PlanPauseReason::PaymentFailed)->create(['country' => 'ES', 'currency' => 'EUR']);
        $this->signIn($organization);

        $this->get(route('meu-plano'))
            ->assertOk()
            ->assertSee('data-plan-status="paused"', false)
            ->assertSee('Pausado')
            ->assertSee('Não conseguimos receber seu pagamento. O assistente parou de responder.')
            ->assertSee('14 € por mês')
            ->assertSee('data-plan-action="reactivate"', false)
            ->assertSee('Pagar e reativar')
            ->assertDontSee('data-plan-paused=', false);
    }

    public function test_ended_trial_shows_as_paused(): void
    {
        Carbon::setTestNow('2026-12-01 09:00:00');
        $organization = Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn($organization);

        Carbon::setTestNow('2026-12-20 09:00:00');
        $this->get(route('meu-plano'))
            ->assertOk()
            ->assertSee('data-plan-status="paused"', false)
            ->assertSee('Seu teste grátis acabou. O assistente parou de responder.');
    }

    public function test_usage_shows_conversations_of_the_month_with_a_bar(): void
    {
        $organization = Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn($organization);
        $this->partialMock(ConversationUsage::class, function (MockInterface $mock): void {
            $mock->shouldReceive('count')->andReturn(120);
        });

        $this->get(route('meu-plano'))
            ->assertOk()
            ->assertSee('120 de 300 conversas')
            ->assertSee('data-plan-usage="ok"', false)
            ->assertSee('aria-valuenow="120"', false)
            ->assertSee('width: 40%', false);
    }

    public function test_usage_over_the_limit_keeps_the_bar_full_and_says_the_assistant_keeps_answering(): void
    {
        $organization = Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn($organization);
        $this->partialMock(ConversationUsage::class, function (MockInterface $mock): void {
            $mock->shouldReceive('count')->andReturn(320);
        });

        $this->get(route('meu-plano'))
            ->assertOk()
            ->assertSee('320 de 300 conversas')
            ->assertSee('data-plan-usage="over"', false)
            ->assertSee('width: 100%', false)
            ->assertSee('Passou do limite, mas o assistente continua respondendo.');
    }

    public function test_page_renders_in_spanish(): void
    {
        Carbon::setTestNow('2026-12-01 09:00:00');
        $organization = Organization::factory()->create(['country' => 'MX', 'currency' => 'USD']);
        $this->signIn(User::factory()->for($organization)->create(['locale' => 'es']));

        Carbon::setTestNow('2026-12-06 09:00:00');
        $this->get(route('meu-plano'))
            ->assertOk()
            ->assertSee('Mi plan')
            ->assertSee('Prueba gratis — faltan 9 días')
            ->assertSee('al mes')
            ->assertSee('Suscribirme')
            ->assertSee('Conversaciones de este mes')
            ->assertDontSee('Teste grátis');
    }

    public function test_each_organization_sees_only_its_own_plan(): void
    {
        $paused = Organization::factory()->paused()->create(['country' => 'BR', 'currency' => 'BRL']);
        $trial = Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn($trial);

        $this->get(route('meu-plano'))
            ->assertOk()
            ->assertSee('data-plan-status="trial"', false)
            ->assertDontSee('data-plan-status="paused"', false);

        $this->signIn($paused);
        $this->get(route('meu-plano'))->assertOk()->assertSee('data-plan-status="paused"', false);
    }

    public function test_change_card_opens_the_stripe_page_of_the_signed_in_organization(): void
    {
        Organization::factory()->active()->create(['stripe_id' => 'cus_other']);
        $organization = Organization::factory()->active()->create(['stripe_id' => 'cus_test_123']);
        $this->subscribe($organization);
        $this->signIn($organization);

        $this->partialMock(BillingPortal::class, function (MockInterface $mock) use ($organization): void {
            $mock->shouldReceive('changeCardUrl')
                ->once()
                ->withArgs(fn (Organization $given, string $locale): bool => $given->is($organization) && $locale === 'pt_BR')
                ->andReturn('https://billing.stripe.com/p/session/test_card');
        });

        $this->post(route('meu-plano.trocar-cartao'))
            ->assertStatus(303)
            ->assertRedirect('https://billing.stripe.com/p/session/test_card');
    }

    public function test_cancel_opens_the_stripe_cancel_page(): void
    {
        $organization = Organization::factory()->active()->create(['stripe_id' => 'cus_test_123']);
        $this->subscribe($organization);
        $this->signIn($organization);

        $this->partialMock(BillingPortal::class, function (MockInterface $mock): void {
            $mock->shouldReceive('cancelUrl')->once()->andReturn('https://billing.stripe.com/p/session/test_cancel');
        });

        $this->post(route('meu-plano.cancelar'))->assertRedirect('https://billing.stripe.com/p/session/test_cancel');
    }

    public function test_change_card_without_subscription_goes_back_with_a_notice(): void
    {
        $organization = Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn($organization);

        $this->post(route('meu-plano.trocar-cartao'))->assertRedirect(route('meu-plano', ['aviso' => 'indisponivel']));
        $this->get(route('meu-plano', ['aviso' => 'indisponivel']))
            ->assertOk()
            ->assertSee('Não deu para abrir agora. Tente de novo daqui a pouco.');
    }

    public function test_stripe_failure_goes_back_with_a_notice(): void
    {
        $organization = Organization::factory()->active()->create(['stripe_id' => 'cus_test_123']);
        $this->subscribe($organization);
        $this->signIn($organization);

        $this->partialMock(BillingPortal::class, function (MockInterface $mock): void {
            $mock->shouldReceive('changeCardUrl')->once()->andThrow(new RuntimeException('Stripe fora do ar'));
        });

        $this->post(route('meu-plano.trocar-cartao'))->assertRedirect(route('meu-plano', ['aviso' => 'indisponivel']));
    }

    public function test_stripe_pages_use_the_customer_language(): void
    {
        $this->assertSame('pt-BR', SubscriptionCheckout::stripeLocale('pt_BR'));
        $this->assertSame('es', SubscriptionCheckout::stripeLocale('es'));
        $this->assertSame('auto', SubscriptionCheckout::stripeLocale('en'));
    }

    public function test_plan_is_linked_from_more_and_the_sidebar(): void
    {
        $organization = Organization::factory()->active()->create();
        $this->signIn($organization);

        $this->get(route('mais'))
            ->assertOk()
            ->assertSee('data-more-plan', false)
            ->assertSee(route('meu-plano'))
            ->assertSee('Meu plano');
    }

    public function test_guests_cannot_see_the_plan(): void
    {
        $this->get(route('meu-plano'))->assertRedirect(route('entrar'));
        $this->post(route('meu-plano.trocar-cartao'))->assertRedirect(route('entrar'));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function subscribe(Organization $organization, array $attributes = []): void
    {
        $organization->subscriptions()->create([
            'type' => SubscriptionCheckout::SUBSCRIPTION,
            'stripe_id' => 'sub_test_'.$organization->id,
            'stripe_status' => 'active',
            'stripe_price' => 'price_test',
            'quantity' => 1,
            ...$attributes,
        ]);
    }
}
