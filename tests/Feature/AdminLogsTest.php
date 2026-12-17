<?php

namespace Tests\Feature;

use App\Jobs\ProcessWhatsAppWebhook;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use App\Models\WebhookFailure;
use App\Support\Admin\LaravelLogReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

/**
 * Logs no admin: erros do log do Laravel (nível e dia), ações registradas (pessoa, ação, período) e falhas de webhooks.
 */
class AdminLogsTest extends TestCase
{
    use RefreshDatabase;

    private string $logDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-16 10:00:00');

        $this->logDirectory = storage_path('framework/testing/admin-logs-'.uniqid());
        File::ensureDirectoryExists($this->logDirectory);
        $this->app->instance(LaravelLogReader::class, new LaravelLogReader($this->logDirectory));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->logDirectory);
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_guest_and_regular_user_get_not_found(): void
    {
        $user = User::factory()->create();

        foreach (['admin.logs.erros', 'admin.logs.auditoria', 'admin.logs.webhooks', 'admin.logs.pedidos'] as $route) {
            $this->get(route($route))->assertNotFound();
            $this->actingAs($user)->get(route($route))->assertNotFound();
            auth()->logout();
        }
    }

    public function test_dashboard_links_to_logs(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.inicio'))
            ->assertOk()
            ->assertSee(route('admin.logs.erros'), false);
    }

    public function test_reads_sample_log_newest_first_with_stack_trace(): void
    {
        $this->writeSampleLog();

        $this->actingAs($this->admin())
            ->get(route('admin.logs.erros'))
            ->assertOk()
            ->assertSeeInOrder(['Falha no Gemini', 'Aviso de limite', 'Cliente sem telefone'])
            ->assertSee('#0 app/Support/Ai/GeminiClient.php(42)')
            ->assertSee('Error', false);
    }

    public function test_filters_errors_by_level_and_day(): void
    {
        $this->writeSampleLog();

        $this->actingAs($this->admin())
            ->get(route('admin.logs.erros', ['nivel' => 'warning']))
            ->assertOk()
            ->assertSee('Aviso de limite')
            ->assertDontSee('Falha no Gemini')
            ->assertDontSee('Cliente sem telefone');

        $this->actingAs($this->admin())
            ->get(route('admin.logs.erros', ['data' => '2026-12-14']))
            ->assertOk()
            ->assertSee('Cliente sem telefone')
            ->assertDontSee('Falha no Gemini');
    }

    public function test_reader_reads_only_the_end_of_large_files(): void
    {
        $lines = [];
        for ($i = 1; $i <= 2000; $i++) {
            $lines[] = sprintf('[2026-12-16 09:00:00] local.ERROR: Erro número %d', $i);
        }
        File::put($this->logDirectory.'/laravel.log', implode("\n", $lines)."\n");

        $entries = (new LaravelLogReader($this->logDirectory, maxBytes: 4096))->entries(limit: 1000);

        $this->assertNotEmpty($entries);
        $this->assertLessThan(2000, count($entries));
        $this->assertSame('Erro número 2000', $entries[0]['message']);
    }

    public function test_daily_log_file_of_the_chosen_day_is_used(): void
    {
        File::put($this->logDirectory.'/laravel-2026-12-15.log', "[2026-12-15 08:00:00] production.ERROR: Erro do arquivo diário\n");

        $this->actingAs($this->admin())
            ->get(route('admin.logs.erros', ['data' => '2026-12-15']))
            ->assertOk()
            ->assertSee('Erro do arquivo diário');
    }

    public function test_missing_log_file_and_invalid_level(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.logs.erros'))
            ->assertOk()
            ->assertSee('Ainda não existe arquivo de log.');

        $this->actingAs($this->admin())
            ->get(route('admin.logs.erros', ['nivel' => 'nada']))
            ->assertSessionHasErrors('nivel');
    }

    public function test_audit_filters_by_person_action_and_period(): void
    {
        $ana = User::factory()->admin()->create(['email' => 'ana@exemplo.com']);
        $bruno = User::factory()->admin()->create(['email' => 'bruno@exemplo.com']);

        AuditLog::factory()->for($ana)->create(['action' => 'coupon.created', 'created_at' => '2026-12-16 09:00:00']);
        AuditLog::factory()->for($bruno)->create(['action' => 'organization.paused', 'created_at' => '2026-12-16 09:30:00']);
        AuditLog::factory()->for($ana)->create(['action' => 'organization.paused', 'created_at' => '2026-12-01 09:00:00']);

        $this->actingAs($ana)
            ->get(route('admin.logs.auditoria', ['pessoa' => 'bruno']))
            ->assertOk()
            ->assertSee('1 ação')
            ->assertSee('data-admin-audit="organization.paused"', false)
            ->assertDontSee('data-admin-audit="coupon.created"', false);

        $this->actingAs($ana)
            ->get(route('admin.logs.auditoria', ['acao' => 'organization.paused']))
            ->assertOk()
            ->assertSee('2 ações');

        $this->actingAs($ana)
            ->get(route('admin.logs.auditoria', ['de' => '2026-12-10', 'ate' => '2026-12-16']))
            ->assertOk()
            ->assertSee('2 ações');

        $this->actingAs($ana)
            ->get(route('admin.logs.auditoria', ['de' => '2026-12-16', 'ate' => '2026-12-01']))
            ->assertSessionHasErrors('ate');
    }

    public function test_webhook_failures_filter_by_source_and_period(): void
    {
        WebhookFailure::record(WebhookFailure::STRIPE, '{"id":"evt_1","type":"invoice.paid"}', 'Assinatura inválida: teste');
        WebhookFailure::record(WebhookFailure::WHATSAPP, '{"object":"whatsapp_business_account"}', 'Falha no processamento');

        $this->actingAs($this->admin())
            ->get(route('admin.logs.webhooks'))
            ->assertOk()
            ->assertSee('2 falhas')
            ->assertSee('invoice.paid');

        $this->actingAs($this->admin())
            ->get(route('admin.logs.webhooks', ['origem' => 'whatsapp']))
            ->assertOk()
            ->assertSee('Falha no processamento')
            ->assertDontSee('invoice.paid');

        $this->actingAs($this->admin())
            ->get(route('admin.logs.webhooks', ['de' => '2026-12-17']))
            ->assertOk()
            ->assertSee('Nenhuma falha de webhook.');
    }

    public function test_whatsapp_webhook_with_invalid_signature_is_recorded(): void
    {
        config(['services.whatsapp.app_secret' => 'segredo']);

        $this->postJson('/webhooks/whatsapp', ['object' => 'whatsapp_business_account'], ['X-Hub-Signature-256' => 'sha256=errada'])
            ->assertForbidden();

        $this->assertDatabaseHas('webhook_failures', ['source' => WebhookFailure::WHATSAPP, 'reason' => 'Assinatura inválida.']);
    }

    public function test_whatsapp_job_that_fails_for_good_is_recorded(): void
    {
        (new ProcessWhatsAppWebhook(['object' => 'whatsapp_business_account']))->failed(new RuntimeException('Banco fora do ar'));

        $this->assertDatabaseHas('webhook_failures', ['source' => WebhookFailure::WHATSAPP, 'reason' => 'Banco fora do ar']);
    }

    public function test_data_requests_list_exports_and_deletions_with_filters(): void
    {
        $organization = Organization::factory()->create(['name' => 'Refrigeração Polar']);
        $owner = User::factory()->create(['email' => 'dono@polar.com']);

        AuditLog::factory()->for($owner)->create([
            'action' => 'privacy.data_exported',
            'target_type' => $organization->getMorphClass(),
            'target_id' => $organization->id,
            'created_at' => '2026-12-16 09:00:00',
        ]);
        AuditLog::factory()->create([
            'user_id' => null,
            'action' => 'privacy.account_deleted',
            'target_type' => Organization::class,
            'target_id' => 999,
            'data' => ['organization_id' => 999, 'organization_name' => 'Elétrica Antiga', 'requested_by' => 'ex@antiga.com', 'users_deleted' => 2, 'subscriptions_cancelled' => 1],
            'created_at' => '2026-12-02 09:00:00',
        ]);
        AuditLog::factory()->create(['action' => 'coupon.created', 'created_at' => '2026-12-16 09:30:00']);

        $this->actingAs($this->admin())
            ->get(route('admin.logs.pedidos'))
            ->assertOk()
            ->assertSee('2 pedidos')
            ->assertSee('Refrigeração Polar')
            ->assertSee(route('admin.clientes.show', $organization->id), false)
            ->assertSee('dono@polar.com')
            ->assertSee('Elétrica Antiga')
            ->assertSee('ex@antiga.com')
            ->assertSee('2 usuários')
            ->assertSee('1 plano cancelado')
            ->assertDontSee('coupon.created');

        $this->get(route('admin.logs.pedidos', ['tipo' => 'apagar']))
            ->assertOk()
            ->assertSee('1 pedido')
            ->assertSee('data-admin-data-request="apagar"', false)
            ->assertDontSee('data-admin-data-request="baixar"', false);

        $this->get(route('admin.logs.pedidos', ['de' => '2026-12-10']))
            ->assertOk()
            ->assertSee('1 pedido')
            ->assertSee('data-admin-data-request="baixar"', false);

        $this->get(route('admin.logs.pedidos', ['tipo' => 'outro']))->assertSessionHasErrors('tipo');
    }

    public function test_data_requests_empty_state(): void
    {
        $this->actingAs($this->admin())
            ->get(route('admin.logs.pedidos'))
            ->assertOk()
            ->assertSee('Nenhum pedido encontrado.')
            ->assertSee('Pedidos de dados');
    }

    private function writeSampleLog(): void
    {
        File::put($this->logDirectory.'/laravel.log', implode("\n", [
            '[2026-12-14 08:00:00] local.ERROR: Cliente sem telefone {"organization_id":3}',
            '[2026-12-16 09:00:00] local.WARNING: Aviso de limite',
            '[2026-12-16 09:30:00] local.ERROR: Falha no Gemini {"exception":"[object] (RuntimeException(code: 0))"}',
            '[stacktrace]',
            '#0 app/Support/Ai/GeminiClient.php(42): call()',
            '#1 {main}',
            '',
        ]));
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }
}
