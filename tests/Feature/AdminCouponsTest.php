<?php

namespace Tests\Feature;

use App\Enums\CouponDiscountType;
use App\Enums\CouponDuration;
use App\Models\AuditLog;
use App\Models\Coupon;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\TestCase;

/**
 * Cupons no admin: criar (Coupon + Promotion Code no Stripe simulado), erro do Stripe não grava nada, código repetido,
 * desativar/reativar, "Criar parecido", busca, acesso só do admin e o log de auditoria.
 */
class AdminCouponsTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{method: string, path: string, params: array<string, mixed>}> */
    private array $stripeRequests = [];

    /** @var array<string, array{0: int, 1: array<string, mixed>}> Resposta por "MÉTODO /caminho" (prefixo). */
    private array $stripeResponses = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['cashier.secret' => 'sk_test_fake']);

        $this->stripeResponses = [
            'post /v1/coupons' => [200, ['id' => 'coupon_123', 'object' => 'coupon']],
            'post /v1/promotion_codes' => [200, ['id' => 'promo_123', 'object' => 'promotion_code']],
            'delete /v1/coupons' => [200, ['id' => 'coupon_123', 'object' => 'coupon', 'deleted' => true]],
        ];

        $test = $this;
        ApiRequestor::setHttpClient(new class($test) implements ClientInterface
        {
            public function __construct(private AdminCouponsTest $test) {}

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

        foreach ($this->stripeResponses as $route => [$status, $body]) {
            [$routeMethod, $routePath] = explode(' ', $route, 2);
            if ($routeMethod === $method && str_starts_with($path, $routePath)) {
                return [json_encode($body), $status, ['request-id' => 'req_test']];
            }
        }

        return [json_encode(['error' => ['message' => 'Unexpected request', 'type' => 'invalid_request_error']]), 400, []];
    }

    public function test_guest_and_regular_user_get_not_found(): void
    {
        $coupon = Coupon::factory()->create();

        $this->get(route('admin.cupons.index'))->assertNotFound();
        $this->post(route('admin.cupons.store'), $this->percentPayload())->assertNotFound();

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('admin.cupons.index'))->assertNotFound();
        $this->actingAs($user)->get(route('admin.cupons.create'))->assertNotFound();
        $this->actingAs($user)->post(route('admin.cupons.store'), $this->percentPayload())->assertNotFound();
        $this->actingAs($user)->post(route('admin.cupons.desativar', $coupon), ['confirmar' => '1'])->assertNotFound();

        $this->assertSame(1, Coupon::count());
        $this->assertTrue($coupon->refresh()->active);
        $this->assertSame([], $this->stripeRequests);
    }

    public function test_dashboard_links_to_coupons(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.inicio'))
            ->assertOk()
            ->assertSee(route('admin.cupons.index'), false);
    }

    public function test_creating_a_percent_coupon_sends_the_right_data_to_stripe(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');

        $this->actingAs($this->admin())
            ->post(route('admin.cupons.store'), $this->percentPayload([
                'codigo' => ' amigo20 ',
                'duracao' => 'repeating',
                'meses' => 3,
                'limite' => 10,
                'validade' => '2027-01-31',
                'observacao' => 'Parceria com a loja do João',
            ]))
            ->assertRedirect(route('admin.cupons.index'))
            ->assertSessionHas('admin_status');

        $this->assertCount(2, $this->stripeRequests);
        [$couponRequest, $promotionRequest] = $this->stripeRequests;

        $this->assertSame('/v1/coupons', $couponRequest['path']);
        $this->assertSame(20, (int) $couponRequest['params']['percent_off']);
        $this->assertSame('repeating', $couponRequest['params']['duration']);
        $this->assertSame(3, (int) $couponRequest['params']['duration_in_months']);
        $this->assertArrayNotHasKey('amount_off', $couponRequest['params']);

        $this->assertSame('/v1/promotion_codes', $promotionRequest['path']);
        $this->assertSame('AMIGO20', $promotionRequest['params']['code']);
        $this->assertSame(['type' => 'coupon', 'coupon' => 'coupon_123'], $promotionRequest['params']['promotion']);
        $this->assertSame(10, (int) $promotionRequest['params']['max_redemptions']);
        $this->assertSame(Carbon::parse('2027-01-31 23:59:59', 'America/Sao_Paulo')->getTimestamp(), (int) $promotionRequest['params']['expires_at']);

        $coupon = Coupon::sole();
        $this->assertSame('AMIGO20', $coupon->code);
        $this->assertSame('coupon_123', $coupon->stripe_coupon_id);
        $this->assertSame('promo_123', $coupon->stripe_promotion_code_id);
        $this->assertSame(CouponDiscountType::Percent, $coupon->discount_type);
        $this->assertSame(CouponDuration::Repeating, $coupon->duration);
        $this->assertSame(10, $coupon->max_redemptions);
        $this->assertTrue($coupon->active);
        $this->assertSame('Parceria com a loja do João', $coupon->notes);

        $log = AuditLog::where('action', 'coupon.created')->sole();
        $this->assertSame($coupon->id, $log->target_id);
        $this->assertSame('AMIGO20', $log->data['code']);
    }

    public function test_creating_a_fixed_coupon_sends_one_amount_per_currency(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.cupons.store'), [
                'codigo' => 'DEZ',
                'tipo' => 'fixed',
                'valor_BRL' => '10',
                'valor_USD' => '2.5',
                'valor_EUR' => '2',
                'duracao' => 'forever',
            ])
            ->assertRedirect(route('admin.cupons.index'));

        $params = $this->stripeRequests[0]['params'];
        $this->assertSame(1000, (int) $params['amount_off']);
        $this->assertSame('brl', $params['currency']);
        $this->assertSame(250, (int) $params['currency_options']['usd']['amount_off']);
        $this->assertSame(200, (int) $params['currency_options']['eur']['amount_off']);
        $this->assertSame('forever', $params['duration']);
        $this->assertArrayNotHasKey('percent_off', $params);
        $this->assertArrayNotHasKey('max_redemptions', $this->stripeRequests[1]['params']);
        $this->assertArrayNotHasKey('expires_at', $this->stripeRequests[1]['params']);

        $coupon = Coupon::sole();
        $this->assertSame(['BRL' => 1000, 'USD' => 250, 'EUR' => 200], $coupon->amounts_off);
        $this->assertNull($coupon->percent_off);
    }

    public function test_fixed_coupon_requires_every_currency(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.cupons.store'), ['codigo' => 'DEZ', 'tipo' => 'fixed', 'valor_BRL' => '10', 'duracao' => 'once'])
            ->assertSessionHasErrors(['valor_USD', 'valor_EUR']);

        $this->assertSame([], $this->stripeRequests);
        $this->assertSame(0, Coupon::count());
    }

    public function test_stripe_error_saves_nothing_and_shows_a_simple_message(): void
    {
        $this->stripeResponses['post /v1/promotion_codes'] = [400, ['error' => ['message' => 'Code already exists', 'type' => 'invalid_request_error']]];

        $this->actingAs($this->admin())
            ->from(route('admin.cupons.create'))
            ->post(route('admin.cupons.store'), $this->percentPayload())
            ->assertRedirect(route('admin.cupons.create'))
            ->assertSessionHas('admin_error', fn (string $message): bool => str_contains($message, 'nada foi salvo'));

        $this->assertSame(0, Coupon::count());
        $this->assertSame(0, AuditLog::where('action', 'coupon.created')->count());
        $this->assertSame('delete', end($this->stripeRequests)['method'], 'O Coupon criado no Stripe é apagado quando o código falha.');
    }

    public function test_repeated_code_is_refused_without_calling_stripe(): void
    {
        Coupon::factory()->create(['code' => 'AMIGO20']);

        $this->actingAs($this->admin())
            ->post(route('admin.cupons.store'), $this->percentPayload(['codigo' => 'amigo20']))
            ->assertSessionHasErrors(['codigo' => 'Já existe um cupom com esse código. Escolha outro.']);

        $this->actingAs($this->admin())
            ->post(route('admin.cupons.store'), $this->percentPayload(['codigo' => 'AMIGO 20']))
            ->assertSessionHasErrors('codigo');

        $this->assertSame([], $this->stripeRequests);
        $this->assertSame(1, Coupon::count());
    }

    public function test_deactivate_and_reactivate_with_confirmation(): void
    {
        $this->stripeResponses['post /v1/promotion_codes/'] = [200, ['id' => 'promo_abc', 'object' => 'promotion_code']];
        $coupon = Coupon::factory()->create(['code' => 'AMIGO20', 'stripe_promotion_code_id' => 'promo_abc']);
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.cupons.desativar', $coupon))->assertSessionHasErrors('confirmar');
        $this->assertTrue($coupon->refresh()->active);

        $this->actingAs($admin)->post(route('admin.cupons.desativar', $coupon), ['confirmar' => '1'])->assertRedirect(route('admin.cupons.index'));
        $this->assertFalse($coupon->refresh()->active);
        $this->assertSame('/v1/promotion_codes/promo_abc', $this->stripeRequests[0]['path']);
        $this->assertSame('false', $this->stripeRequests[0]['params']['active']);

        $this->actingAs($admin)->post(route('admin.cupons.reativar', $coupon), ['confirmar' => '1'])->assertRedirect(route('admin.cupons.index'));
        $this->assertTrue($coupon->refresh()->active);
        $this->assertSame('true', $this->stripeRequests[1]['params']['active']);

        $this->assertSame(['coupon.deactivated', 'coupon.activated'], AuditLog::orderBy('id')->pluck('action')->all());
    }

    public function test_expired_coupon_cannot_be_reactivated(): void
    {
        $coupon = Coupon::factory()->inactive()->create(['expires_at' => now()->subDay()]);

        $this->actingAs($this->admin())
            ->post(route('admin.cupons.reativar', $coupon), ['confirmar' => '1'])
            ->assertSessionHas('admin_error');

        $this->assertFalse($coupon->refresh()->active);
        $this->assertSame([], $this->stripeRequests);
    }

    public function test_stripe_error_on_deactivate_changes_nothing(): void
    {
        $this->stripeResponses = [];
        $coupon = Coupon::factory()->create();

        $this->actingAs($this->admin())
            ->post(route('admin.cupons.desativar', $coupon), ['confirmar' => '1'])
            ->assertSessionHas('admin_error');

        $this->assertTrue($coupon->refresh()->active);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_list_shows_discount_duration_usage_validity_and_status_with_search(): void
    {
        Coupon::factory()->create(['code' => 'AMIGO20', 'percent_off' => 20, 'duration' => CouponDuration::Repeating, 'duration_in_months' => 3, 'max_redemptions' => 10, 'times_redeemed' => 3, 'expires_at' => Carbon::parse('2030-01-31 23:59:59', 'America/Sao_Paulo')]);
        Coupon::factory()->fixed()->inactive()->create(['code' => 'DEZREAIS', 'duration' => CouponDuration::Forever, 'notes' => 'Feira de março']);

        $this->actingAs($this->admin())
            ->get(route('admin.cupons.index'))
            ->assertOk()
            ->assertSee('AMIGO20')
            ->assertSee('20%')
            ->assertSee('Por 3 meses')
            ->assertSee('3 de 10')
            ->assertSee('31/01/2030')
            ->assertSee('DEZREAIS')
            ->assertSee('Para sempre')
            ->assertSee('Desativado')
            ->assertSee('Sem validade')
            ->assertSee('Criar parecido');

        $this->actingAs($this->admin())
            ->get(route('admin.cupons.index', ['busca' => 'feira']))
            ->assertOk()
            ->assertSee('DEZREAIS')
            ->assertDontSee('AMIGO20');
    }

    public function test_empty_list_offers_to_create_the_first_coupon(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.cupons.index'))
            ->assertOk()
            ->assertSee('Nenhum cupom criado ainda.')
            ->assertSee(route('admin.cupons.create'), false);
    }

    public function test_create_similar_prefills_the_form_without_the_code(): void
    {
        $template = Coupon::factory()->fixed(['BRL' => 1500, 'USD' => 300, 'EUR' => 300])->create(['code' => 'QUINZE', 'max_redemptions' => 50, 'notes' => 'Parceria']);

        $this->actingAs($this->admin())
            ->get(route('admin.cupons.create', ['parecido' => $template->id]))
            ->assertOk()
            ->assertSee('Criar parecido com QUINZE')
            ->assertSee('value="15"', false)
            ->assertSee('value="50"', false)
            ->assertSee('Parceria')
            ->assertDontSee('value="QUINZE"', false);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function percentPayload(array $overrides = []): array
    {
        return [
            'codigo' => 'AMIGO20',
            'tipo' => 'percent',
            'porcentagem' => 20,
            'duracao' => 'once',
            ...$overrides,
        ];
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }
}
