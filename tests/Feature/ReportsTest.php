<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Support\Demo\PaymentRepository;
use App\Support\MonthlyReport;
use Carbon\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class ReportsTest extends TestCase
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

    public function test_report_shows_the_numbers_of_the_current_month(): void
    {
        $this->get(route('relatorios.index'))
            ->assertOk()
            ->assertSee('dezembro de 2026')
            ->assertSeeInOrder(['Serviços feitos', '4', 'Novembro não teve'])
            ->assertSeeInOrder(['Orçamentos enviados', '4', '+300% que novembro', '1 aceito'])
            ->assertSee('De cada 10 orçamentos, <strong>3</strong> foram aceitos', false)
            ->assertSeeInOrder(['Entrou', 'R$ 1.580,00', 'Falta receber', 'R$ 870,00']);
    }

    public function test_totals_are_calculated_from_known_data(): void
    {
        $totals = app(MonthlyReport::class)->totals(now());

        $this->assertSame(['completed' => 4, 'quotes_sent' => 4, 'quotes_approved' => 1, 'received' => 1580.0, 'outstanding' => 870.0], $totals);
        $this->assertSame(3, MonthlyReport::approvedOutOfTen($totals));
        $this->assertNull(MonthlyReport::approvedOutOfTen(['quotes_sent' => 0, 'quotes_approved' => 0]));
    }

    public function test_comparison_with_the_previous_month(): void
    {
        $november = Carbon::parse('2026-11-01');

        $this->assertSame(['text' => '+20% que novembro', 'trend' => 'up'], MonthlyReport::comparison(120, 100, $november));
        $this->assertSame(['text' => '−25% que novembro', 'trend' => 'down'], MonthlyReport::comparison(75, 100, $november));
        $this->assertSame(['text' => 'Igual a novembro', 'trend' => 'same'], MonthlyReport::comparison(100, 100, $november));
        $this->assertSame(['text' => 'Novembro não teve', 'trend' => 'new'], MonthlyReport::comparison(10, 0, $november));
        $this->assertSame(['text' => 'Nada em novembro também', 'trend' => 'none'], MonthlyReport::comparison(0, 0, $november));
    }

    public function test_received_compares_with_payments_of_the_previous_month(): void
    {
        app(PaymentRepository::class)->register(['id' => 99, 'client_name' => 'Paulo Teste'], 1500, PaymentMethod::Pix, Carbon::parse('2026-11-20'));

        Livewire::test('pages::reports.index')
            ->assertSeeInOrder(['Entrou', 'R$ 1.580,00', '−43% que novembro'])
            ->call('moveMonth', -1)
            ->assertSet('month', '2026-11')
            ->assertSee('novembro de 2026')
            ->assertSeeInOrder(['Entrou', 'R$ 2.760,00', 'Falta receber'])
            ->assertSee('+104% que outubro')
            ->assertSeeInOrder(['Clientes que mais pagaram', 'Paulo Teste', 'R$ 1.500,00', 'Carlos Souza', 'R$ 800,00'])
            ->assertSee('Nenhum serviço feito em novembro de 2026');
    }

    public function test_bars_show_what_came_in_each_of_the_last_six_months(): void
    {
        app(PaymentRepository::class)->register(['id' => 99, 'client_name' => 'Paulo Teste'], 300, PaymentMethod::Cash, Carbon::parse('2026-08-05'));

        $bars = app(MonthlyReport::class)->receivedByMonth(now());

        $this->assertSame(['jul', 'ago', 'set', 'out', 'nov', 'dez'], array_column($bars, 'label'));
        $this->assertSame([540.0, 1280.0, 720.0, 1350.0, 1260.0, 1580.0], array_column($bars, 'total'));

        Livewire::test('pages::reports.index')
            ->assertSee('Quanto entrou nos últimos 6 meses')
            ->assertSeeHtml('data-barra="2026-07"')
            ->assertSeeHtml('data-barra="2026-12"')
            ->assertSeeInOrder(['agosto de 2026', 'R$ 1.280,00']);
    }

    public function test_top_services_and_top_clients_of_the_month(): void
    {
        $report = app(MonthlyReport::class);

        $this->assertSame([
            ['service' => 'Instalação de dois aparelhos split', 'count' => 1],
            ['service' => 'Limpeza de ar-condicionado', 'count' => 1],
            ['service' => 'Manutenção preventiva', 'count' => 1],
            ['service' => 'Troca de capacitor e carga de gás', 'count' => 1],
        ], $report->topServices(now()));

        $this->assertSame([
            ['client_name' => 'Fernanda Lima', 'total' => 1250.0],
            ['client_name' => 'Marcos Silva', 'total' => 180.0],
            ['client_name' => 'Juliana Mendes', 'total' => 150.0],
        ], $report->topClients(now()));

        Livewire::test('pages::reports.index')
            ->assertSeeInOrder(['Serviços mais feitos', 'Instalação de dois aparelhos split', '1 vez'])
            ->assertSeeInOrder(['Clientes que mais pagaram', 'Fernanda Lima', 'R$ 1.250,00', 'Marcos Silva', 'Juliana Mendes']);
    }

    public function test_month_without_data_shows_friendly_messages(): void
    {
        Livewire::withQueryParams(['mes' => '2026-06'])
            ->test('pages::reports.index')
            ->assertSee('Em junho de 2026 ainda não houve serviço feito')
            ->assertSee('Nenhum serviço feito em junho de 2026')
            ->assertSee('Nenhum pagamento em junho de 2026')
            ->assertSee('Nada em maio também')
            ->assertDontSeeHtml('data-de-cada-10');
    }

    public function test_month_selector_does_not_go_into_the_future(): void
    {
        $this->get(route('relatorios.index', ['mes' => '2027-02']))->assertOk()->assertSee('dezembro de 2026');

        Livewire::test('pages::reports.index')
            ->assertDontSeeHtml('data-proximo-mes')
            ->call('moveMonth', 1)
            ->assertSet('month', '');
    }

    public function test_reports_are_linked_from_more_and_from_the_sidebar(): void
    {
        $this->get(route('mais'))->assertSee(route('relatorios.index'), false);

        $this->get(route('relatorios.index'))->assertSeeHtml('href="'.route('relatorios.index').'"');
    }
}
