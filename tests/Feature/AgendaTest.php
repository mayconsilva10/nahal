<?php

namespace Tests\Feature;

use App\Support\Dashboard;
use App\Support\Demo\AppointmentRepository;
use App\Support\Demo\QuoteRepository;
use App\Support\Demo\ServiceOrderRepository;
use Carbon\Carbon;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class AgendaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Segunda-feira, antes do primeiro compromisso do dia.
        Carbon::setTestNow('2026-12-14 07:00:00');
        $this->signIn();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_day_view_lists_today_appointments_in_order(): void
    {
        $this->get(route('agenda.index'))
            ->assertOk()
            ->assertSee('<title>Agenda · ServiceFlow</title>', false)
            ->assertSee('Hoje, 14 de dezembro')
            ->assertSeeInOrder([
                '08:00', 'até 10:00', 'Instalação de ar-condicionado', 'Carlos Souza', 'Rua das Palmeiras, 120', 'Confirmado',
                '10:30', 'Limpeza de ar-condicionado', 'Fernanda Lima', 'Av. Brasil, 560',
                '14:00', 'Manutenção preventiva', 'Roberto Alves', 'Rua São Pedro, 87', 'Agendado',
            ])
            ->assertSee(route('agenda.show', 1), false)
            ->assertSee('Agendar novo serviço')
            ->assertSee('Nenhum serviço esperando data.')
            ->assertDontSee('data-compromisso="4"', false)
            ->assertDontSee('data-aviso-conflito', false);
    }

    public function test_navigates_between_days_and_back_to_today(): void
    {
        $component = Livewire::test('pages::agenda.index')
            ->call('move', 1)
            ->assertSet('day', '2026-12-15')
            ->assertSee('Amanhã, 15 de dezembro')
            ->assertDontSee('Carlos Souza');

        $this->assertInOrder($component->html(), ['09:00', 'Visita para avaliação', 'Patrícia Rocha', '14:00', 'Manutenção preventiva', 'Marcos Silva', 'Cancelado']);

        $component->call('move', -1)->call('move', -1)
            ->assertSet('day', '2026-12-13')
            ->assertSee('Ontem, 13 de dezembro')
            ->assertSee('Nenhum compromisso neste dia')
            ->assertSee('Este dia já passou e ficou livre.');

        $component->call('goToToday')
            ->assertSet('day', '')
            ->assertSee('Carlos Souza');
    }

    public function test_day_can_be_opened_from_the_address(): void
    {
        Livewire::withQueryParams(['dia' => '2026-12-16'])
            ->test('pages::agenda.index')
            ->assertSee('Quarta-feira, 16 de dezembro')
            ->assertSee('Juliana Mendes');

        Livewire::withQueryParams(['dia' => '2026-02-31'])
            ->test('pages::agenda.index')
            ->assertSet('day', '')
            ->assertSee('Hoje, 14 de dezembro');
    }

    public function test_week_view_shows_every_day_of_the_week(): void
    {
        $component = Livewire::test('pages::agenda.index')
            ->call('setView', 'semana')
            ->assertSet('view', 'semana')
            ->assertSee('14 a 20 de dezembro');

        $this->assertInOrder($component->html(), ['14/12', 'Carlos Souza', 'Fernanda Lima', 'Roberto Alves', '15/12', 'Patrícia Rocha', '16/12', 'Juliana Mendes', '17/12', 'Fernanda Lima', '18/12', 'Livre', '20/12', 'Livre']);

        $component->call('move', 1)
            ->assertSet('day', '2026-12-21')
            ->assertSee('21 a 27 de dezembro')
            ->assertDontSee('Carlos Souza');

        $component->call('openDay', '2026-12-16')
            ->assertSet('view', 'dia')
            ->assertSet('day', '2026-12-16');
    }

    public function test_empty_agenda_can_be_simulated(): void
    {
        Livewire::withQueryParams(['simular' => 'vazio'])
            ->test('pages::agenda.index')
            ->assertSee('Nenhum compromisso hoje')
            ->assertSee('Agendar serviço')
            ->assertDontSee('Carlos Souza');
    }

    public function test_conflict_rule_detects_overlapping_times(): void
    {
        $appointments = app(AppointmentRepository::class);
        $today = now()->startOfDay();

        // 09:00–10:00 cai dentro da instalação do Carlos (08:00–10:00).
        $this->assertSame([1], $appointments->conflictsFor($today->copy()->setTime(9, 0), 60)->pluck('id')->all());

        // 10:00–10:30 começa quando a instalação termina e termina quando a limpeza começa: sem conflito.
        $this->assertTrue($appointments->conflictsFor($today->copy()->setTime(10, 0), 30)->isEmpty());

        // 09:30–11:00 pega os dois.
        $this->assertSame([1, 2], $appointments->conflictsFor($today->copy()->setTime(9, 30), 90)->pluck('id')->all());

        // Compromisso cancelado não ocupa horário (amanhã 14:00, Marcos Silva).
        $this->assertTrue($appointments->conflictsFor($today->copy()->addDay()->setTime(14, 0), 60)->isEmpty());

        // O próprio compromisso não conta ao remarcar.
        $this->assertTrue($appointments->conflictsFor($today->copy()->setTime(8, 0), 120, ignoreId: 1)->isEmpty());

        // Horários livres: nunca no passado nem ocupados.
        $this->assertSame(['12:00', '12:30', '13:00', '15:00'], $appointments->freeSlots($today, 60));
    }

    public function test_overlapping_appointments_are_marked_on_the_day(): void
    {
        app(AppointmentRepository::class)->save([
            'client_id' => 7,
            'client_name' => 'Antônio Ferreira',
            'service' => 'Recarga de gás',
            'address' => 'Rua Sete de Setembro, 410',
            'starts_at' => now()->startOfDay()->setTime(14, 30),
            'duration_minutes' => 60,
            'status' => 'Agendado',
            'notes' => null,
            'service_order_id' => null,
        ]);

        $this->get(route('agenda.index'))
            ->assertSee('Há compromissos no mesmo horário neste dia.')
            ->assertSee('Horário em conflito');

        Livewire::test('pages::agenda.show', ['appointment' => 3])
            ->assertSee('Horário em conflito')
            ->assertSee('Bate com Recarga de gás (Antônio Ferreira) das 14:30 às 15:30.');
    }

    public function test_new_appointment_explains_conflict_and_suggests_free_times(): void
    {
        $component = Livewire::withQueryParams(['cliente' => 4])
            ->test('pages::agenda.form')
            ->assertSet('clientId', '4')
            ->assertSet('address', 'Rua Barão de Jaguara, 1450 - Centro - Campinas - SP')
            ->set('service', 'Manutenção preventiva')
            ->assertSet('duration', 90)
            ->set('date', '2026-12-14')
            ->set('time', '09:30')
            ->assertSee('Esse horário bate com 2 compromissos')
            ->assertSee('Você já tem Instalação de ar-condicionado com Carlos Souza das 08:00 às 10:00.')
            ->assertSee('Você já tem Limpeza de ar-condicionado com Fernanda Lima das 10:30 às 12:00.')
            ->assertSee('data-horario-livre="12:00"', false);

        $component->call('save')
            ->assertHasErrors(['time'])
            ->assertSee('Esse horário já está ocupado.');

        $component->call('useSlot', '12:00')
            ->assertSet('time', '12:00')
            ->assertSee('Horário livre na sua agenda.')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('agenda.show', 9));

        $saved = app(AppointmentRepository::class)->find(9);
        $this->assertSame('Agendado', $saved['status']);
        $this->assertSame('2026-12-14 12:00', $saved['starts_at']->format('Y-m-d H:i'));
        $this->assertSame('Juliana Mendes', $saved['client_name']);
        $this->assertSame('Compromisso marcado para 14/12/2026 às 12:00. Avise Juliana pelo WhatsApp.', session('appointment_notice'));
    }

    public function test_conflict_can_be_accepted_on_purpose(): void
    {
        Livewire::withQueryParams(['cliente' => 7])
            ->test('pages::agenda.form')
            ->set('service', 'Limpeza de dreno')
            ->set('date', '2026-12-14')
            ->set('time', '08:30')
            ->set('allowConflict', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('agenda.show', 9));
    }

    public function test_form_validates_required_fields_and_past_times(): void
    {
        Livewire::test('pages::agenda.form')
            ->set('date', '')
            ->set('time', '')
            ->call('save')
            ->assertHasErrors(['clientId' => 'required', 'service' => 'required', 'date' => 'required', 'time' => 'required'])
            ->assertSee('Escolha o cliente do atendimento.');

        Livewire::test('pages::agenda.form')
            ->set('clientId', '1')
            ->set('service', '__outro')
            ->call('save')
            ->assertHasErrors(['customService' => 'required']);

        Livewire::test('pages::agenda.form')
            ->set('clientId', '1')
            ->set('service', 'Recarga de gás')
            ->set('date', '2026-12-13')
            ->set('time', '09:00')
            ->call('save')
            ->assertHasErrors(['time'])
            ->assertSee('Esse horário já passou.');
    }

    public function test_new_appointment_starts_on_the_requested_day_at_the_first_free_time(): void
    {
        Livewire::withQueryParams(['dia' => '2026-12-15'])
            ->test('pages::agenda.form')
            ->assertSet('date', '2026-12-15')
            ->assertSet('time', '08:00');

        Livewire::withQueryParams([])
            ->test('pages::agenda.form')
            ->assertSet('date', '2026-12-14')
            ->assertSet('time', '12:00');
    }

    public function test_service_order_without_date_can_be_scheduled(): void
    {
        $quote = app(QuoteRepository::class)->find(4);
        $order = app(ServiceOrderRepository::class)->createFromQuote($quote, 400.0, 'Rua São Pedro, 87');

        $this->get(route('agenda.index'))
            ->assertSee('Serviços aprovados sem data')
            ->assertSee(route('agenda.create', ['ordem' => $order['id']]), false);

        $attention = collect(app(Dashboard::class)->attentionItems())->firstWhere('key', 'ordem-'.$order['id']);
        $this->assertSame(route('agenda.create', ['ordem' => $order['id']]), $attention['url']);

        Livewire::withQueryParams(['ordem' => $order['id']])
            ->test('pages::agenda.form')
            ->assertSee('Agendando a ordem de serviço #'.$order['id'])
            ->assertSet('clientId', (string) $order['client_id'])
            ->assertSet('service', $order['service'])
            ->assertSet('address', 'Rua São Pedro, 87')
            ->set('date', '2026-12-16')
            ->set('time', '14:00')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('agenda.show', 9));

        $scheduled = app(ServiceOrderRepository::class)->find($order['id']);
        $this->assertSame('Agendado', $scheduled['status']);
        $this->assertSame('2026-12-16 14:00', $scheduled['scheduled_at']->format('Y-m-d H:i'));
        $this->assertSame($order['id'], app(AppointmentRepository::class)->find(9)['service_order_id']);
        $this->assertNull(collect(app(Dashboard::class)->attentionItems())->firstWhere('key', 'ordem-'.$order['id']));

        // Agendar de novo leva ao compromisso que já existe.
        Livewire::withQueryParams(['ordem' => $order['id']])
            ->test('pages::agenda.form')
            ->assertRedirect(route('agenda.show', 9));
    }

    public function test_status_can_be_confirmed_completed_and_cancelled(): void
    {
        Livewire::test('pages::agenda.show', ['appointment' => 3])
            ->assertSee('Manutenção preventiva')
            ->assertSee('14:00 – 15:00')
            ->assertSee('Rua São Pedro, 87')
            ->assertSee('Ordem de serviço #3')
            ->call('confirm')
            ->assertSee('Compromisso confirmado com o cliente.')
            ->assertSee('Conclui também a ordem de serviço #3.')
            ->call('complete')
            ->assertSee('Atendimento feito e ordem de serviço #3 concluída.')
            ->assertDontSee('Remarcar');

        $this->assertSame('Concluído', app(AppointmentRepository::class)->find(3)['status']);
        $this->assertSame('Concluído', app(ServiceOrderRepository::class)->find(3)['status']);

        // Compromisso futuro ainda não pode ser concluído.
        $this->assertSame(['confirm', 'reschedule', 'cancel'], AppointmentRepository::availableActions(app(AppointmentRepository::class)->find(4)));

        $this->expectException(InvalidArgumentException::class);
        app(AppointmentRepository::class)->changeStatus(4, 'complete');
    }

    public function test_cancelling_frees_the_service_order_and_rescheduling_reopens_it(): void
    {
        Livewire::test('pages::agenda.show', ['appointment' => 2])
            ->call('cancel')
            ->assertSee('Compromisso cancelado. O horário ficou livre.')
            ->assertSee('A ordem de serviço #2 voltou para “Aguardando execução”.')
            ->assertSee('Remarcar');

        $order = app(ServiceOrderRepository::class)->find(2);
        $this->assertSame('Aguardando execução', $order['status']);
        $this->assertNull($order['scheduled_at']);
        $this->assertTrue(app(AppointmentRepository::class)->conflictsFor(now()->startOfDay()->setTime(10, 30), 60)->isEmpty());

        Livewire::test('pages::agenda.form', ['appointment' => 2])
            ->assertSee('Remarcar compromisso')
            ->set('date', '2026-12-15')
            ->set('time', '10:00')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('agenda.show', 2));

        $this->assertSame('Agendado', app(AppointmentRepository::class)->find(2)['status']);
        $this->assertSame('Agendado', app(ServiceOrderRepository::class)->find(2)['status']);
        $this->assertSame('Compromisso remarcado para 15/12/2026 às 10:00.', session('appointment_notice'));
    }

    public function test_changing_a_confirmed_time_asks_to_confirm_again(): void
    {
        Livewire::test('pages::agenda.form', ['appointment' => 1])
            ->assertSee('O cliente já confirmou este horário.')
            ->set('notes', 'Levar suporte e escada.')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Confirmado', app(AppointmentRepository::class)->find(1)['status']);

        Livewire::test('pages::agenda.form', ['appointment' => 1])
            ->set('date', '2026-12-16')
            ->set('time', '13:00')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Agendado', app(AppointmentRepository::class)->find(1)['status']);
        $this->assertSame('Horário alterado para 16/12/2026 às 13:00. Confirme de novo com o cliente.', session('appointment_notice'));
    }

    public function test_completed_appointment_cannot_be_edited_and_missing_one_is_404(): void
    {
        Livewire::test('pages::agenda.form', ['appointment' => 5])
            ->assertRedirect(route('agenda.show', 5));

        $this->get(route('agenda.show', 999))->assertNotFound();
        $this->get(route('agenda.edit', 999))->assertNotFound();
    }

    public function test_upcoming_appointments_open_the_day_in_the_agenda(): void
    {
        $this->get(route('inicio'))
            ->assertSee(e(route('agenda.index', ['dia' => '2026-12-15'])), false);

        $this->get(route('clientes.show', 6))
            ->assertSee(e(route('agenda.index', ['dia' => '2026-12-15'])), false);
    }

    /**
     * Confere que os textos aparecem nesta ordem no HTML.
     *
     * @param  list<string>  $texts
     */
    private function assertInOrder(string $html, array $texts): void
    {
        $position = 0;

        foreach ($texts as $text) {
            $found = mb_strpos($html, e($text), $position);
            $this->assertNotFalse($found, 'Texto fora de ordem ou ausente: '.$text);
            $position = $found + mb_strlen(e($text));
        }
    }
}
