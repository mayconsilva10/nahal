<?php

namespace Tests\Feature;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Support\Demo\ExpenseRepository;
use App\Support\Demo\PaymentRepository;
use App\Support\Demo\ServiceOrderRepository;
use Carbon\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class FinanceTest extends TestCase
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

    public function test_finance_page_shows_the_totals_of_the_current_month(): void
    {
        $this->get(route('financeiro.index'))
            ->assertOk()
            ->assertSee('dezembro de 2026')
            ->assertSeeInOrder(['Entrou', 'R$ 1.580,00', 'Gastei', 'R$ 317,50', 'Sobrou', 'R$ 1.262,50'])
            ->assertSee(route('financeiro.gastos.create'), false);
    }

    public function test_month_selector_goes_back_and_forward_but_not_into_the_future(): void
    {
        Livewire::test('pages::finance.index')
            ->assertSet('month', '')
            ->assertDontSeeHtml('data-proximo-mes')
            ->call('moveMonth', 1)
            ->assertSet('month', '')
            ->call('moveMonth', -1)
            ->assertSet('month', '2026-11')
            ->assertSee('novembro de 2026')
            ->assertSeeInOrder(['Entrou', 'R$ 1.260,00', 'Gastei', 'R$ 480,00', 'Sobrou', 'R$ 780,00'])
            ->call('moveMonth', 1)
            ->assertSet('month', '');
    }

    public function test_month_that_spent_more_than_came_in_shows_what_was_missing(): void
    {
        app(ExpenseRepository::class)->create([
            'description' => 'Escada nova',
            'amount' => 300.0,
            'category' => ExpenseCategory::Tool,
            'spent_at' => Carbon::parse('2026-06-10'),
            'service_order_id' => null,
        ]);

        Livewire::withQueryParams(['mes' => '2026-06'])
            ->test('pages::finance.index')
            ->assertSeeInOrder(['Entrou', 'R$ 0,00', 'Gastei', 'R$ 300,00', 'Faltou', 'R$ 300,00'])
            ->assertSee('Nada entrou em junho de 2026');
    }

    public function test_invalid_or_future_month_in_the_address_falls_back_to_the_current_month(): void
    {
        $this->get(route('financeiro.index', ['mes' => '2027-03']))->assertOk()->assertSee('dezembro de 2026');
        $this->get(route('financeiro.index', ['mes' => 'abc']))->assertOk()->assertSee('dezembro de 2026');
        $this->get(route('financeiro.index', ['mes' => '2026-11']))->assertOk()->assertSee('R$ 480,00');
    }

    public function test_outstanding_lists_completed_orders_with_money_left_linking_to_the_order(): void
    {
        Livewire::test('pages::finance.index')
            ->assertSeeInOrder(['Falta receber', 'R$ 870,00', 'Roberto Alves', 'Troca de capacitor e carga de gás', 'Feito há 8 dias', 'R$ 720,00', 'Juliana Mendes', 'Feito há 3 dias', 'R$ 150,00'])
            ->assertSeeHtml('href="'.route('ordens-de-servico.show', 6).'"')
            ->assertSeeHtml('href="'.route('ordens-de-servico.show', 7).'"')
            ->assertDontSeeHtml('data-falta-receber="4"')
            ->assertDontSeeHtml('data-falta-receber="1"');
    }

    public function test_outstanding_disappears_when_every_completed_order_is_paid(): void
    {
        $payments = app(PaymentRepository::class);
        $orders = app(ServiceOrderRepository::class);
        $payments->register($orders->findOrFail(6), 720, PaymentMethod::Pix, now());
        $payments->register($orders->findOrFail(7), 150, PaymentMethod::Cash, now());

        Livewire::test('pages::finance.index')
            ->assertSee('Ninguém está devendo')
            ->assertSee('R$ 2.450,00');
    }

    public function test_tabs_list_payments_and_expenses_of_the_month(): void
    {
        Livewire::test('pages::finance.index')
            ->assertSet('tab', 'entradas')
            ->assertSee(['Fernanda Lima', 'Transferência', 'OS #5'])
            ->assertSeeHtml('data-entrada="4"')
            ->assertDontSee('Gasolina')
            ->call('setTab', 'gastos')
            ->assertSet('tab', 'gastos')
            ->assertSee(['Gasolina', 'Almoço na rua', 'Suporte e tubulação de cobre'])
            ->assertSeeHtml('href="'.route('financeiro.gastos.edit', 2).'"')
            ->assertDontSee('Bomba de vácuo')
            ->call('setTab', 'qualquer')
            ->assertSet('tab', 'entradas');
    }

    public function test_empty_expenses_tab_invites_to_note_an_expense(): void
    {
        Livewire::withQueryParams(['mes' => '2026-10', 'aba' => 'gastos'])
            ->test('pages::finance.index')
            ->assertSee('Nenhum gasto em outubro de 2026')
            ->assertSee(route('financeiro.gastos.create'), false);
    }

    public function test_notice_from_the_expense_form_is_shown(): void
    {
        Livewire::test('pages::finance.expense-form')
            ->set('description', 'Gasolina')
            ->set('amount', '80,00')
            ->call('save')
            ->assertRedirect(route('financeiro.index'));

        $this->get(route('financeiro.index'))->assertSee('Gasto de R$ 80,00 anotado.');
    }

    public function test_finance_is_linked_from_more_and_from_the_sidebar(): void
    {
        $this->get(route('mais'))
            ->assertOk()
            ->assertSee('Seu dinheiro')
            ->assertSee(route('financeiro.index'), false);

        $this->get(route('financeiro.index'))
            ->assertSeeHtml('href="'.route('financeiro.index').'"');
    }
}
