<?php

namespace Tests\Feature;

use App\Models\Expense;
use App\Models\Organization;
use App\Models\User;
use App\Support\Formatter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Campos de valor, rótulos de moeda e exemplos seguem o país da organização (nunca "R$" fixo fora do Brasil).
 */
class CurrencyFieldsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.whatsapp.live_mode' => true]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function moneyForms(): array
    {
        return [
            'gasto' => ['financeiro.gastos.create'],
            'produto' => ['servicos.produtos.create'],
            'ordem de serviço' => ['ordens-de-servico.create'],
        ];
    }

    #[DataProvider('moneyForms')]
    public function test_money_fields_use_the_symbol_and_mask_of_mexico(string $route): void
    {
        $this->signInFrom('MX');

        $this->get(route($route))->assertOk()
            ->assertSee('($)')
            ->assertSee(Formatter::moneyMask('MX'))
            ->assertDontSee('R$');
    }

    public function test_spain_shows_the_euro_and_colombia_has_no_cents(): void
    {
        $this->signInFrom('ES');
        $this->get(route('financeiro.gastos.create'))->assertOk()->assertSee('(€)')->assertDontSee('R$');

        $this->signInFrom('CO');
        $this->get(route('financeiro.gastos.create'))->assertOk()->assertSee(Formatter::moneyMask('CO'));

        app()->setLocale('es');
        Livewire::test('pages::finance.expense-form')
            ->set('description', 'Cinta aislante')
            ->set('amount', '45.000')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertEquals(45000, Expense::sole()->amount);
    }

    public function test_brazil_keeps_the_real_symbol_and_mask(): void
    {
        $this->signInFrom('BR');

        $this->get(route('financeiro.gastos.create'))->assertOk()
            ->assertSee('(R$)')
            ->assertSee(Formatter::moneyMask('BR'));
    }

    public function test_quote_discount_and_import_examples_use_the_local_currency(): void
    {
        $this->signInFrom('ES');

        $this->get(route('orcamentos.create'))->assertOk()->assertSee('€')->assertDontSee('R$');
        $this->get(route('servicos.importar'))->assertOk()->assertSee('450,00 €')->assertDontSee('R$');
    }

    private function signInFrom(string $country): User
    {
        $organization = Organization::factory()->inCountry($country)->create();

        return $this->signIn(User::factory()->for($organization)->create([
            'locale' => $country === 'BR' ? 'pt_BR' : 'es',
        ]));
    }
}
