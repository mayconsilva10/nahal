<?php

namespace Tests\Feature;

use App\Support\Demo\ExpenseRepository;
use Carbon\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class ExpensesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-14 09:00:00');
        $this->signIn();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_demo_has_expenses_this_month_and_last_month(): void
    {
        $expenses = app(ExpenseRepository::class);

        $this->assertCount(3, $expenses->inMonth(now()));
        $this->assertSame(317.5, $expenses->totalInMonth(now()));
        $this->assertSame(480.0, $expenses->totalInMonth(now()->subMonthNoOverflow()));
        $this->assertSame(1, $expenses->find(1)['service_order_id']);
    }

    public function test_new_expense_form_starts_with_today_and_material(): void
    {
        $this->get(route('financeiro.gastos.create'))
            ->assertOk()
            ->assertSee('Anotar gasto')
            ->assertSee('O que foi?')
            ->assertSee('Combustível')
            ->assertSee('Não, foi um gasto geral')
            ->assertDontSee('data-acao="excluir-gasto"', false);

        Livewire::test('pages::finance.expense-form')
            ->assertSet('spentAt', '2026-12-14')
            ->assertSet('category', 'Material')
            ->assertSet('serviceOrderId', '');
    }

    public function test_expense_is_created(): void
    {
        Livewire::test('pages::finance.expense-form')
            ->set('description', '  Gasolina do carro ')
            ->set('amount', '1.250,50')
            ->set('spentAt', '2026-12-10')
            ->call('chooseCategory', 'Combustível')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $expense = app(ExpenseRepository::class)->all()->sortByDesc('id')->first();
        $this->assertSame('Gasolina do carro', $expense['description']);
        $this->assertSame(1250.5, $expense['amount']);
        $this->assertSame('Combustível', $expense['category']);
        $this->assertSame('2026-12-10', $expense['spent_at']->toDateString());
        $this->assertNull($expense['service_order_id']);
        $this->assertSame('Gasto de R$ 1.250,50 anotado.', session('finance_notice'));
    }

    public function test_expense_can_be_linked_to_a_service_order_from_the_link(): void
    {
        Livewire::withQueryParams(['os' => 6])->test('pages::finance.expense-form')
            ->assertSet('serviceOrderId', '6')
            ->set('description', 'Fita isolante')
            ->set('amount', '15,00')
            ->call('save')
            ->assertHasNoErrors();

        $expense = app(ExpenseRepository::class)->all()->firstWhere('description', 'Fita isolante');
        $this->assertSame(6, $expense['service_order_id']);
        $this->assertSame('Material', $expense['category']);
    }

    public function test_expense_validation(): void
    {
        Livewire::test('pages::finance.expense-form')
            ->set('description', '')
            ->set('amount', '')
            ->call('save')
            ->assertHasErrors(['description' => 'required', 'amount' => 'required']);

        Livewire::test('pages::finance.expense-form')
            ->set('description', 'Gasolina')
            ->set('amount', '0,00')
            ->call('save')
            ->assertHasErrors('amount');

        Livewire::test('pages::finance.expense-form')
            ->set('description', 'Gasolina')
            ->set('amount', '50,00')
            ->set('spentAt', '2026-12-15')
            ->call('save')
            ->assertHasErrors('spentAt');

        Livewire::test('pages::finance.expense-form')
            ->set('description', 'Gasolina')
            ->set('amount', '50,00')
            ->set('category', 'Viagem')
            ->set('serviceOrderId', '999')
            ->call('save')
            ->assertHasErrors(['category', 'serviceOrderId']);

        $this->assertCount(4, app(ExpenseRepository::class)->all());
    }

    public function test_expense_is_edited(): void
    {
        $this->get(route('financeiro.gastos.edit', 2))
            ->assertOk()
            ->assertSee('Corrigir gasto')
            ->assertSee('data-acao="excluir-gasto"', false);

        Livewire::test('pages::finance.expense-form', ['expense' => 2])
            ->assertSet('description', 'Gasolina')
            ->assertSet('amount', '120,00')
            ->assertSet('category', 'Combustível')
            ->set('amount', '135,00')
            ->set('serviceOrderId', '1')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $expense = app(ExpenseRepository::class)->find(2);
        $this->assertSame(135.0, $expense['amount']);
        $this->assertSame(1, $expense['service_order_id']);
        $this->assertSame('Gasto corrigido.', session('finance_notice'));
    }

    public function test_expense_is_deleted(): void
    {
        Livewire::test('pages::finance.expense-form', ['expense' => 3])
            ->call('remove')
            ->assertRedirect();

        $this->assertNull(app(ExpenseRepository::class)->find(3));
        $this->assertSame('Gasto excluído.', session('finance_notice'));
    }

    public function test_unknown_expense_returns_not_found(): void
    {
        $this->get(route('financeiro.gastos.edit', 999))->assertNotFound();
    }
}
