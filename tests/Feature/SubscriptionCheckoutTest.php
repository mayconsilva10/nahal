<?php

namespace Tests\Feature;

use App\Enums\PlanStatus;
use App\Models\Organization;
use App\Models\User;
use App\Support\Billing\SubscriptionCheckout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class SubscriptionCheckoutTest extends TestCase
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

    public function test_trial_warning_shows_the_subscribe_button(): void
    {
        Carbon::setTestNow('2026-12-01 09:00:00');
        $organization = Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn($organization);

        Carbon::setTestNow('2026-12-12 09:00:00');
        $this->get(route('inicio'))
            ->assertOk()
            ->assertSee('data-subscribe-form', false)
            ->assertSee(route('assinatura.iniciar'), false)
            ->assertSee('Assinar agora');
    }

    public function test_subscribe_button_is_translated_to_spanish(): void
    {
        Carbon::setTestNow('2026-12-01 09:00:00');
        $organization = Organization::factory()->create(['country' => 'ES', 'currency' => 'EUR']);
        $this->signIn(User::factory()->for($organization)->create(['locale' => 'es']));

        Carbon::setTestNow('2026-12-12 09:00:00');
        $this->get(route('inicio'))->assertOk()->assertSee('Suscribirme ahora');
    }

    public function test_subscribe_redirects_to_the_stripe_payment_page(): void
    {
        $organization = Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn($organization);

        $this->mock(SubscriptionCheckout::class, function (MockInterface $mock) use ($organization): void {
            $mock->shouldReceive('hasUnpaidSubscription')->once()->andReturnFalse();
            $mock->shouldReceive('canStart')->once()->andReturnTrue();
            $mock->shouldReceive('start')
                ->once()
                ->withArgs(fn (Organization $given, string $locale): bool => $given->is($organization) && $locale === 'pt_BR')
                ->andReturn('https://checkout.stripe.com/c/pay/cs_test_123');
        });

        $this->post(route('assinatura.iniciar'))
            ->assertStatus(303)
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_123');

        $this->assertSame(PlanStatus::Trial, $organization->fresh()->plan_status);
    }

    public function test_session_uses_card_monthly_price_of_the_currency_and_customer_language(): void
    {
        $brazil = Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']);
        $spain = Organization::factory()->create(['country' => 'ES', 'currency' => 'EUR']);
        $checkout = app(SubscriptionCheckout::class);

        $brazilOptions = $checkout->sessionOptions($brazil, 'pt_BR');
        $this->assertSame('pt-BR', $brazilOptions['locale']);
        $this->assertSame(['card'], $brazilOptions['payment_method_types']);
        $this->assertSame((string) $brazil->id, $brazilOptions['client_reference_id']);
        $this->assertSame($brazil->id, $brazilOptions['subscription_data']['metadata']['organization_id']);
        $this->assertSame('BRL', $brazilOptions['metadata']['currency']);
        $this->assertSame(route('inicio', ['assinatura' => 'enviada']), $brazilOptions['success_url']);
        $this->assertSame(route('inicio', ['assinatura' => 'cancelada']), $brazilOptions['cancel_url']);

        $spainOptions = $checkout->sessionOptions($spain, 'es');
        $this->assertSame('es', $spainOptions['locale']);
        $this->assertSame('EUR', $spainOptions['metadata']['currency']);
        $this->assertSame('auto', $checkout->sessionOptions($spain, 'en')['locale']);
    }

    public function test_organization_without_configured_price_cannot_start(): void
    {
        config(['billing.prices.BRL.stripe_price' => null]);
        $organization = Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn($organization);

        $this->assertFalse(app(SubscriptionCheckout::class)->canStart($organization));

        $this->post(route('assinatura.iniciar'))->assertRedirect(route('inicio', ['assinatura' => 'indisponivel']));
    }

    public function test_organization_that_already_subscribes_goes_back_home(): void
    {
        $organization = Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']);
        $organization->subscriptions()->create([
            'type' => SubscriptionCheckout::SUBSCRIPTION,
            'stripe_id' => 'sub_test_123',
            'stripe_status' => 'active',
            'stripe_price' => 'price_brl_test',
            'quantity' => 1,
        ]);
        $this->signIn($organization);

        $this->post(route('assinatura.iniciar'))->assertRedirect(route('inicio', ['assinatura' => 'ativa']));
        $this->get(route('inicio', ['assinatura' => 'ativa']))->assertOk()->assertSee('Seu plano já está ativo.');
    }

    public function test_stripe_failure_shows_a_friendly_message(): void
    {
        $organization = Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn($organization);

        $this->partialMock(SubscriptionCheckout::class, function (MockInterface $mock): void {
            $mock->shouldReceive('start')->once()->andThrow(new RuntimeException('Stripe fora do ar'));
        });

        $this->post(route('assinatura.iniciar'))->assertRedirect(route('inicio', ['assinatura' => 'indisponivel']));
        $this->get(route('inicio', ['assinatura' => 'indisponivel']))
            ->assertOk()
            ->assertSee('Não deu para abrir o pagamento agora. Tente de novo daqui a pouco.');
    }

    public function test_coming_back_from_payment_only_shows_a_notice_and_does_not_activate_the_plan(): void
    {
        $organization = Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn($organization);

        $this->get(route('inicio', ['assinatura' => 'enviada']))
            ->assertOk()
            ->assertSee('data-checkout-notice="enviada"', false)
            ->assertSee('Pagamento enviado! Assim que for confirmado, seu plano fica ativo.');

        $this->get(route('inicio', ['assinatura' => 'cancelada']))->assertOk()->assertSee('Tudo bem. Você pode assinar quando quiser.');
        $this->get(route('inicio', ['assinatura' => 'qualquer']))->assertOk()->assertDontSee('data-checkout-notice', false);

        $this->assertSame(PlanStatus::Trial, $organization->fresh()->plan_status);
        $this->assertFalse($organization->fresh()->subscribed(SubscriptionCheckout::SUBSCRIPTION));
    }

    public function test_guests_cannot_start_a_subscription(): void
    {
        $this->post(route('assinatura.iniciar'))->assertRedirect(route('entrar'));
    }
}
