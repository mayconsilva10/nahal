<?php

namespace Tests\Feature;

use App\Enums\ExpenseCategory;
use App\Enums\PaymentMethod;
use App\Models\Expense;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Support\MonthlyReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Financeiro e relatórios em espanhol: sem nenhum texto em português. Pix só aparece para organizações do Brasil.
 */
class TranslatedFinanceScreensTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-14 09:00:00');
        config(['services.whatsapp.live_mode' => true]);
        $this->organization = Organization::factory()->inCountry('MX')->create(['activity' => 'Electricista']);
        $this->signIn(User::factory()->for($this->organization)->create(['locale' => 'es']));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function emptyScreens(): array
    {
        return [
            'financeiro' => ['financeiro.index', 'No entró nada en'],
            'anotar gasto' => ['financeiro.gastos.create', '¿Qué tipo de gasto?'],
            'relatórios' => ['relatorios.index', 'todavía no hubo servicios hechos'],
        ];
    }

    #[DataProvider('emptyScreens')]
    public function test_screen_in_spanish_has_no_portuguese_text(string $route, string $spanishPhrase): void
    {
        $response = $this->get(route($route), ['Accept-Language' => 'pt-BR'])->assertOk();

        $response->assertSee($spanishPhrase);
        $this->assertNoPortuguese($response);
    }

    public function test_finance_in_spanish_translates_payment_method_category_and_totals(): void
    {
        $order = ServiceOrder::factory()->for($this->organization)->completed()->create(['total' => 500, 'client_name' => 'Juana Pérez', 'service' => 'Cambio de contacto']);
        Payment::factory()->forServiceOrder($order)->create(['amount' => 120, 'method' => PaymentMethod::Cash]);
        Expense::factory()->for($this->organization)->create(['description' => 'Gasolina', 'amount' => 70, 'category' => ExpenseCategory::Fuel]);

        $entries = $this->get(route('financeiro.index'))->assertOk();
        $entries->assertSee('Entró')->assertSee('Gasté')->assertSee('Sobró')->assertSee('Falta cobrar')->assertSee('Efectivo')->assertSee('OS #'.$order->id);
        $this->assertNoPortuguese($entries);

        $expenses = $this->get(route('financeiro.index', ['aba' => 'gastos']))->assertOk();
        $expenses->assertSee('Combustible')->assertSee('Anotar otro gasto')->assertDontSee('Combustível');
        $this->assertNoPortuguese($expenses);
    }

    public function test_expense_form_in_spanish_shows_translated_categories_and_keeps_the_stored_value(): void
    {
        $this->get(route('financeiro.gastos.create'))->assertOk()
            ->assertSeeInOrder(['Material', 'Combustible', 'Herramienta', 'Comida', 'Otro']);

        app()->setLocale('es');

        Livewire::test('pages::finance.expense-form')
            ->set('description', 'Cinta aislante')
            ->set('amount', '35.00')
            ->call('chooseCategory', ExpenseCategory::Tool->value)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(ExpenseCategory::Tool, Expense::sole()->category);
        $this->assertStringStartsWith('Gasto de', session('finance_notice'));

        Livewire::test('pages::finance.expense-form')->call('save')
            ->assertHasErrors('description')
            ->assertSee('Cuenta qué fue, por ejemplo “Gasolina”.');
    }

    public function test_reports_in_spanish_translate_cards_comparison_and_rankings(): void
    {
        $order = ServiceOrder::factory()->for($this->organization)->completed()->create(['total' => 300, 'client_name' => 'Juana Pérez', 'service' => 'Cambio de contacto']);
        Payment::factory()->forServiceOrder($order)->create(['amount' => 300, 'method' => PaymentMethod::Transfer]);

        $response = $this->get(route('relatorios.index'))->assertOk();
        $response->assertSee('Servicios hechos')->assertSee('Presupuestos enviados')->assertSee('no tuvo')
            ->assertSee('1 vez')->assertSee('Clientes que más pagaron');
        $this->assertNoPortuguese($response);
    }

    public function test_comparison_phrases_follow_the_screen_language(): void
    {
        $november = Carbon::create(2026, 11, 1);

        app()->setLocale('es');
        $this->assertSame('+20% que noviembre', MonthlyReport::comparison(120, 100, $november)['text']);
        $this->assertSame('Igual que noviembre', MonthlyReport::comparison(100, 100, $november)['text']);
        $this->assertSame('Nada en noviembre tampoco', MonthlyReport::comparison(0, 0, $november)['text']);

        app()->setLocale('pt_BR');
        $this->assertSame('Novembro não teve', MonthlyReport::comparison(50, 0, $november)['text']);
        $this->assertSame('−50% que novembro', MonthlyReport::comparison(50, 100, $november)['text']);
    }

    public function test_pix_is_only_offered_to_brazilian_organizations(): void
    {
        $this->assertArrayNotHasKey(PaymentMethod::Pix->value, PaymentMethod::options('MX'));
        $this->assertArrayHasKey(PaymentMethod::Pix->value, PaymentMethod::options('BR'));
        $this->assertSame(PaymentMethod::Cash, PaymentMethod::defaultIn('ES'));
        $this->assertSame(PaymentMethod::Pix, PaymentMethod::defaultIn('BR'));

        $order = ServiceOrder::factory()->for($this->organization)->create(['total' => 450]);
        app()->setLocale('es');

        Livewire::test('pages::service-orders.show', ['serviceOrder' => $order->id])
            ->call('openPaymentForm')
            ->assertSet('paymentMethod', PaymentMethod::Cash->value)
            ->assertSee('Efectivo')
            ->assertDontSee('>Pix<', false)
            ->set('paymentMethod', PaymentMethod::Pix->value)
            ->call('registerPayment')
            ->assertHasErrors('paymentMethod');

        $this->assertSame(0, Payment::count());
    }

    public function test_brazilian_organization_still_registers_pix_by_default(): void
    {
        $brazilian = Organization::factory()->create();
        $this->signIn(User::factory()->for($brazilian)->create());
        $order = ServiceOrder::factory()->for($brazilian)->create(['total' => 200]);

        Livewire::test('pages::service-orders.show', ['serviceOrder' => $order->id])
            ->call('openPaymentForm')
            ->assertSet('paymentMethod', PaymentMethod::Pix->value)
            ->call('registerPayment')
            ->assertHasNoErrors();

        $this->assertSame(PaymentMethod::Pix, Payment::sole()->method);
        $this->assertSame($brazilian->id, Payment::sole()->organization_id);
    }
}
