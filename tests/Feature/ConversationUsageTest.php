<?php

namespace Tests\Feature;

use App\Enums\MessageStatus;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Organization;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Support\Ai\ConversationAssistant;
use App\Support\Billing\ConversationUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ConversationUsageTest extends TestCase
{
    use RefreshDatabase;

    private const GEMINI_URL = 'generativelanguage.googleapis.com/*';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-01 09:00:00');
        config(['billing.conversation_limit' => 5, 'billing.conversation_warning_percent' => 80]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_each_contact_answered_by_the_assistant_counts_once_per_cycle(): void
    {
        $account = WhatsAppAccount::factory()->create();
        $organization = $account->organization;

        $first = $this->answeredByAssistant($account, times: 3);
        $this->answeredByAssistant($account);
        $secondNumber = WhatsAppAccount::factory()->for($organization)->create();
        Conversation::factory()->for($secondNumber, 'whatsappAccount')->create(['contact_id' => $first->contact_id])
            ->messages()->save(Message::factory()->outbound()->make(['sent_by_assistant' => true]));

        $providerOnly = Conversation::factory()->for($account, 'whatsappAccount')->create();
        Message::factory()->for($providerOnly)->outbound()->create();
        Message::factory()->for($providerOnly)->create();

        $failed = Conversation::factory()->for($account, 'whatsappAccount')->create();
        Message::factory()->for($failed)->outbound(MessageStatus::Failed)->create(['sent_by_assistant' => true]);

        $this->assertSame(2, app(ConversationUsage::class)->count($organization));
    }

    public function test_counter_starts_over_in_each_new_cycle(): void
    {
        $account = WhatsAppAccount::factory()->create();
        $organization = $account->organization;
        $this->assertTrue($organization->billing_cycle_started_at->equalTo(now()));

        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->answeredByAssistant($account);
        $this->answeredByAssistant($account);
        $this->assertSame(2, app(ConversationUsage::class)->count($organization));

        Carbon::setTestNow('2027-01-01 09:00:00');
        $usage = app(ConversationUsage::class);
        $this->assertSame(0, $usage->count($organization));
        $this->assertSame('2027-01-01 09:00:00', $usage->cycleStartedAt($organization)->toDateTimeString());
        $this->assertSame('2027-02-01 09:00:00', $usage->cycleEndsAt($organization)->toDateTimeString());
    }

    public function test_dashboard_warns_from_eighty_percent_and_after_the_limit(): void
    {
        $account = WhatsAppAccount::factory()->create();
        $this->signIn($account->organization);

        foreach (range(1, 3) as $contact) {
            $this->answeredByAssistant($account);
        }
        $this->get(route('inicio'))->assertOk()->assertDontSee('data-conversation-limit', false);

        $this->answeredByAssistant($account);
        $this->get(route('inicio'))
            ->assertOk()
            ->assertSee('data-conversation-limit="near"', false)
            ->assertSee('Seu assistente já atendeu 4 de 5 conversas este mês.')
            ->assertSee('A contagem recomeça em 01/01/2027.');

        $this->answeredByAssistant($account);
        $this->answeredByAssistant($account);
        $this->get(route('inicio'))
            ->assertOk()
            ->assertSee('data-conversation-limit="over"', false)
            ->assertSee('Seu assistente passou de 5 conversas este mês.')
            ->assertSee('Ele continua respondendo normalmente até 01/01/2027. Para o próximo mês, um plano maior é o ideal.');
    }

    public function test_dashboard_warning_is_in_the_language_of_the_user(): void
    {
        $account = WhatsAppAccount::factory()->create();
        $account->organization->update(['country' => 'ES', 'currency' => 'EUR']);
        $this->signIn(User::factory()->for($account->organization)->create(['locale' => 'es']));

        foreach (range(1, 6) as $contact) {
            $this->answeredByAssistant($account);
        }

        $this->get(route('inicio'))
            ->assertOk()
            ->assertSee('Tu asistente superó las 5 conversaciones este mes.')
            ->assertDontSee('Seu assistente passou');
    }

    public function test_assistant_keeps_answering_by_itself_above_the_limit(): void
    {
        config(['services.gemini.key' => 'test-key', 'services.whatsapp.live_mode' => true]);
        $account = WhatsAppAccount::factory()->create();
        $account->organization->update(['auto_reply' => true]);

        foreach (range(1, 6) as $contact) {
            $this->answeredByAssistant($account);
        }
        $this->assertSame(6, app(ConversationUsage::class)->count($account->organization));

        Http::fake([
            self::GEMINI_URL => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(['action' => 'reply', 'reply' => 'Atendemos sim!', 'reason' => 'Pergunta simples.'])]]]]]]),
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.OVER1']]]),
        ]);
        $conversation = Conversation::factory()->for($account, 'whatsappAccount')->create();
        $message = Message::factory()->for($conversation)->create(['body' => 'Vocês atendem hoje?']);

        app(ConversationAssistant::class)->analyze($message);

        Http::assertSent(fn (Request $request): bool => ($request['text']['body'] ?? null) === 'Atendemos sim!');
        $this->assertTrue($conversation->messages()->latest('id')->first()->sent_by_assistant);
        $this->assertSame(7, app(ConversationUsage::class)->count($account->organization));
    }

    public function test_counter_and_warning_are_separated_by_organization(): void
    {
        $account = WhatsAppAccount::factory()->create();
        foreach (range(1, 6) as $contact) {
            $this->answeredByAssistant($account);
        }

        $otherOrganization = Organization::factory()->create();
        $this->signIn($otherOrganization);

        $this->assertSame(0, app(ConversationUsage::class)->count($otherOrganization));
        $this->assertSame(6, app(ConversationUsage::class)->count($account->organization));
        $this->get(route('inicio'))->assertOk()->assertDontSee('data-conversation-limit', false);
    }

    /**
     * Conversa de um contato novo com resposta(s) automática(s) do assistente.
     */
    private function answeredByAssistant(WhatsAppAccount $account, int $times = 1): Conversation
    {
        $conversation = Conversation::factory()->for($account, 'whatsappAccount')->create();
        Message::factory()->for($conversation)->create();
        Message::factory()->count($times)->for($conversation)->outbound()->create(['sent_by_assistant' => true]);

        return $conversation;
    }
}
