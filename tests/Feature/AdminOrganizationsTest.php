<?php

namespace Tests\Feature;

use App\Enums\PlanPauseReason;
use App\Enums\PlanStatus;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Clientes no admin: lista com busca e filtros, ficha e as ações de plano (estender teste, pausar, reativar),
 * cada uma registrada no log de auditoria.
 */
class AdminOrganizationsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_guest_and_regular_user_get_not_found_on_client_pages(): void
    {
        $organization = Organization::factory()->create();

        $this->get(route('admin.clientes.index'))->assertNotFound();
        $this->post(route('admin.clientes.pausar', $organization), ['confirmar' => '1'])->assertNotFound();

        $user = User::factory()->for($organization)->create();
        $this->actingAs($user)->get(route('admin.clientes.index'))->assertNotFound();
        $this->actingAs($user)->get(route('admin.clientes.show', $organization))->assertNotFound();
        $this->actingAs($user)->post(route('admin.clientes.estender-teste', $organization), ['dias' => 7, 'confirmar' => '1'])->assertNotFound();
        $this->actingAs($user)->post(route('admin.clientes.reativar', $organization), ['confirmar' => '1'])->assertNotFound();

        $this->assertSame(PlanStatus::Trial, $organization->refresh()->plan_status);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_dashboard_links_to_the_client_list(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.inicio'))
            ->assertOk()
            ->assertSee(route('admin.clientes.index'), false);
    }

    public function test_list_shows_country_language_currency_status_and_usage(): void
    {
        Organization::factory()->inCountry('MX')->create(['name' => 'Clima Norte', 'trial_ends_at' => now()->addDays(5)]);
        Organization::factory()->paused(PlanPauseReason::PaymentFailed)->create(['name' => 'Gelo Sul']);

        $this->actingAs($this->admin())
            ->get(route('admin.clientes.index'))
            ->assertOk()
            ->assertSee('Clima Norte')
            ->assertSee('es · USD')
            ->assertSee('Teste grátis')
            ->assertSee('5 dias')
            ->assertSee('Gelo Sul')
            ->assertSee('Pagamento recusado')
            ->assertSee('0/300 conversas');
    }

    public function test_search_finds_by_name_or_user_email_and_filters_by_country_and_status(): void
    {
        Organization::factory()->create(['name' => 'Refrigeração Alfa']);
        $mexico = Organization::factory()->inCountry('MX')->create(['name' => 'Servicios Beta']);
        Organization::factory()->paused()->create(['name' => 'Gama Pausada']);
        User::factory()->for($mexico)->create(['email' => 'dono@beta.test']);

        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.clientes.index', ['busca' => 'Alfa']))
            ->assertSee('Refrigeração Alfa')->assertDontSee('Servicios Beta');

        $this->actingAs($admin)->get(route('admin.clientes.index', ['busca' => 'dono@beta']))
            ->assertSee('Servicios Beta')->assertDontSee('Refrigeração Alfa');

        $this->actingAs($admin)->get(route('admin.clientes.index', ['pais' => 'MX']))
            ->assertSee('Servicios Beta')->assertDontSee('Refrigeração Alfa')->assertDontSee('Gama Pausada');

        $this->actingAs($admin)->get(route('admin.clientes.index', ['situacao' => 'paused']))
            ->assertSee('Gama Pausada')->assertDontSee('Refrigeração Alfa')->assertDontSee('Servicios Beta');

        $this->actingAs($admin)->get(route('admin.clientes.index', ['busca' => 'ninguem-aqui']))
            ->assertSee('Nenhum cliente encontrado.');
    }

    public function test_show_page_lists_details_and_available_actions(): void
    {
        $organization = Organization::factory()->create(['name' => 'Ar Frio', 'trial_ends_at' => now()->addDays(3)]);

        $this->actingAs($this->admin())
            ->get(route('admin.clientes.show', $organization))
            ->assertOk()
            ->assertSee('Ar Frio')
            ->assertSee('data-admin-action="extend-trial"', false)
            ->assertSee('data-admin-action="pause"', false)
            ->assertDontSee('data-admin-action="reactivate"', false);
    }

    public function test_extending_the_trial_changes_the_organization_and_is_audited(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        $organization = Organization::factory()->paused(PlanPauseReason::TrialEnded)->create(['trial_ends_at' => now()->subDays(2)]);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.clientes.estender-teste', $organization), ['dias' => 7, 'confirmar' => '1'])
            ->assertRedirect(route('admin.clientes.show', $organization));

        $organization->refresh();
        $this->assertSame(PlanStatus::Trial, $organization->plan_status);
        $this->assertNull($organization->plan_pause_reason);
        $this->assertTrue($organization->trial_ends_at->equalTo(Carbon::parse('2026-12-17 12:00:00')));

        $log = AuditLog::sole();
        $this->assertSame('organization.trial_extended', $log->action);
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame($organization->id, $log->target_id);
        $this->assertSame(7, $log->data['days']);
    }

    public function test_extending_a_running_trial_adds_to_its_end(): void
    {
        Carbon::setTestNow('2026-12-10 12:00:00');
        $organization = Organization::factory()->create(['trial_ends_at' => now()->addDays(4)]);

        $this->actingAs($this->admin())
            ->post(route('admin.clientes.estender-teste', $organization), ['dias' => 10, 'confirmar' => '1']);

        $this->assertTrue($organization->refresh()->trial_ends_at->equalTo(Carbon::parse('2026-12-24 12:00:00')));
    }

    public function test_actions_require_confirmation(): void
    {
        $organization = Organization::factory()->create();

        $this->actingAs($this->admin())
            ->from(route('admin.clientes.show', $organization))
            ->post(route('admin.clientes.pausar', $organization))
            ->assertSessionHasErrors('confirmar');

        $this->actingAs($this->admin())
            ->post(route('admin.clientes.estender-teste', $organization), ['dias' => 999, 'confirmar' => '1'])
            ->assertSessionHasErrors('dias');

        $this->assertSame(PlanStatus::Trial, $organization->refresh()->plan_status);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_paying_client_cannot_have_the_trial_extended(): void
    {
        $organization = Organization::factory()->active()->create();

        $this->actingAs($this->admin())
            ->post(route('admin.clientes.estender-teste', $organization), ['dias' => 7, 'confirmar' => '1'])
            ->assertSessionHas('admin_error');

        $this->assertSame(PlanStatus::Active, $organization->refresh()->plan_status);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_pausing_and_reactivating_change_the_organization_and_are_audited(): void
    {
        $organization = Organization::factory()->create(['trial_ends_at' => now()->addDays(6)]);
        $other = Organization::factory()->create(['trial_ends_at' => now()->addDays(6)]);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.clientes.pausar', $organization), ['confirmar' => '1'])
            ->assertRedirect(route('admin.clientes.show', $organization));

        $organization->refresh();
        $this->assertSame(PlanStatus::Paused, $organization->plan_status);
        $this->assertSame(PlanPauseReason::Admin, $organization->plan_pause_reason);
        $this->assertTrue($organization->isAssistantPaused());
        $this->assertSame(PlanStatus::Trial, $other->refresh()->plan_status);

        $this->actingAs($admin)
            ->post(route('admin.clientes.reativar', $organization), ['confirmar' => '1'])
            ->assertRedirect(route('admin.clientes.show', $organization));

        $organization->refresh();
        $this->assertSame(PlanStatus::Trial, $organization->plan_status);
        $this->assertNull($organization->plan_pause_reason);

        $this->assertSame(
            ['organization.paused', 'organization.reactivated'],
            AuditLog::orderBy('id')->pluck('action')->all(),
        );
        $this->assertSame(2, AuditLog::where('target_id', $organization->id)->where('user_id', $admin->id)->count());
    }

    public function test_client_without_trial_days_or_paid_plan_cannot_be_reactivated(): void
    {
        $organization = Organization::factory()->paused(PlanPauseReason::TrialEnded)->create(['trial_ends_at' => now()->subDay()]);

        $this->actingAs($this->admin())
            ->post(route('admin.clientes.reativar', $organization), ['confirmar' => '1'])
            ->assertSessionHas('admin_error');

        $this->assertSame(PlanStatus::Paused, $organization->refresh()->plan_status);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_client_paused_by_the_team_sees_the_reason_without_the_pay_button(): void
    {
        $organization = Organization::factory()->paused(PlanPauseReason::Admin)->create();
        $this->signIn($organization);

        $this->get(route('inicio'))
            ->assertOk()
            ->assertSee('data-plan-paused="admin"', false)
            ->assertSee('Nossa equipe pausou seu assistente.')
            ->assertDontSee('data-reactivate-form', false)
            ->assertDontSee('Não conseguimos receber seu pagamento.');

        $this->get(route('meu-plano'))
            ->assertOk()
            ->assertSee('Fale com a gente')
            ->assertDontSee('data-plan-action="reactivate"', false);
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }
}
