<?php

namespace Tests\Feature;

use App\Enums\PlanPauseReason;
use App\Models\Organization;
use App\Models\User;
use App\Support\Billing\SubscriptionCheckout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Mockery\MockInterface;
use Tests\TestCase;

class PlanPausedBannerTest extends TestCase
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

    public function test_payment_failed_banner_shows_the_reason_and_the_reactivate_button(): void
    {
        $organization = Organization::factory()->paused(PlanPauseReason::PaymentFailed)->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn($organization);

        $this->get(route('inicio'))
            ->assertOk()
            ->assertSee('data-plan-paused="payment_failed"', false)
            ->assertSee('Não conseguimos receber seu pagamento. Seu assistente está pausado.')
            ->assertSee('R$ 69')
            ->assertSee('Seus dados estão guardados.')
            ->assertSee('data-reactivate-form', false)
            ->assertSee('Pagar e reativar');
    }

    public function test_subscription_ended_banner_shows_its_reason(): void
    {
        $organization = Organization::factory()->paused(PlanPauseReason::SubscriptionEnded)->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn($organization);

        $this->get(route('inicio'))
            ->assertOk()
            ->assertSee('Seu plano foi encerrado. Seu assistente está pausado.')
            ->assertDontSee('Não conseguimos receber seu pagamento.');
    }

    public function test_ended_trial_shows_the_banner_right_away_before_the_hourly_command(): void
    {
        Carbon::setTestNow('2026-12-01 09:00:00');
        $organization = Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn($organization);

        Carbon::setTestNow('2026-12-16 09:00:00');
        $this->get(route('inicio'))
            ->assertOk()
            ->assertSee('data-plan-paused="trial_ended"', false)
            ->assertSee('Seu teste grátis acabou. Seu assistente está pausado.')
            ->assertDontSee('data-trial-warning', false);
    }

    public function test_banner_appears_at_the_top_of_other_pages_too(): void
    {
        $organization = Organization::factory()->paused()->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn($organization);

        $this->get(route('agenda.index'))->assertOk()->assertSee('data-plan-paused="payment_failed"', false);
        $this->get(route('mais'))->assertOk()->assertSee('Pagar e reativar');
    }

    public function test_banner_is_translated_to_spanish_with_the_price_in_euros(): void
    {
        $organization = Organization::factory()->paused()->create(['country' => 'ES', 'currency' => 'EUR']);
        $this->signIn(User::factory()->for($organization)->create(['locale' => 'es']));

        $this->get(route('inicio'))
            ->assertOk()
            ->assertSee('Tu asistente está en pausa.')
            ->assertSee('14')
            ->assertSee('€', false)
            ->assertSee('Pagar y reactivar')
            ->assertDontSee('Pagar e reativar');
    }

    public function test_active_and_trial_organizations_do_not_see_the_banner(): void
    {
        Carbon::setTestNow('2026-12-01 09:00:00');
        $this->signIn(Organization::factory()->create());
        $this->get(route('inicio'))->assertOk()->assertDontSee('data-plan-paused', false);

        $this->signIn(Organization::factory()->active()->create());
        $this->get(route('inicio'))->assertOk()->assertDontSee('data-plan-paused', false);
    }

    public function test_another_organization_being_paused_does_not_show_the_banner(): void
    {
        Organization::factory()->paused()->create();
        $this->signIn(Organization::factory()->active()->create());

        $this->get(route('inicio'))->assertOk()->assertDontSee('data-plan-paused', false)->assertDontSee('Pagar e reativar');
    }

    public function test_reactivate_with_a_refused_payment_goes_to_the_open_invoice_and_never_creates_a_second_subscription(): void
    {
        $organization = Organization::factory()->paused()->create(['country' => 'BR', 'currency' => 'BRL']);
        $organization->subscriptions()->create([
            'type' => SubscriptionCheckout::SUBSCRIPTION,
            'stripe_id' => 'sub_past_due',
            'stripe_status' => 'past_due',
            'stripe_price' => 'price_brl_test',
            'quantity' => 1,
        ]);
        $this->signIn($organization);

        $this->assertTrue(app(SubscriptionCheckout::class)->hasUnpaidSubscription($organization));
        $this->assertFalse(app(SubscriptionCheckout::class)->canStart($organization));

        $this->partialMock(SubscriptionCheckout::class, function (MockInterface $mock): void {
            $mock->shouldReceive('unpaidInvoiceUrl')->once()->andReturn('https://invoice.stripe.com/i/acct_test/in_test');
            $mock->shouldNotReceive('start');
        });

        $this->post(route('assinatura.iniciar'))
            ->assertStatus(303)
            ->assertRedirect('https://invoice.stripe.com/i/acct_test/in_test');
    }

    public function test_reactivate_without_open_invoice_shows_a_friendly_message(): void
    {
        $organization = Organization::factory()->paused()->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn($organization);

        $this->mock(SubscriptionCheckout::class, function (MockInterface $mock): void {
            $mock->shouldReceive('hasUnpaidSubscription')->once()->andReturnTrue();
            $mock->shouldReceive('unpaidInvoiceUrl')->once()->andReturnNull();
        });

        $this->post(route('assinatura.iniciar'))->assertRedirect(route('inicio', ['assinatura' => 'indisponivel']));
    }

    public function test_reactivate_after_the_trial_ended_opens_the_normal_payment_page(): void
    {
        Carbon::setTestNow('2026-12-01 09:00:00');
        $organization = Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn($organization);
        Carbon::setTestNow('2026-12-16 09:00:00');

        $this->partialMock(SubscriptionCheckout::class, function (MockInterface $mock): void {
            $mock->shouldReceive('start')->once()->andReturn('https://checkout.stripe.com/c/pay/cs_test_reactivate');
        });

        $this->post(route('assinatura.iniciar'))
            ->assertStatus(303)
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_reactivate');
    }
}
