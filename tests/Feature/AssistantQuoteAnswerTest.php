<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Quote;
use App\Models\WhatsAppAccount;
use App\Support\Ai\ConversationAssistant;
use App\Support\Dashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class AssistantQuoteAnswerTest extends TestCase
{
    use RefreshDatabase;

    private const GEMINI_URL = 'generativelanguage.googleapis.com/*';

    private Conversation $conversation;

    private Quote $quote;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.gemini.key' => 'test-key', 'services.whatsapp.live_mode' => true]);

        $account = WhatsAppAccount::factory()->create();
        $this->signIn($account->organization);
        $this->conversation = Conversation::factory()->for($account, 'whatsappAccount')->create();
        $this->conversation->contact->update(['name' => 'Maycon Souza']);
        $this->quote = Quote::factory()->sent()->for($account->organization)->create([
            'contact_id' => $this->conversation->contact_id,
            'conversation_id' => $this->conversation->id,
            'client_name' => 'Maycon Souza',
            'sent_at' => now()->subMinutes(10),
        ]);
    }

    public function test_clear_approval_marks_the_quote_and_notifies_the_provider(): void
    {
        $this->fakeAi('approved', 'Pode sim, muito obrigado!', reply: 'Combinado! O responsável vai te chamar para marcar a data.');

        app(ConversationAssistant::class)->analyze($this->clientSays('Pode sim, muito obrigado!'));

        $this->quote->refresh();
        $this->assertSame('Aprovado', $this->quote->status);
        $this->assertTrue($this->quote->answered_by_assistant);
        $this->assertSame('Pode sim, muito obrigado!', $this->quote->assistant_evidence);
        $this->assertNull($this->quote->answer_reviewed_at);

        $conversation = $this->conversation->fresh();
        $this->assertStringContainsString("Orçamento #{$this->quote->id} marcado como aprovado", $conversation->suggestion_reason);
        $this->assertSame('Combinado! O responsável vai te chamar para marcar a data.', $conversation->suggestion_body);

        Http::assertSent(fn (Request $request): bool => str_contains(json_encode($request->data()), 'quote_answer')
            && str_contains(json_encode($request->data(), JSON_UNESCAPED_UNICODE), 'Orçamento aguardando resposta'));

        $item = collect(app(Dashboard::class)->attentionItems())->firstWhere('title', 'Maycon Souza aprovou o orçamento');
        $this->assertNotNull($item);
        $this->assertSame(route('orcamentos.show', $this->quote->id), $item['url']);

        $this->get(route('orcamentos.index'))->assertSee('data-marcado-ia', false);
    }

    public function test_with_auto_reply_the_client_gets_an_answer_right_after_approving_a_quote_sent_from_the_screen(): void
    {
        $this->conversation->organization->update(['auto_reply' => true]);
        $this->quote->update(['status' => 'Rascunho', 'sent_at' => null]);
        $this->conversation->messages()->create([
            'direction' => 'inbound', 'type' => 'text', 'body' => 'Preciso de um orçamento', 'status' => 'received', 'sent_at' => now()->subMinutes(5),
        ]);

        Http::fake([
            'graph.facebook.com/*' => Http::sequence()
                ->push(['messages' => [['id' => 'wamid.QUOTE']]])
                ->push(['messages' => [['id' => 'wamid.REPLY']]]),
            ...$this->aiResponse('approved', 'Pode sim, muito obrigado!', reply: 'Combinado! O responsável vai te chamar para marcar a data.'),
        ]);

        Livewire::test('pages::quotes.show', ['quote' => $this->quote->id])->call('send');
        $this->assertSame('Enviado', $this->quote->fresh()->status);

        app(ConversationAssistant::class)->analyze($this->clientSays('Pode sim, muito obrigado!', ['sent_at' => now()]));

        $this->assertSame('Aprovado', $this->quote->fresh()->status);
        $this->assertTrue($this->conversation->messages()->where('sent_by_assistant', true)
            ->where('body', 'Combinado! O responsável vai te chamar para marcar a data.')->exists());
        $this->assertNull($this->conversation->fresh()->suggestion_body);
    }

    public function test_provider_confirms_the_assistant_decision(): void
    {
        $this->fakeAi('approved', 'Fechado');
        app(ConversationAssistant::class)->analyze($this->clientSays('Fechado'));

        Livewire::test('pages::quotes.show', ['quote' => $this->quote->id])
            ->assertSee('O assistente marcou como aprovado')
            ->assertSee('Maycon escreveu: “Fechado”', false)
            ->call('confirmAssistantAnswer')
            ->assertDontSee('O assistente marcou como aprovado')
            ->assertSee('Você conferiu');

        $this->assertNotNull($this->quote->fresh()->answer_reviewed_at);
        $this->assertNull(collect(app(Dashboard::class)->attentionItems())->firstWhere('title', 'Maycon Souza aprovou o orçamento'));
    }

    public function test_provider_undoes_a_wrong_decision(): void
    {
        $this->fakeAi('refused', 'Achei caro', refusalReason: 'Achou caro');
        app(ConversationAssistant::class)->analyze($this->clientSays('Achei caro'));

        $this->assertSame('Recusado', $this->quote->fresh()->status);
        $this->assertSame('Achou caro', $this->quote->fresh()->refusal_reason);

        Livewire::test('pages::quotes.show', ['quote' => $this->quote->id])
            ->assertSee('O assistente marcou como recusado')
            ->call('undoAssistantAnswer')
            ->assertSee('O orçamento voltou a aguardar a resposta do cliente.');

        $this->quote->refresh();
        $this->assertSame('Aguardando resposta', $this->quote->status);
        $this->assertFalse($this->quote->answered_by_assistant);
        $this->assertNull($this->quote->answered_at);
        $this->assertNull($this->quote->refusal_reason);
    }

    public function test_unclear_answer_goes_to_the_provider_without_changing_the_quote(): void
    {
        $this->fakeAi('unclear', 'Vou ver com minha esposa', reply: 'Claro! Fico no aguardo.');

        app(ConversationAssistant::class)->analyze($this->clientSays('Vou ver com minha esposa'));

        $this->assertSame('Enviado', $this->quote->fresh()->status);

        $conversation = $this->conversation->fresh();
        $this->assertTrue($conversation->needs_human);
        $this->assertStringContainsString('não ficou claro se aprovou', $conversation->human_reason);
    }

    public function test_message_from_before_the_quote_was_sent_is_ignored(): void
    {
        $this->fakeAi('approved', 'Pode fazer');

        app(ConversationAssistant::class)->analyze($this->clientSays('Pode fazer', ['sent_at' => now()->subHour()]));

        $this->assertSame('Enviado', $this->quote->fresh()->status);
    }

    public function test_without_a_pending_quote_the_assistant_does_not_ask_about_it(): void
    {
        $this->quote->update(['status' => 'Rascunho', 'sent_at' => null]);
        Http::fake([self::GEMINI_URL => $this->geminiJson(['action' => 'reply', 'reply' => 'Oi!', 'reason' => 'Saudação.'])]);

        app(ConversationAssistant::class)->analyze($this->clientSays('Oi'));

        Http::assertSent(fn (Request $request): bool => ! str_contains(json_encode($request->data()), 'quote_answer'));
        $this->assertSame('Rascunho', $this->quote->fresh()->status);
    }

    private function fakeAi(string $decision, string $clientWords, string $reply = 'Obrigado!', string $refusalReason = ''): void
    {
        Http::fake($this->aiResponse($decision, $clientWords, $reply, $refusalReason));
    }

    /**
     * @return array<string, mixed>
     */
    private function aiResponse(string $decision, string $clientWords, string $reply = 'Obrigado!', string $refusalReason = ''): array
    {
        return [self::GEMINI_URL => $this->geminiJson([
            'action' => 'reply',
            'reply' => $reply,
            'reason' => 'Cliente respondeu ao orçamento.',
            'quote_answer' => ['decision' => $decision, 'client_words' => $clientWords, 'refusal_reason' => $refusalReason],
        ])];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function clientSays(string $body, array $attributes = []): Message
    {
        return Message::factory()->for($this->conversation)->create([
            'body' => $body,
            'sent_at' => now()->subMinute(),
            ...$attributes,
        ]);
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
