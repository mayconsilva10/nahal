<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\ServiceOrder;
use App\Models\WhatsAppAccount;
use App\Support\MonthlyReport;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LiveReportsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-14 09:00:00');
        config(['services.whatsapp.live_mode' => true]);
        $this->organization = WhatsAppAccount::factory()->create()->organization;
        $this->signIn($this->organization);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_report_comes_from_the_organization_data(): void
    {
        $order = ServiceOrder::factory()->for($this->organization)->completed()->create(['total' => 500, 'client_name' => 'Ana Prado', 'service' => 'Limpeza de split']);
        ServiceOrder::factory()->for($this->organization)->completed()->create(['total' => 200, 'service' => 'Limpeza de split']);
        ServiceOrder::factory()->for($this->organization)->create(['total' => 999]);
        Payment::factory()->forServiceOrder($order)->create(['amount' => 400]);
        Payment::factory()->forServiceOrder($order)->create(['amount' => 100, 'paid_at' => '2026-11-10']);
        Quote::factory()->for($this->organization)->sent()->create();
        Quote::factory()->for($this->organization)->sent()->create(['status' => 'Aprovado', 'answered_at' => now()]);

        $this->assertSame(
            ['completed' => 2, 'quotes_sent' => 2, 'quotes_approved' => 1, 'received' => 400.0, 'outstanding' => 200.0],
            app(MonthlyReport::class)->totals(now())
        );

        Livewire::test('pages::reports.index')
            ->assertSeeInOrder(['Entrou', 'R$ 400,00', '+300% que novembro'])
            ->assertSee('De cada 10 orçamentos, <strong>5</strong> foram aceitos', false)
            ->assertSeeInOrder(['Serviços mais feitos', 'Limpeza de split', '2 vezes'])
            ->assertSeeInOrder(['Clientes que mais pagaram', 'Ana Prado', 'R$ 400,00']);
    }

    public function test_other_organizations_data_is_not_shown(): void
    {
        $otherOrder = ServiceOrder::factory()->completed()->create(['total' => 777, 'client_name' => 'Cliente de Outro', 'service' => 'Serviço de outro']);
        Payment::factory()->forServiceOrder($otherOrder)->create(['amount' => 111]);
        Quote::factory()->sent()->create();

        $this->assertSame(
            ['completed' => 0, 'quotes_sent' => 0, 'quotes_approved' => 0, 'received' => 0.0, 'outstanding' => 0.0],
            app(MonthlyReport::class)->totals(now())
        );

        Livewire::test('pages::reports.index')
            ->assertSee('Em dezembro de 2026 ainda não houve serviço feito')
            ->assertDontSee(['Cliente de Outro', 'Serviço de outro', 'R$ 111,00', 'R$ 777,00']);
    }
}
