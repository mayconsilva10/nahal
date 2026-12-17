<?php

namespace Tests\Feature;

use App\Support\Demo\AppointmentRepository;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Tests\TestCase;

class WorkingHoursTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Segunda-feira, 14/12/2026, 07:00 (demonstração: Carlos 08–10, Fernanda 10:30–12, Roberto 14–15).
        Carbon::setTestNow('2026-12-14 07:00:00');
        $this->signIn();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_default_hours_are_shown_and_can_be_changed(): void
    {
        $this->get(route('agenda.index'))->assertSee(route('agenda.hours'), false);

        Livewire::test('pages::agenda.hours')
            ->assertSee('Seus horários de trabalho')
            ->assertSet('days.1', ['works' => true, 'start' => '08:00', 'end' => '18:00'])
            ->assertSet('days.6', ['works' => true, 'start' => '08:00', 'end' => '12:00'])
            ->assertSet('days.7.works', false)
            ->set('days.1.start', '07:00')
            ->set('days.1.end', '17:00')
            ->call('copyMondayToWeekdays')
            ->assertSet('days.5', ['works' => true, 'start' => '07:00', 'end' => '17:00'])
            ->set('days.6.works', false)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Horários guardados.');

        $appointments = app(AppointmentRepository::class);
        $this->assertSame(['start' => '07:00', 'end' => '17:00'], $appointments->workingHours()[3]);
        $this->assertNull($appointments->workingHours()[6]);
        $this->assertSame('Segunda-feira a sexta-feira: 07:00 às 17:00; Sábado a domingo: folga', $appointments->workingHoursSummary());
    }

    public function test_end_must_be_after_start(): void
    {
        Livewire::test('pages::agenda.hours')
            ->set('days.2.start', '18:00')
            ->set('days.2.end', '09:00')
            ->call('save')
            ->assertHasErrors(['days.2.end'])
            ->assertDontSee('Horários guardados.');

        $this->assertSame(['start' => '08:00', 'end' => '18:00'], app(AppointmentRepository::class)->workingHours()[2]);
    }

    public function test_free_times_follow_the_working_hours(): void
    {
        $appointments = app(AppointmentRepository::class);
        $today = CarbonImmutable::today();

        $this->assertSame(['12:00', '12:30', '13:00', '15:00'], $appointments->freeSlots($today, 60));
        $this->assertSame([], $appointments->freeSlots($today->next(CarbonImmutable::SUNDAY), 60));

        $windows = collect($appointments->freeWindows($today))
            ->map(fn (array $window): string => $window['start']->format('H:i').'-'.$window['end']->format('H:i'))
            ->all();
        $this->assertSame(['10:00-10:30', '12:00-14:00', '15:00-18:00'], $windows);

        $this->assertTrue($appointments->isWithinWorkingHours($today->setTime(16, 0), 120));
        $this->assertFalse($appointments->isWithinWorkingHours($today->setTime(17, 0), 120));

        $appointments->saveWorkingHours([1 => ['start' => '13:00', 'end' => '16:00']]);
        $this->assertSame(['13:00', '15:00'], $appointments->freeSlots($today, 60));
    }

    public function test_form_warns_when_the_time_is_outside_the_working_hours(): void
    {
        Livewire::withQueryParams(['dia' => '2026-12-15'])
            ->test('pages::agenda.form')
            ->set('time', '20:00')
            ->assertSee('Fora do seu horário de trabalho')
            ->set('time', '09:00')
            ->assertDontSee('Fora do seu horário de trabalho');
    }

    public function test_demo_shows_an_appointment_booked_by_the_assistant_until_the_provider_checks_it(): void
    {
        Livewire::test('pages::agenda.index')
            ->assertSee('O assistente mexeu na sua agenda')
            ->assertSee('Patrícia Rocha');

        Livewire::test('pages::agenda.show', ['appointment' => 4])
            ->assertSee('O assistente marcou Visita para avaliação para terça, 15/12 às 09:00.')
            ->assertSee('Patrícia escreveu:')
            ->call('confirmAssistantAction')
            ->assertSee('Pronto, conferido.')
            ->assertDontSee('data-revisar-ia', false)
            ->assertSee('Marcado pelo assistente');

        Livewire::test('pages::agenda.index')->assertDontSee('O assistente mexeu na sua agenda');
    }
}
