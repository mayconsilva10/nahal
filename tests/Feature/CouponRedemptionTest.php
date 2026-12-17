<?php

namespace Tests\Feature;

use App\Enums\CouponDuration;
use App\Models\Coupon;
use App\Models\Organization;
use App\Models\User;
use App\Support\Billing\CouponCode;
use App\Support\Billing\SubscriptionCheckout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CouponRedemptionTest extends TestCase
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

    public function test_coupon_link_is_kept_in_the_session_until_the_payment(): void
    {
        $coupon = Coupon::factory()->create(['code' => 'AMIGO20', 'stripe_promotion_code_id' => 'promo_amigo']);

        $this->get('/?cupom=amigo20')->assertOk();
        $this->assertSame('AMIGO20', session(CouponCode::SESSION_KEY));

        $organization = Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn($organization);

        $this->mock(SubscriptionCheckout::class, function (MockInterface $mock) use ($coupon): void {
            $mock->shouldReceive('hasUnpaidSubscription')->once()->andReturnFalse();
            $mock->shouldReceive('canStart')->once()->andReturnTrue();
            $mock->shouldReceive('start')
                ->once()
                ->withArgs(fn (Organization $given, string $locale, ?Coupon $applied): bool => $applied?->is($coupon) === true)
                ->andReturn('https://checkout.stripe.com/c/pay/cs_test_cupom');
        });

        $this->post(route('assinatura.iniciar'))->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_cupom');
    }

    public function test_checkout_gets_the_coupon_applied_or_accepts_codes_without_one(): void
    {
        $organization = Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']);
        $coupon = Coupon::factory()->create(['stripe_promotion_code_id' => 'promo_amigo']);
        $checkout = app(SubscriptionCheckout::class);

        $withCoupon = $checkout->sessionOptions($organization, 'pt_BR', $coupon);
        $this->assertSame([['promotion_code' => 'promo_amigo']], $withCoupon['discounts']);
        $this->assertArrayNotHasKey('allow_promotion_codes', $withCoupon);

        $withoutCoupon = $checkout->sessionOptions($organization, 'pt_BR');
        $this->assertTrue($withoutCoupon['allow_promotion_codes']);
        $this->assertArrayNotHasKey('discounts', $withoutCoupon);
    }

    public function test_invalid_coupon_from_the_session_does_not_reach_the_checkout(): void
    {
        Coupon::factory()->inactive()->create(['code' => 'VELHO10']);
        $organization = Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn($organization);

        $this->mock(SubscriptionCheckout::class, function (MockInterface $mock): void {
            $mock->shouldReceive('hasUnpaidSubscription')->once()->andReturnFalse();
            $mock->shouldReceive('canStart')->once()->andReturnTrue();
            $mock->shouldReceive('start')
                ->once()
                ->withArgs(fn (Organization $given, string $locale, ?Coupon $applied): bool => $applied === null)
                ->andReturn('https://checkout.stripe.com/c/pay/cs_test_sem');
        });

        $this->withSession([CouponCode::SESSION_KEY => 'VELHO10'])
            ->post(route('assinatura.iniciar'))
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_sem');
    }

    public function test_customer_applies_a_valid_coupon_on_my_plan(): void
    {
        Coupon::factory()->create(['code' => 'AMIGO20', 'percent_off' => 20, 'duration' => CouponDuration::Repeating, 'duration_in_months' => 3]);
        $this->signIn(Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']));

        Livewire::test('pages::more.plan')
            ->assertSee('Tem um cupom?')
            ->set('couponInput', ' amigo20 ')
            ->call('applyCoupon')
            ->assertHasNoErrors()
            ->assertSee('Cupom AMIGO20')
            ->assertSee('20% de desconto por 3 meses')
            ->call('removeCoupon')
            ->assertDontSee('Cupom AMIGO20');

        $this->assertNull(session(CouponCode::SESSION_KEY));
    }

    public function test_fixed_coupon_shows_the_amount_in_the_customer_currency(): void
    {
        Coupon::factory()->fixed(['BRL' => 1000, 'USD' => 200, 'EUR' => 300])->create(['code' => 'DEZ', 'duration' => CouponDuration::Forever]);
        $organization = Organization::factory()->create(['country' => 'ES', 'currency' => 'EUR']);
        $this->signIn(User::factory()->for($organization)->create(['locale' => 'es']));
        app()->setLocale('es');

        Livewire::test('pages::more.plan')
            ->set('couponInput', 'DEZ')
            ->call('applyCoupon')
            ->assertSee('3 € de descuento cada mes');
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function problemMessages(): array
    {
        return [
            'inválido em português' => ['invalid', 'pt_BR', 'Não achamos esse cupom. Confira as letras e os números.'],
            'vencido em português' => ['expired', 'pt_BR', 'Este cupom já venceu.'],
            'esgotado em português' => ['exhausted', 'pt_BR', 'Este cupom já foi usado o máximo de vezes.'],
            'inválido em espanhol' => ['invalid', 'es', 'No encontramos ese cupón. Revisa las letras y los números.'],
            'vencido em espanhol' => ['expired', 'es', 'Este cupón ya venció.'],
            'esgotado em espanhol' => ['exhausted', 'es', 'Este cupón ya se usó el máximo de veces.'],
        ];
    }

    #[DataProvider('problemMessages')]
    public function test_coupon_that_does_not_work_shows_a_friendly_message(string $problem, string $locale, string $message): void
    {
        Coupon::factory()->inactive()->create(['code' => 'DESLIGADO']);
        Coupon::factory()->create(['code' => 'VENCIDO', 'expires_at' => now()->subDay()]);
        Coupon::factory()->create(['code' => 'ESGOTADO', 'max_redemptions' => 5, 'times_redeemed' => 5]);
        $code = ['invalid' => 'NAOEXISTE', 'expired' => 'VENCIDO', 'exhausted' => 'ESGOTADO'][$problem];

        $organization = Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn(User::factory()->for($organization)->create(['locale' => $locale]));
        app()->setLocale($locale);

        Livewire::test('pages::more.plan')
            ->set('couponInput', $code)
            ->call('applyCoupon')
            ->assertHasErrors('couponInput')
            ->assertSee($message);

        $this->assertNull(session(CouponCode::SESSION_KEY));
    }

    public function test_deactivated_coupon_is_refused_as_invalid(): void
    {
        Coupon::factory()->inactive()->create(['code' => 'DESLIGADO']);
        $this->signIn(Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']));

        Livewire::test('pages::more.plan')
            ->set('couponInput', 'DESLIGADO')
            ->call('applyCoupon')
            ->assertSee('Não achamos esse cupom. Confira as letras e os números.');
    }

    public function test_expired_coupon_from_the_link_is_warned_on_my_plan_and_forgotten(): void
    {
        Coupon::factory()->create(['code' => 'VENCIDO', 'expires_at' => now()->subDay()]);
        $this->signIn(Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']));

        $this->withSession([CouponCode::SESSION_KEY => 'VENCIDO'])
            ->get(route('meu-plano'))
            ->assertOk()
            ->assertSee('Este cupom já venceu.');

        $this->assertNull(session(CouponCode::SESSION_KEY));
    }

    public function test_coupon_field_is_hidden_for_active_plans(): void
    {
        $this->signIn(Organization::factory()->active()->create(['country' => 'BR', 'currency' => 'BRL']));

        $this->get(route('meu-plano'))->assertOk()->assertDontSee('Tem um cupom?');
    }

    public function test_admin_list_shows_the_link_to_copy(): void
    {
        Coupon::factory()->create(['code' => 'AMIGO20']);
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('admin.cupons.index'))
            ->assertOk()
            ->assertSee(url('/').'/?cupom=AMIGO20');
    }
}
