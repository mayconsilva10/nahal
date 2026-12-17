<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\ServiceOrder;
use App\Models\WhatsAppAccount;
use App\Support\Demo\PaymentRepository;
use App\Support\Demo\ServiceOrderRepository;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LiveFinanceTest extends TestCase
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

    public function test_totals_and_outstanding_come_from_the_organization_data(): void
    {
        $paidPart = ServiceOrder::factory()->for($this->organization)->completed()->create(['total' => 500, 'client_name' => 'Ana Prado']);
        $paidAll = ServiceOrder::factory()->for($this->organization)->completed()->create(['total' => 200]);
        ServiceOrder::factory()->for($this->organization)->create(['total' => 999]);

        Payment::factory()->forServiceOrder($paidPart)->create(['amount' => 120]);
        Payment::factory()->forServiceOrder($paidAll)->create(['amount' => 200]);
        Payment::factory()->forServiceOrder($paidAll)->create(['amount' => 50, 'paid_at' => '2026-11-20']);
        Expense::factory()->for($this->organization)->create(['amount' => 70, 'spent_at' => '2026-12-03']);

        $outstanding = app(PaymentRepository::class)->outstanding(app(ServiceOrderRepository::class)->withStatus('Concluído'));
        $this->assertSame([$paidPart->id], $outstanding->pluck('order.id')->all());
        $this->assertSame(380.0, $outstanding->first()['remaining']);
        $this->assertSame(2, $outstanding->first()['days']);

        Livewire::test('pages::finance.index')
            ->assertSeeInOrder(['Entrou', 'R$ 320,00', 'Gastei', 'R$ 70,00', 'Sobrou', 'R$ 250,00'])
            ->assertSeeInOrder(['Falta receber', 'R$ 380,00', 'Ana Prado', 'Feito há 2 dias'])
            ->assertDontSee('R$ 999,00')
            ->call('moveMonth', -1)
            ->assertSeeInOrder(['Entrou', 'R$ 50,00']);
    }

    public function test_other_organizations_data_is_not_shown(): void
    {
        $otherOrder = ServiceOrder::factory()->completed()->create(['total' => 777, 'client_name' => 'Cliente de Outro']);
        Payment::factory()->forServiceOrder($otherOrder)->create(['amount' => 111, 'client_name' => 'Pagador de Outro']);
        Expense::factory()->create(['amount' => 222, 'description' => 'Gasto de outro']);

        $this->assertSame([], app(PaymentRepository::class)->paidByServiceOrder());

        Livewire::test('pages::finance.index')
            ->assertSeeInOrder(['Entrou', 'R$ 0,00', 'Gastei', 'R$ 0,00'])
            ->assertSee('Ninguém está devendo')
            ->assertDontSee(['Cliente de Outro', 'Pagador de Outro', 'R$ 777,00', 'R$ 111,00'])
            ->call('setTab', 'gastos')
            ->assertDontSee('Gasto de outro')
            ->assertSee('Nenhum gasto em dezembro de 2026');
    }
}
