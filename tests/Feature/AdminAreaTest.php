<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use App\Support\Admin\Audit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Base do admin: caminho secreto (ADMIN_PATH = "painel-teste" no phpunit.xml), 404 para quem não é admin,
 * noindex, limite de tentativas na entrada e log de auditoria.
 */
class AdminAreaTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_lives_under_the_secret_path(): void
    {
        $this->assertSame(url('/painel-teste'), route('admin.inicio'));
        $this->assertSame(url('/painel-teste/entrar'), route('admin.entrar'));
    }

    public function test_guest_gets_not_found_on_the_admin_pages(): void
    {
        $this->get(route('admin.inicio'))->assertNotFound();
        $this->post(route('admin.sair'))->assertNotFound();
    }

    public function test_regular_user_gets_not_found_on_every_admin_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.inicio'))->assertNotFound();
        $this->actingAs($user)->get(route('admin.entrar'))->assertNotFound();
        $this->actingAs($user)->post(route('admin.sair'))->assertNotFound();
    }

    public function test_admin_by_flag_or_by_email_list_sees_the_dashboard(): void
    {
        $byFlag = User::factory()->admin()->create();
        $byEmail = User::factory()->create(['email' => 'dona@serviceflow.test']);

        $this->actingAs($byFlag)->get(route('admin.inicio'))->assertOk()->assertSee('Área administrativa do ServiceFlow.');
        $this->actingAs($byEmail)->get(route('admin.inicio'))->assertOk();
    }

    public function test_admin_pages_are_hidden_from_search_engines(): void
    {
        $this->get(route('admin.entrar'))
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.inicio'))
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }

    public function test_admin_path_is_not_listed_in_robots_txt_nor_linked_in_the_app(): void
    {
        $this->get(route('robots'))->assertOk()->assertDontSee('painel-teste');

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('mais'))
            ->assertDontSee('painel-teste');
    }

    public function test_admin_signs_in_and_the_login_is_audited(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'equipe@serviceflow.test']);

        $this->post(route('admin.entrar.enviar'), ['email' => 'EQUIPE@serviceflow.test', 'password' => 'password'])
            ->assertRedirect(route('admin.inicio'));

        $this->assertAuthenticatedAs($admin);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'admin.login',
            'target_type' => $admin->getMorphClass(),
            'target_id' => $admin->id,
        ]);
    }

    public function test_signed_in_admin_opening_the_login_goes_to_the_dashboard(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('admin.entrar'))
            ->assertRedirect(route('admin.inicio'));
    }

    public function test_regular_user_with_right_password_cannot_sign_in_to_the_admin(): void
    {
        $user = User::factory()->create(['email' => 'cliente@serviceflow.test']);

        $this->from(route('admin.entrar'))
            ->post(route('admin.entrar.enviar'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('admin.entrar'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.login_failed', 'user_id' => null]);
    }

    public function test_admin_login_is_rate_limited(): void
    {
        RateLimiter::clear('admin|equipe@serviceflow.test|127.0.0.1');
        User::factory()->admin()->create(['email' => 'equipe@serviceflow.test']);

        foreach (range(1, config('admin.login_max_attempts')) as $attempt) {
            $this->post(route('admin.entrar.enviar'), ['email' => 'equipe@serviceflow.test', 'password' => 'errada'])
                ->assertSessionHasErrors('email');
        }

        $this->post(route('admin.entrar.enviar'), ['email' => 'equipe@serviceflow.test', 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Muitas tentativas. Espere 60 segundos e tente de novo.']);

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'admin.login_locked']);
    }

    public function test_admin_logout_is_audited(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.sair'))->assertRedirect(route('admin.entrar'));

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['user_id' => $admin->id, 'action' => 'admin.logout']);
    }

    public function test_audit_records_actor_target_details_and_ip(): void
    {
        $admin = User::factory()->admin()->create();
        $organization = Organization::factory()->create();
        $this->actingAs($admin);

        $log = Audit::record('organization.plan_changed', $organization, ['from' => 'trial', 'to' => 'active']);

        $this->assertSame($admin->id, $log->user_id);
        $this->assertTrue($log->target->is($organization));
        $this->assertSame(['from' => 'trial', 'to' => 'active'], $log->fresh()->data);
        $this->assertSame('127.0.0.1', $log->ip_address);
        $this->assertNotNull($log->created_at);
    }

    public function test_dashboard_lists_recent_actions(): void
    {
        $admin = User::factory()->admin()->create();
        AuditLog::factory()->for($admin)->create(['action' => 'coupon.created']);

        $this->actingAs($admin)->get(route('admin.inicio'))->assertSee('coupon.created');
    }
}
