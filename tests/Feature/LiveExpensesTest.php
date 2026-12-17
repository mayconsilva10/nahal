<?php

namespace Tests\Feature;

use App\Enums\ExpenseCategory;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\ServiceOrder;
use App\Models\WhatsAppAccount;
use App\Support\Demo\ExpenseRepository;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LiveExpensesTest extends TestCase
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

    public function test_expense_is_saved_for_the_organization(): void
    {
        $order = ServiceOrder::factory()->for($this->organization)->create();

        Livewire::test('pages::finance.expense-form')
            ->set('description', 'Broca nova')
            ->set('amount', '45,90')
            ->call('chooseCategory', 'Ferramenta')
            ->set('serviceOrderId', (string) $order->id)
            ->call('save')
            ->assertHasNoErrors();

        $expense = Expense::sole();
        $this->assertSame($this->organization->id, $expense->organization_id);
        $this->assertSame($order->id, $expense->service_order_id);
        $this->assertSame('Broca nova', $expense->description);
        $this->assertSame(45.9, $expense->amount);
        $this->assertSame(ExpenseCategory::Tool, $expense->category);
        $this->assertSame('2026-12-14', $expense->spent_at->toDateString());
    }

    public function test_expense_is_edited_and_deleted(): void
    {
        $expense = Expense::factory()->for($this->organization)->create(['description' => 'Almoço', 'amount' => 30]);

        Livewire::test('pages::finance.expense-form', ['expense' => $expense->id])
            ->assertSet('amount', '30,00')
            ->set('amount', '35,00')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(35.0, $expense->refresh()->amount);

        Livewire::test('pages::finance.expense-form', ['expense' => $expense->id])->call('remove');

        $this->assertModelMissing($expense);
    }

    public function test_organization_does_not_see_or_touch_expenses_of_another_one(): void
    {
        Expense::factory()->for($this->organization)->create(['amount' => 10]);
        $otherExpense = Expense::factory()->create(['amount' => 123.45]);
        $otherOrder = ServiceOrder::factory()->create();

        $expenses = app(ExpenseRepository::class);
        $this->assertCount(1, $expenses->all());
        $this->assertSame(10.0, $expenses->totalInMonth(now()));
        $this->assertNull($expenses->find($otherExpense->id));

        $expenses->delete($otherExpense->id);
        $this->assertModelExists($otherExpense);

        $this->get(route('financeiro.gastos.edit', $otherExpense->id))->assertNotFound();

        Livewire::test('pages::finance.expense-form')
            ->assertDontSee('OS #'.$otherOrder->id)
            ->set('description', 'Gasolina')
            ->set('amount', '50,00')
            ->set('serviceOrderId', (string) $otherOrder->id)
            ->call('save')
            ->assertHasErrors('serviceOrderId');

        $this->expectException(ModelNotFoundException::class);
        $expenses->create([
            'description' => 'Gasolina',
            'amount' => 50.0,
            'category' => ExpenseCategory::Fuel,
            'spent_at' => now(),
            'service_order_id' => $otherOrder->id,
        ]);
    }
}
