<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\WhatsAppAccount;
use App\Support\Ai\ConversationAssistant;
use App\Support\Dashboard;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class AssistantSchedulingTest extends TestCase
{
    use RefreshDatabase;

    private const GEMINI_URL = 'generativelanguage.googleapis.com/*';

    private Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();

        // Segunda-feira, 14/12/2026, 09:00.
        Carbon::setTestNow('2026-12-14 09:00:00');
        config(['services.gemini.key' => 'test-key', 'services.whatsapp.live_mode' => true]);

        $account = WhatsAppAccount::factory()->create();
        $this->signIn($account->organization);
        $this->conversation = Conversation::factory()->for($account, 'whatsappAccount')->create();
        $this->conversation->contact->update(['name' => 'Bruna Prado', 'address' => 'Rua das Flores, 10', 'city' => 'Campinas']);
        Service::factory()->for($account->organization)->create(['name' => 'Limpeza de split', 'price_type' => 'fixed', 'price' => 180, 'duration' => '2 horas']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_assistant_books_the_free_time_the_client_chose_and_tells_the_provider(): void
    {
        $this->fakeAi(['action' => 'book', 'date' => '16/12/2026', 'time' => '10:00', 'service' => 'Limpeza de split', 'address' => '', 'client_words' => 'Pode ser quarta às 10h'],
            reply: 'Prontinho, marquei sua limpeza para quarta, 16/12, às 10h.');

        app(ConversationAssistant::class)->analyze($this->clientSays('Pode ser quarta às 10h'));

        $appointment = Appointment::sole();
        $this->assertSame('2026-12-16 10:00', $appointment->starts_at->format('Y-m-d H:i'));
        $this->assertSame(120, $appointment->duration_minutes);
        $this->assertSame('Agendado', $appointment->status);
        $this->assertSame('Limpeza de split', $appointment->service);
        $this->assertSame('Rua das Flores, 10 - Campinas', $appointment->address);
        $this->assertSame($this->conversation->contact_id, $appointment->contact_id);
        $this->assertSame($this->conversation->id, $appointment->conversation_id);
        $this->assertTrue($appointment->booked_by_assistant);
        $this->assertSame('booked', $appointment->assistant_action);
        $this->assertSame('Pode ser quarta às 10h', $appointment->assistant_evidence);
        $this->assertNull($appointment->assistant_reviewed_at);

        $conversation = $this->conversation->fresh();
        $this->assertSame('Prontinho, marquei sua limpeza para quarta, 16/12, às 10h.', $conversation->suggestion_body);
        $this->assertStringContainsString('O assistente marcou Limpeza de split para quarta, 16/12 às 10:00.', $conversation->suggestion_reason);

        Http::assertSent(function (Request $request): bool {
            $payload = json_encode($request->data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return str_contains($payload, 'Agenda (para marcar horário)')
                && str_contains($payload, 'Quarta-feira, 16/12/2026: das 08:00 às 18:00')
                && str_contains($payload, '"appointment"');
        });

        $item = collect(app(Dashboard::class)->attentionItems())->firstWhere('title', 'O assistente marcou Bruna Prado');
        $this->assertNotNull($item);
        $this->assertSame(route('agenda.show', $appointment->id), $item['url']);
        $this->assertStringContainsString('“Pode ser quarta às 10h”', $item['description']);
    }

    public function test_with_auto_reply_the_client_gets_the_confirmation_right_away(): void
    {
        $this->conversation->organization->update(['auto_reply' => true]);
        Http::fake([
            self::GEMINI_URL => $this->geminiJson($this->aiAnswer(
                ['action' => 'book', 'date' => '16/12/2026', 'time' => '14:00', 'service' => 'Limpeza de split', 'address' => 'Av. Brasil, 500', 'client_words' => 'Quarta às 14h'],
                'Prontinho, marquei para quarta, 16/12, às 14h.',
            )),
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.AGENDA1']]]),
        ]);

        app(ConversationAssistant::class)->analyze($this->clientSays('Quarta às 14h'));

        Http::assertSent(fn (Request $request): bool => ($request['text']['body'] ?? null) === 'Prontinho, marquei para quarta, 16/12, às 14h.');
        $this->assertSame('Av. Brasil, 500', Appointment::sole()->address);

        $this->get(route('agenda.index'))
            ->assertSee('O assistente mexeu na sua agenda')
            ->assertSee('O assistente marcou Limpeza de split para quarta, 16/12 às 14:00.');
    }

    public function test_busy_time_is_not_booked_and_the_client_gets_free_times_instead(): void
    {
        Appointment::factory()->for($this->conversation->organization)->create(['starts_at' => '2026-12-16 09:00', 'duration_minutes' => 120]);
        $this->fakeAi(['action' => 'book', 'date' => '16/12/2026', 'time' => '10:00', 'service' => 'Limpeza de split', 'address' => '', 'client_words' => 'Quarta às 10h'],
            reply: 'Marquei para quarta às 10h!');

        app(ConversationAssistant::class)->analyze($this->clientSays('Quarta às 10h'));

        $this->assertSame(1, Appointment::count());
        $conversation = $this->conversation->fresh();
        $this->assertSame('Esse horário não está livre. Tenho quarta, 16/12 às 11:00, quarta, 16/12 às 11:30 ou quarta, 16/12 às 12:00. Qual fica melhor para você?', $conversation->suggestion_body);
        $this->assertStringContainsString('esse horário não está livre', $conversation->suggestion_reason);
        $this->assertFalse($conversation->needs_human);
    }

    public function test_time_outside_working_hours_is_not_booked(): void
    {
        // Domingo é folga no horário padrão; sábado termina ao meio-dia.
        $this->fakeAi(['action' => 'book', 'date' => '20/12/2026', 'time' => '10:00', 'service' => 'Limpeza de split', 'address' => '', 'client_words' => 'Domingo às 10h'], reply: 'Marquei!');

        app(ConversationAssistant::class)->analyze($this->clientSays('Domingo às 10h'));

        $this->assertSame(0, Appointment::count());
        $this->assertStringStartsWith('Esse horário não está livre. Tenho segunda, 21/12 às 08:00', $this->conversation->fresh()->suggestion_body);

        $this->fakeAi(['action' => 'book', 'date' => '19/12/2026', 'time' => '11:00', 'service' => 'Limpeza de split', 'address' => '', 'client_words' => 'Sábado às 11h'], reply: 'Marquei!');
        app(ConversationAssistant::class)->analyze($this->clientSays('Sábado às 11h'));

        $this->assertSame(0, Appointment::count());
    }

    public function test_assistant_reschedules_and_the_provider_can_undo(): void
    {
        $appointment = Appointment::factory()->for($this->conversation->organization)->create([
            'contact_id' => $this->conversation->contact_id,
            'starts_at' => '2026-12-15 09:00',
            'status' => 'Confirmado',
        ]);
        $this->fakeAi(['action' => 'reschedule', 'appointment_id' => $appointment->id, 'date' => '17/12/2026', 'time' => '15:00', 'service' => 'Limpeza de ar-condicionado', 'address' => '', 'client_words' => 'Dá pra passar para quinta às 15h?'],
            reply: 'Sem problema, remarquei para quinta, 17/12, às 15h.');

        app(ConversationAssistant::class)->analyze($this->clientSays('Dá pra passar para quinta às 15h?'));

        $appointment->refresh();
        $this->assertSame('2026-12-17 15:00', $appointment->starts_at->format('Y-m-d H:i'));
        $this->assertSame('Agendado', $appointment->status);
        $this->assertSame('rescheduled', $appointment->assistant_action);
        $this->assertSame('2026-12-15 09:00', $appointment->assistant_previous_starts_at->format('Y-m-d H:i'));

        Livewire::test('pages::agenda.show', ['appointment' => $appointment->id])
            ->assertSee('O assistente remarcou Limpeza de ar-condicionado para quinta, 17/12 às 15:00 (era terça, 15/12 às 09:00).')
            ->assertSee('Bruna escreveu: “Dá pra passar para quinta às 15h?”')
            ->call('undoAssistantAction')
            ->assertSee('O compromisso voltou para terça, 15/12 às 09:00. Avise Bruna pela conversa.')
            ->assertDontSee('data-revisar-ia', false);

        $appointment->refresh();
        $this->assertSame('2026-12-15 09:00', $appointment->starts_at->format('Y-m-d H:i'));
        $this->assertSame('Confirmado', $appointment->status);
        $this->assertNotNull($appointment->assistant_reviewed_at);
    }

    public function test_assistant_cancels_at_the_client_request_and_the_service_order_waits_for_a_date_again(): void
    {
        $order = ServiceOrder::factory()->for($this->conversation->organization)->create([
            'contact_id' => $this->conversation->contact_id,
            'status' => 'Agendado',
            'scheduled_at' => '2026-12-15 09:00',
        ]);
        $appointment = Appointment::factory()->for($this->conversation->organization)->create([
            'contact_id' => $this->conversation->contact_id,
            'service_order_id' => $order->id,
            'starts_at' => '2026-12-15 09:00',
        ]);
        $this->fakeAi(['action' => 'cancel', 'appointment_id' => $appointment->id, 'date' => '', 'time' => '', 'service' => '', 'address' => '', 'client_words' => 'Preciso desmarcar amanhã'],
            reply: 'Tudo bem, desmarquei. Quando quiser, é só chamar.');

        app(ConversationAssistant::class)->analyze($this->clientSays('Preciso desmarcar amanhã'));

        $this->assertSame('Cancelado', $appointment->fresh()->status);
        $this->assertSame('Aguardando execução', $order->fresh()->status);
        $this->assertNotNull(collect(app(Dashboard::class)->attentionItems())->firstWhere('title', 'Bruna Prado desmarcou o horário'));

        Livewire::test('pages::agenda.show', ['appointment' => $appointment->id])
            ->call('undoAssistantAction')
            ->assertSee('O compromisso voltou a valer.');

        $this->assertSame('Agendado', $appointment->fresh()->status);
        $this->assertSame('Agendado', $order->fresh()->status);
    }

    public function test_booking_schedules_the_approved_service_order_waiting_for_a_date(): void
    {
        $order = ServiceOrder::factory()->for($this->conversation->organization)->create([
            'contact_id' => $this->conversation->contact_id,
            'service' => 'Instalação de split',
            'address' => 'Rua do Pedido, 5',
        ]);
        $this->fakeAi(['action' => 'book', 'date' => '15/12/2026', 'time' => '13:00', 'service' => '', 'address' => '', 'client_words' => 'Amanhã às 13h'], reply: 'Marquei a instalação para amanhã às 13h.');

        app(ConversationAssistant::class)->analyze($this->clientSays('Amanhã às 13h'));

        $appointment = Appointment::sole();
        $this->assertSame($order->id, $appointment->service_order_id);
        $this->assertSame('Instalação de split', $appointment->service);
        $this->assertSame('Rua do Pedido, 5', $appointment->address);
        $this->assertSame('Agendado', $order->fresh()->status);
        $this->assertSame('2026-12-15 13:00', $order->fresh()->scheduled_at->format('Y-m-d H:i'));

        Livewire::test('pages::agenda.show', ['appointment' => $appointment->id])
            ->call('undoAssistantAction')
            ->assertSee('Horário desmarcado. Avise Bruna pela conversa.');

        $this->assertSame('Cancelado', $appointment->fresh()->status);
        $this->assertSame('Aguardando execução', $order->fresh()->status);
    }

    public function test_without_the_permission_the_assistant_does_not_touch_the_agenda(): void
    {
        $this->conversation->organization->update(['assistant_permissions' => ['schedule' => false]]);
        Http::fake([self::GEMINI_URL => $this->geminiJson([
            'action' => 'human',
            'reply' => 'Vou confirmar com o responsável e já te retorno.',
            'reason' => 'Cliente quer marcar horário.',
            'appointment' => ['action' => 'book', 'date' => '16/12/2026', 'time' => '10:00', 'service' => 'Limpeza de split', 'address' => '', 'client_words' => 'Quarta às 10h'],
        ])]);

        app(ConversationAssistant::class)->analyze($this->clientSays('Quarta às 10h'));

        $this->assertSame(0, Appointment::count());
        $this->assertTrue($this->conversation->fresh()->needs_human);
        Http::assertSent(function (Request $request): bool {
            $payload = json_encode($request->data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return ! str_contains($payload, 'Agenda (para marcar horário)')
                && str_contains($payload, 'NÃO pode: marcar, remarcar e desmarcar horários na agenda');
        });
    }

    public function test_provider_confirms_everything_the_assistant_did_from_the_agenda(): void
    {
        Appointment::factory()->for($this->conversation->organization)->create([
            'contact_id' => $this->conversation->contact_id,
            'starts_at' => '2026-12-15 10:00',
            'booked_by_assistant' => true,
            'assistant_action' => 'booked',
            'assistant_acted_at' => now(),
        ]);

        Livewire::test('pages::agenda.index')
            ->assertSee('O assistente mexeu na sua agenda')
            ->call('confirmAssistantChanges')
            ->assertSee('Pronto, tudo conferido.')
            ->assertDontSee('O assistente mexeu na sua agenda');

        $this->assertNotNull(Appointment::sole()->assistant_reviewed_at);
        $this->assertNull(collect(app(Dashboard::class)->attentionItems())->firstWhere('title', 'O assistente marcou Bruna Prado'));
    }

    /**
     * @param  array<string, mixed>  $appointment
     */
    private function fakeAi(array $appointment, string $reply): void
    {
        Http::fake([self::GEMINI_URL => $this->geminiJson($this->aiAnswer($appointment, $reply))]);
    }

    /**
     * @param  array<string, mixed>  $appointment
     * @return array<string, mixed>
     */
    private function aiAnswer(array $appointment, string $reply): array
    {
        return ['action' => 'reply', 'reply' => $reply, 'reason' => 'Cliente escolheu o horário.', 'appointment' => $appointment];
    }

    private function clientSays(string $body): Message
    {
        return Message::factory()->for($this->conversation)->create(['body' => $body, 'sent_at' => now()->subMinute()]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function geminiJson(array $data): mixed
    {
        return Http::response([
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [['text' => json_encode($data)]]],
                'finishReason' => 'STOP',
            ]],
        ]);
    }
}
