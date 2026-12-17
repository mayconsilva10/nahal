<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SubscriptionCharge;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Pagamentos no admin: total recebido no mês por moeda, falhas de pagamento, cobranças com link para o Stripe.
 */
class AdminPaymentsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-16 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_guest_and_regular_user_get_not_found(): void
    {
        $this->get(route('admin.pagamentos.index'))->assertNotFound();

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('admin.pagamentos.index'))->assertNotFound();
    }

    public function test_dashboard_links_to_payments(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.inicio'))
            ->assertOk()
            ->assertSee(route('admin.pagamentos.index'), false);
    }

    public function test_totals_received_in_the_month_are_grouped_by_currency(): void
    {
        SubscriptionCharge::factory()->count(2)->create(['amount' => 6900, 'currency' => 'BRL', 'charged_at' => '2026-12-05 09:00:00']);
        SubscriptionCharge::factory()->create(['amount' => 1400, 'currency' => 'USD', 'charged_at' => '2026-12-10 09:00:00']);
        SubscriptionCharge::factory()->failed()->create(['amount' => 6900, 'currency' => 'BRL', 'charged_at' => '2026-12-11 09:00:00']);
        SubscriptionCharge::factory()->create(['amount' => 1400, 'currency' => 'EUR', 'charged_at' => '2026-11-20 09:00:00']);

        $response = $this->actingAs($this->admin())->get(route('admin.pagamentos.index'));

        $response->assertOk();
        $totals = collect($response->viewData('receivedByCurrency'))->mapWithKeys(fn ($row): array => [$row->currency => (int) $row->total])->all();
        $this->assertSame(['BRL' => 13800, 'USD' => 1400], $totals);
        $response->assertSee('R$ 138')
            ->assertSee('2 cobranças pagas')
            ->assertSee('US$ 14')
            ->assertDontSee('data-admin-total="EUR"', false);
    }

    public function test_previous_month_shows_its_own_charges(): void
    {
        SubscriptionCharge::factory()->create(['amount' => 1400, 'currency' => 'EUR', 'charged_at' => '2026-11-20 09:00:00']);
        SubscriptionCharge::factory()->create(['amount' => 6900, 'currency' => 'BRL', 'charged_at' => '2026-12-05 09:00:00']);

        $response = $this->actingAs($this->admin())->get(route('admin.pagamentos.index', ['mes' => '2026-11']));

        $response->assertOk()
            ->assertSee('Novembro de 2026')
            ->assertSee('data-admin-total="EUR"', false)
            ->assertDontSee('data-admin-total="BRL"', false)
            ->assertSee(route('admin.pagamentos.index', ['mes' => '2026-12']), false);
    }

    public function test_failures_are_listed_with_the_client_and_a_stripe_link(): void
    {
        $organization = Organization::factory()->create(['name' => 'Clima Recusado']);
        $failure = SubscriptionCharge::factory()->failed()->for($organization)->create(['stripe_invoice_id' => 'in_falha123', 'charged_at' => '2026-12-12 08:00:00']);
        $paid = SubscriptionCharge::factory()->create(['charged_at' => '2026-12-12 09:00:00']);

        $response = $this->actingAs($this->admin())->get(route('admin.pagamentos.index'));

        $response->assertOk()
            ->assertSee('data-admin-failure="'.$failure->id.'"', false)
            ->assertDontSee('data-admin-failure="'.$paid->id.'"', false)
            ->assertSee('Clima Recusado')
            ->assertSee('Recusado')
            ->assertSee('https://dashboard.stripe.com/test/invoices/in_falha123', false)
            ->assertSee('data-admin-charge="'.$paid->id.'"', false);
    }

    public function test_stripe_link_uses_live_dashboard_with_live_key(): void
    {
        config(['cashier.secret' => 'sk_live_abc']);
        SubscriptionCharge::factory()->create(['stripe_invoice_id' => 'in_vivo1', 'charged_at' => '2026-12-12 09:00:00']);

        $this->actingAs($this->admin())
            ->get(route('admin.pagamentos.index'))
            ->assertOk()
            ->assertSee('https://dashboard.stripe.com/invoices/in_vivo1', false)
            ->assertDontSee('modo de teste');
    }

    public function test_empty_month_shows_empty_messages_and_future_month_falls_back_to_current(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.pagamentos.index', ['mes' => '2027-05']))
            ->assertOk()
            ->assertSee('Dezembro de 2026')
            ->assertSee('Nenhum pagamento recebido neste mês.')
            ->assertSee('Nenhuma falha de pagamento neste mês.')
            ->assertDontSee('data-proximo-mes', false);
    }

    public function test_invalid_month_is_rejected(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.pagamentos.index', ['mes' => 'dezembro']))
            ->assertSessionHasErrors('mes');
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }
}
