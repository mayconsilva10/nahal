<?php

namespace Tests\Feature;

use App\Enums\CouponDuration;
use App\Models\Coupon;
use App\Models\Organization;
use App\Models\SubscriptionCharge;
use App\Models\User;
use App\Support\Billing\SubscriptionCheckout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\TestCase;

class CouponUsageTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_test_secret';

    /** @var list<array{method: string, path: string, params: array<string, mixed>}> */
    private array $stripeRequests = [];

    /** @var array<string, array<string, mixed>> Descontos abertos devolvidos por fatura ("in_..." => objeto discount). */
    private array $invoiceDiscounts = [];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-01 09:00:00');
        config(['cashier.webhook.secret' => self::SECRET, 'cashier.secret' => 'sk_test_fake']);

        $test = $this;
        ApiRequestor::setHttpClient(new class($test) implements ClientInterface
        {
            public function __construct(private CouponUsageTest $test) {}

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                return $this->test->handleStripeRequest($method, (string) parse_url($absUrl, PHP_URL_PATH), $params);
            }
        });
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array{0: string, 1: int, 2: array<string, string>}
     */
    public function handleStripeRequest(string $method, string $path, array $params): array
    {
        $this->stripeRequests[] = ['method' => $method, 'path' => $path, 'params' => $params];

        $invoiceId = (string) preg_replace('#^/v1/invoices/#', '', $path);

        if ($method === 'get' && isset($this->invoiceDiscounts[$invoiceId])) {
            return [json_encode(['id' => $invoiceId, 'object' => 'invoice', 'discounts' => [$this->invoiceDiscounts[$invoiceId]]]), 200, []];
        }

        return [json_encode(['error' => ['message' => 'Unexpected request', 'type' => 'invalid_request_error']]), 400, []];
    }

    public function test_paid_charge_with_a_coupon_keeps_the_coupon_and_counts_one_use(): void
    {
        $coupon = Coupon::factory()->create(['code' => 'AMIGO20', 'stripe_promotion_code_id' => 'promo_amigo']);
        $organization = $this->customer('cus_amigo');
        $this->invoiceDiscounts['in_first'] = $this->discount(promotionCode: 'promo_amigo', coupon: $coupon->stripe_coupon_id);

        $this->sendWebhook($this->paidInvoice('in_first', 'cus_amigo', discount: 1380))->assertOk();

        $charge = SubscriptionCharge::sole();
        $this->assertTrue($charge->coupon->is($coupon));
        $this->assertTrue($charge->organization->is($organization));
        $this->assertSame(1, $coupon->fresh()->times_redeemed);

        $request = collect($this->stripeRequests)->sole();
        $this->assertSame('/v1/invoices/in_first', $request['path']);
        $this->assertSame(['discounts'], $request['params']['expand']);
    }

    public function test_resent_notice_and_renewals_with_the_same_coupon_do_not_count_again(): void
    {
        $coupon = Coupon::factory()->create(['duration' => CouponDuration::Repeating, 'duration_in_months' => 3]);
        $this->customer('cus_amigo');
        foreach (['in_1', 'in_2'] as $invoice) {
            $this->invoiceDiscounts[$invoice] = $this->discount(promotionCode: $coupon->stripe_promotion_code_id);
        }

        $this->sendWebhook($this->paidInvoice('in_1', 'cus_amigo', discount: 1380))->assertOk();
        $this->sendWebhook($this->paidInvoice('in_1', 'cus_amigo', discount: 1380))->assertOk();
        Carbon::setTestNow('2027-01-01 09:00:00');
        $this->sendWebhook($this->paidInvoice('in_2', 'cus_amigo', discount: 1380, reason: 'subscription_cycle'))->assertOk();

        $this->assertSame(2, SubscriptionCharge::query()->where('coupon_id', $coupon->id)->count());
        $this->assertSame(1, $coupon->fresh()->times_redeemed);
    }

    public function test_each_organization_using_the_coupon_counts_one_use(): void
    {
        $coupon = Coupon::factory()->create(['max_redemptions' => 10]);
        $this->customer('cus_a');
        $this->customer('cus_b');
        $this->invoiceDiscounts['in_a'] = $this->discount(promotionCode: $coupon->stripe_promotion_code_id);
        $this->invoiceDiscounts['in_b'] = $this->discount(promotionCode: $coupon->stripe_promotion_code_id);

        $this->sendWebhook($this->paidInvoice('in_a', 'cus_a', discount: 1380))->assertOk();
        $this->sendWebhook($this->paidInvoice('in_b', 'cus_b', discount: 1380))->assertOk();

        $this->assertSame(2, $coupon->fresh()->times_redeemed);
        $this->assertSame('2 de 10', $coupon->fresh()->usageLabel());
    }

    public function test_code_typed_on_the_stripe_page_is_found_by_the_stripe_coupon(): void
    {
        $coupon = Coupon::factory()->create();
        $this->customer('cus_amigo');
        $this->invoiceDiscounts['in_first'] = $this->discount(promotionCode: null, coupon: $coupon->stripe_coupon_id);

        $this->sendWebhook($this->paidInvoice('in_first', 'cus_amigo', discount: 1380))->assertOk();

        $this->assertSame($coupon->id, SubscriptionCharge::sole()->coupon_id);
        $this->assertSame(1, $coupon->fresh()->times_redeemed);
    }

    public function test_failed_charge_does_not_count_a_use(): void
    {
        $coupon = Coupon::factory()->create();
        Organization::factory()->active()->create(['stripe_id' => 'cus_amigo']);
        $this->invoiceDiscounts['in_failed'] = $this->discount(promotionCode: $coupon->stripe_promotion_code_id);

        $event = $this->paidInvoice('in_failed', 'cus_amigo', discount: 1380);
        $event['type'] = 'invoice.payment_failed';
        $this->sendWebhook($event)->assertOk();

        $this->assertSame($coupon->id, SubscriptionCharge::sole()->coupon_id);
        $this->assertSame(0, $coupon->fresh()->times_redeemed);
    }

    public function test_charge_without_discount_does_not_call_stripe(): void
    {
        Coupon::factory()->create();
        $this->customer('cus_amigo');

        $this->sendWebhook($this->paidInvoice('in_first', 'cus_amigo', discount: 0))->assertOk();

        $this->assertNull(SubscriptionCharge::sole()->coupon_id);
        $this->assertSame([], $this->stripeRequests);
    }

    public function test_stripe_error_still_records_the_charge_without_the_coupon(): void
    {
        $coupon = Coupon::factory()->create();
        $this->customer('cus_amigo');

        $this->sendWebhook($this->paidInvoice('in_unknown', 'cus_amigo', discount: 1380))->assertOk();

        $charge = SubscriptionCharge::sole();
        $this->assertNull($charge->coupon_id);
        $this->assertSame(1380, $charge->discount_amount);
        $this->assertSame(0, $coupon->fresh()->times_redeemed);
    }

    public function test_my_plan_shows_the_discount_in_effect_and_the_discounted_price(): void
    {
        $coupon = Coupon::factory()->create(['code' => 'AMIGO20', 'duration' => CouponDuration::Repeating, 'duration_in_months' => 3]);
        $organization = $this->activeCustomer();
        SubscriptionCharge::factory()->for($organization)->create(['coupon_id' => $coupon->id, 'amount' => 5520, 'discount_amount' => 1380]);

        $this->get(route('meu-plano'))
            ->assertOk()
            ->assertSee('data-plan-discount="AMIGO20"', false)
            ->assertSee('Desconto AMIGO20: −20%')
            ->assertSee('Por mais 2 meses')
            ->assertSee('Próxima cobrança: R$ 55,20');
    }

    public function test_my_plan_shows_a_fixed_forever_discount_in_spanish(): void
    {
        $coupon = Coupon::factory()->fixed()->create(['code' => 'SOCIO', 'duration' => CouponDuration::Forever]);
        $organization = Organization::factory()->active()->create(['country' => 'MX', 'currency' => 'USD', 'billing_cycle_started_at' => now()]);
        $this->subscribe($organization);
        SubscriptionCharge::factory()->for($organization)->count(5)->create(['coupon_id' => $coupon->id, 'currency' => 'USD']);
        $this->signIn(User::factory()->for($organization)->create(['locale' => 'es']));

        $this->get(route('meu-plano'))
            ->assertOk()
            ->assertSee('Descuento SOCIO: −USD 2')
            ->assertSee('Todos los meses')
            ->assertSee('Próximo cobro: USD 12');
    }

    public function test_my_plan_hides_a_discount_that_already_ended(): void
    {
        $onlyFirstMonth = Coupon::factory()->create(['duration' => CouponDuration::Once]);
        $organization = $this->activeCustomer();
        SubscriptionCharge::factory()->for($organization)->create(['coupon_id' => $onlyFirstMonth->id]);

        $this->get(route('meu-plano'))
            ->assertOk()
            ->assertDontSee('data-plan-discount', false);

        $threeMonths = Coupon::factory()->create(['duration' => CouponDuration::Repeating, 'duration_in_months' => 3]);
        $other = $this->activeCustomer();
        SubscriptionCharge::factory()->for($other)->count(3)->create(['coupon_id' => $threeMonths->id]);

        $this->get(route('meu-plano'))
            ->assertOk()
            ->assertDontSee('data-plan-discount', false);
    }

    public function test_my_plan_shows_only_the_discount_of_the_signed_in_organization(): void
    {
        $coupon = Coupon::factory()->create(['code' => 'AMIGO20', 'duration' => CouponDuration::Forever]);
        $withCoupon = Organization::factory()->active()->create();
        SubscriptionCharge::factory()->for($withCoupon)->create(['coupon_id' => $coupon->id]);

        $this->activeCustomer();

        $this->get(route('meu-plano'))
            ->assertOk()
            ->assertDontSee('AMIGO20');
    }

    public function test_applied_coupon_shows_the_price_with_discount_before_subscribing(): void
    {
        config(['billing.prices.BRL.stripe_price' => 'price_brl_test']);
        Coupon::factory()->create(['code' => 'AMIGO20']);
        $organization = Organization::factory()->create(['country' => 'BR', 'currency' => 'BRL']);
        $this->signIn($organization);

        $this->withSession(['coupon_code' => 'AMIGO20'])
            ->get(route('meu-plano'))
            ->assertOk()
            ->assertSee('data-plan-coupon="AMIGO20"', false)
            ->assertSee('Com o cupom: R$ 55,20');
    }

    public function test_admin_payments_show_the_coupon_of_each_charge(): void
    {
        Carbon::setTestNow('2026-12-15 09:00:00');
        $coupon = Coupon::factory()->create(['code' => 'AMIGO20']);
        $withCoupon = SubscriptionCharge::factory()->create(['coupon_id' => $coupon->id, 'discount_amount' => 1380]);
        $withoutCoupon = SubscriptionCharge::factory()->create();

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.pagamentos.index'))
            ->assertOk()
            ->assertSee('data-admin-charge-coupon="AMIGO20"', false)
            ->assertSee('Cupom AMIGO20')
            ->assertSee('data-admin-charge="'.$withoutCoupon->id.'"', false)
            ->assertSee('data-admin-charge="'.$withCoupon->id.'"', false);

        $this->assertSame(1, substr_count(
            $this->actingAs(User::factory()->admin()->create())->get(route('admin.pagamentos.index'))->getContent(),
            'data-admin-charge-coupon=',
        ));
    }

    private function customer(string $stripeId): Organization
    {
        return Organization::factory()->inCountry('BR')->create(['stripe_id' => $stripeId]);
    }

    /**
     * Organização com o plano ativo em reais, já assinando e com o usuário logado.
     */
    private function activeCustomer(): Organization
    {
        $organization = Organization::factory()->active()->create(['country' => 'BR', 'currency' => 'BRL', 'billing_cycle_started_at' => now()]);
        $this->subscribe($organization);
        $this->signIn($organization);

        return $organization;
    }

    private function subscribe(Organization $organization): void
    {
        $organization->subscriptions()->create([
            'type' => SubscriptionCheckout::SUBSCRIPTION,
            'stripe_id' => 'sub_test_'.$organization->id,
            'stripe_status' => 'active',
            'stripe_price' => 'price_test',
            'quantity' => 1,
        ]);
    }

    /**
     * Objeto `discount` do Stripe já aberto (API dahlia: o cupom fica em `source.coupon`).
     *
     * @return array<string, mixed>
     */
    private function discount(?string $promotionCode, ?string $coupon = null): array
    {
        return [
            'id' => 'di_'.fake()->unique()->bothify('########'),
            'object' => 'discount',
            'promotion_code' => $promotionCode,
            'source' => ['type' => 'coupon', 'coupon' => $coupon ?? 'coupon_outro'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paidInvoice(string $id, string $customer, int $discount, string $reason = 'subscription_create'): array
    {
        return [
            'id' => 'evt_'.$id.'_'.now()->timestamp,
            'type' => 'invoice.payment_succeeded',
            'data' => ['object' => [
                'id' => $id,
                'object' => 'invoice',
                'customer' => $customer,
                'currency' => 'brl',
                'amount_paid' => 6900 - $discount,
                'amount_due' => 6900 - $discount,
                'billing_reason' => $reason,
                'created' => now()->timestamp,
                'status_transitions' => ['paid_at' => now()->timestamp],
                'total_discount_amounts' => $discount > 0 ? [['amount' => $discount, 'discount' => 'di_x']] : [],
                'lines' => ['data' => [['period' => ['start' => now()->timestamp, 'end' => now()->addMonth()->timestamp]]]],
            ]],
        ];
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function sendWebhook(array $event): TestResponse
    {
        $payload = (string) json_encode($event);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, self::SECRET);

        return $this->call('POST', route('cashier.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $payload);
    }
}
