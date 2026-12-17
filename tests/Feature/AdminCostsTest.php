<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SubscriptionCharge;
use App\Models\UsageEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Custos no admin: IA e templates por organização no mês, custo estimado pela config e margem sobre o recebido.
 */
class AdminCostsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-16 10:00:00');

        config([
            'billing.costs.currency' => 'BRL',
            'billing.costs.ai_call' => 0.01,
            'billing.costs.whatsapp_template' => 0.05,
            'billing.costs.exchange_rates' => ['BRL' => 1.0, 'USD' => 5.0, 'EUR' => 6.0],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_guest_and_regular_user_get_not_found(): void
    {
        $this->get(route('admin.custos.index'))->assertNotFound();

        $user = User::factory()->create();
        $this->actingAs($user)->get(route('admin.custos.index'))->assertNotFound();
    }

    public function test_payments_page_links_to_costs(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.pagamentos.index'))
            ->assertOk()
            ->assertSee(route('admin.custos.index', ['mes' => '2026-12']), false);
    }

    public function test_costs_per_organization_use_unit_costs_from_config(): void
    {
        $organization = Organization::factory()->create(['name' => 'Elétrica Silva']);
        UsageEvent::factory()->count(3)->for($organization)->create(['tokens' => 1000, 'occurred_at' => '2026-12-03 08:00:00']);
        UsageEvent::factory()->for($organization)->create(['units' => 2, 'tokens' => 500, 'occurred_at' => '2026-12-10 08:00:00']);
        UsageEvent::factory()->count(4)->for($organization)->whatsAppTemplate()->create(['occurred_at' => '2026-12-12 08:00:00']);
        UsageEvent::factory()->for($organization)->create(['units' => 50, 'occurred_at' => '2026-11-30 23:00:00']);

        $response = $this->actingAs($this->admin())->get(route('admin.custos.index'));

        $response->assertOk()->assertSee('Elétrica Silva');
        $row = collect($response->viewData('rows'))->firstWhere('organization.id', $organization->id);
        $this->assertSame(5, $row['ai_calls']);
        $this->assertSame(3500, $row['ai_tokens']);
        $this->assertSame(4, $row['templates']);
        $this->assertSame(0.05, $row['ai_cost']);
        $this->assertSame(0.2, $row['template_cost']);
        $this->assertSame(0.25, $row['cost']);
    }

    public function test_costs_are_isolated_by_organization(): void
    {
        $first = Organization::factory()->create();
        $second = Organization::factory()->create();
        UsageEvent::factory()->count(2)->for($first)->create(['occurred_at' => '2026-12-05 08:00:00']);
        UsageEvent::factory()->count(10)->for($second)->create(['occurred_at' => '2026-12-05 08:00:00']);

        $rows = collect($this->actingAs($this->admin())->get(route('admin.custos.index'))->viewData('rows'));

        $this->assertSame(2, $rows->firstWhere('organization.id', $first->id)['ai_calls']);
        $this->assertSame(10, $rows->firstWhere('organization.id', $second->id)['ai_calls']);
        $this->assertSame($second->id, $rows->first()['organization']->id, 'Maior custo primeiro.');
    }

    public function test_margin_compares_paid_charges_converted_to_cost_currency(): void
    {
        $brazil = Organization::factory()->create();
        $mexico = Organization::factory()->create();
        $trial = Organization::factory()->create();

        SubscriptionCharge::factory()->for($brazil)->create(['amount' => 6900, 'currency' => 'BRL', 'charged_at' => '2026-12-02 09:00:00']);
        SubscriptionCharge::factory()->for($brazil)->failed()->create(['amount' => 6900, 'currency' => 'BRL', 'charged_at' => '2026-12-03 09:00:00']);
        SubscriptionCharge::factory()->for($mexico)->create(['amount' => 1400, 'currency' => 'USD', 'charged_at' => '2026-12-02 09:00:00']);
        UsageEvent::factory()->count(100)->for($brazil)->create(['occurred_at' => '2026-12-05 08:00:00']);
        UsageEvent::factory()->count(20)->for($trial)->whatsAppTemplate()->create(['occurred_at' => '2026-12-05 08:00:00']);

        $response = $this->actingAs($this->admin())->get(route('admin.custos.index'));

        $rows = collect($response->viewData('rows'));
        $this->assertSame(69.0, $rows->firstWhere('organization.id', $brazil->id)['received']);
        $this->assertSame(68.0, $rows->firstWhere('organization.id', $brazil->id)['margin']);
        $this->assertSame(70.0, $rows->firstWhere('organization.id', $mexico->id)['margin']);
        $this->assertSame(-1.0, $rows->firstWhere('organization.id', $trial->id)['margin']);

        $totals = $response->viewData('totals');
        $this->assertSame(2.0, $totals['cost']);
        $this->assertSame(139.0, $totals['received']);
        $this->assertSame(137.0, $totals['margin']);
    }

    public function test_previous_month_and_empty_month(): void
    {
        $organization = Organization::factory()->create();
        UsageEvent::factory()->count(3)->for($organization)->create(['occurred_at' => '2026-11-15 08:00:00']);

        $november = $this->actingAs($this->admin())->get(route('admin.custos.index', ['mes' => '2026-11']));
        $this->assertSame(3, collect($november->viewData('rows'))->first()['ai_calls']);

        $this->actingAs($this->admin())
            ->get(route('admin.custos.index', ['mes' => '2027-03']))
            ->assertOk()
            ->assertViewHas('month', fn (Carbon $month): bool => $month->format('Y-m') === '2026-12')
            ->assertSee('Nenhum custo nem pagamento neste mês.');
    }

    public function test_usage_without_organization_is_ignored(): void
    {
        UsageEvent::factory()->create(['organization_id' => null, 'occurred_at' => '2026-12-05 08:00:00']);

        $response = $this->actingAs($this->admin())->get(route('admin.custos.index'));

        $this->assertCount(0, $response->viewData('rows'));
    }

    public function test_invalid_month_is_rejected(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.custos.index', ['mes' => 'dezembro']))
            ->assertSessionHasErrors('mes');
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }
}
