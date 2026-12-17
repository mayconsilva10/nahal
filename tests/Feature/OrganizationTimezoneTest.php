<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Organization;
use App\Models\Service;
use App\Models\WhatsAppAccount;
use App\Support\Ai\ConversationAssistant;
use App\Support\Demo\AppointmentRepository;
use App\Support\Formatter;
use App\Support\Localization;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Agenda no fuso da organização: as datas ficam gravadas no fuso do sistema (São Paulo) e a agenda,
 * o "hoje", os horários livres e a exibição usam o fuso do país da organização.
 */
class OrganizationTimezoneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Segunda-feira, 14/12/2026, 09:00 em São Paulo (06:00 na Cidade do México, 13:00 em Madri).
        Carbon::setTestNow(Carbon::parse('2026-12-14 09:00:00', 'America/Sao_Paulo'));
        config(['services.whatsapp.live_mode' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_each_country_uses_its_own_timezone(): void
    {
        $expected = ['BR' => 'America/Sao_Paulo', 'MX' => 'America/Mexico_City', 'CO' => 'America/Bogota', 'ES' => 'Europe/Madrid'];

        foreach ($expected as $country => $timezone) {
            $this->signIn(Organization::factory()->inCountry($country)->create());

            $this->assertSame($timezone, Localization::organizationTimezone());
            $this->assertSame($timezone, Localization::now()->timezoneName);
        }
    }

    public function test_times_are_shown_in_the_organization_timezone(): void
    {
        $stored = Carbon::parse('2026-12-14 08:00:00');

        $this->signIn(Organization::factory()->inCountry('ES')->create());
        $this->assertSame('12:00', Formatter::time($stored));
        $this->assertSame('14/12/2026 às 12:00', Formatter::dateTime($stored));

        $this->signIn(Organization::factory()->inCountry('MX')->create());
        $this->assertSame('05:00', Formatter::time($stored));

        $this->signIn(Organization::factory()->inCountry('BR')->create());
        $this->assertSame('08:00', Formatter::time($stored));
    }

    public function test_appointment_typed_in_mexico_is_stored_in_the_system_timezone_and_shown_as_typed(): void
    {
        $organization = Organization::factory()->inCountry('MX')->create();
        $this->signIn($organization);
        $contact = Contact::factory()->for($organization)->create(['name' => 'Bruna Prado']);

        Livewire::test('pages::agenda.form')
            ->set('clientId', (string) $contact->id)
            ->set('service', '__outro')
            ->set('customService', 'Limpeza de split')
            ->set('date', '2026-12-14')
            ->set('time', '10:00')
            ->call('save')
            ->assertHasNoErrors();

        $appointment = Appointment::sole();
        $this->assertSame('2026-12-14 13:00', Carbon::parse($appointment->getRawOriginal('starts_at'))->format('Y-m-d H:i'));

        $record = app(AppointmentRepository::class)->find($appointment->id);
        $this->assertSame('2026-12-14 10:00', $record['starts_at']->format('Y-m-d H:i'));

        $this->get(route('agenda.show', $appointment->id))->assertOk()->assertSee('10:00')->assertDontSee('13:00');
    }

    public function test_today_follows_the_organization_clock(): void
    {
        // 01:00 de terça em São Paulo ainda é 22:00 de segunda na Cidade do México.
        Carbon::setTestNow(Carbon::parse('2026-12-15 01:00:00', 'America/Sao_Paulo'));

        $mexico = Organization::factory()->inCountry('MX')->create();
        Appointment::factory()->for($mexico)->create(['starts_at' => '2026-12-14 23:00', 'duration_minutes' => 60, 'status' => 'Agendado']);
        $brazil = Organization::factory()->create();
        Appointment::factory()->for($brazil)->create(['starts_at' => '2026-12-14 23:00', 'duration_minutes' => 60, 'status' => 'Agendado']);

        $this->signIn($mexico);
        $this->assertCount(1, app(AppointmentRepository::class)->today());

        $this->signIn($brazil);
        $this->assertCount(0, app(AppointmentRepository::class)->today());
    }

    public function test_assistant_books_in_the_organization_timezone(): void
    {
        config(['services.gemini.key' => 'test-key']);
        $account = WhatsAppAccount::factory()->for(Organization::factory()->inCountry('MX'))->create();
        $organization = $account->organization;
        $conversation = Conversation::factory()->for($account, 'whatsappAccount')->create();
        Service::factory()->for($organization)->create(['name' => 'Limpieza de split', 'price_type' => 'fixed', 'price' => 900, 'duration' => '1 hora']);

        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [[
            'content' => ['role' => 'model', 'parts' => [['text' => json_encode([
                'action' => 'reply', 'reply' => 'Listo, quedó el miércoles a las 10.', 'reason' => 'Cliente eligió horario.',
                'appointment' => ['action' => 'book', 'date' => '16/12/2026', 'time' => '10:00', 'service' => 'Limpieza de split', 'address' => '', 'client_words' => 'El miércoles a las 10'],
            ])]]],
            'finishReason' => 'STOP',
        ]]])]);

        $message = Message::factory()->for($conversation)->create(['body' => 'El miércoles a las 10', 'sent_at' => now()->subMinute()]);
        app(ConversationAssistant::class)->analyze($message);

        $appointment = Appointment::sole();
        $this->assertSame('2026-12-16 13:00:00', Carbon::parse($appointment->getRawOriginal('starts_at'))->format('Y-m-d H:i:s'));

        Http::assertSent(function (Request $request): bool {
            $payload = json_encode($request->data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            // Hoje às 06:00 no México: o expediente de segunda (08:00 às 18:00) ainda está inteiro.
            return str_contains($payload, '14/12/2026: das 08:00 às 18:00')
                && str_contains($payload, 'Hoje é ');
        });
    }
}
