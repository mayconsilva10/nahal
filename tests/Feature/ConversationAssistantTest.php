<?php

namespace Tests\Feature;

use App\Jobs\SuggestConversationReply;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Service;
use App\Models\WhatsAppAccount;
use App\Support\Ai\ConversationAssistant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class ConversationAssistantTest extends TestCase
{
    use RefreshDatabase;

    private const GEMINI_URL = 'generativelanguage.googleapis.com/*';

    private WhatsAppAccount $account;

    private Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.gemini.key' => 'test-key', 'services.whatsapp.live_mode' => true]);

        $this->account = WhatsAppAccount::factory()->create();
        $this->account->organization->update([
            'name' => 'Clima Bom',
            'activity' => 'Técnico de ar-condicionado',
            'interview' => [
                'answers' => ['payment' => ['answer' => 'Pix e cartão', 'summary' => 'Aceita Pix e cartão de crédito.', 'status' => 'confirmed', 'reply' => '', 'origin' => 'text']],
                'completed' => true,
                'guide' => ['instructions' => ['Trate o cliente pelo primeiro nome.'], 'example' => '', 'source' => 'ai'],
            ],
        ]);
        Service::factory()->for($this->account->organization)->create(['name' => 'Limpeza de split', 'price_type' => 'fixed', 'price' => 180]);
        Service::factory()->for($this->account->organization)->inactive()->create(['name' => 'Serviço desativado']);

        $this->conversation = Conversation::factory()->for($this->account, 'whatsappAccount')->create();
    }

    public function test_incoming_webhook_message_queues_the_assistant(): void
    {
        Queue::fake([SuggestConversationReply::class]);

        $this->postSignedWebhook($this->incoming('wamid.IN1', 'text', ['text' => ['body' => 'Quanto custa a limpeza?']]));
        $this->postSignedWebhook($this->incoming('wamid.IN2', 'reaction', ['reaction' => ['message_id' => 'wamid.IN1', 'emoji' => '👍']]));

        Queue::assertPushed(SuggestConversationReply::class, 1);
        Queue::assertPushed(SuggestConversationReply::class, fn (SuggestConversationReply $job): bool => $job->message->wa_message_id === 'wamid.IN1');
    }

    public function test_assistant_suggests_a_reply_using_only_what_the_business_taught(): void
    {
        Http::fake([self::GEMINI_URL => $this->geminiJson([
            'action' => 'reply',
            'reply' => 'Oi! A limpeza de split sai por R$ 180,00. Quer agendar?',
            'reason' => 'Preço cadastrado em Limpeza de split.',
        ])]);
        $message = $this->clientSays('Quanto custa a limpeza?');

        app(ConversationAssistant::class)->analyze($message);

        $conversation = $this->conversation->fresh();
        $this->assertSame('Oi! A limpeza de split sai por R$ 180,00. Quer agendar?', $conversation->suggestion_body);
        $this->assertSame('Preço cadastrado em Limpeza de split.', $conversation->suggestion_reason);
        $this->assertFalse($conversation->needs_human);

        Http::assertSent(function (Request $request): bool {
            $prompt = $request['contents'][0]['parts'][0]['text'];

            return str_contains($prompt, 'Limpeza de split: R$ 180,00')
                && str_contains($prompt, 'Aceita Pix e cartão de crédito.')
                && str_contains($prompt, 'Trate o cliente pelo primeiro nome.')
                && str_contains($prompt, 'Cliente (')
                && ! str_contains($prompt, 'Serviço desativado');
        });
    }

    public function test_assistant_thanks_the_client_when_the_conversation_ends(): void
    {
        Http::fake([self::GEMINI_URL => $this->geminiJson([
            'action' => 'reply',
            'reply' => 'Nós que agradecemos! Até sexta na limpeza do split. Qualquer coisa, é só chamar.',
            'reason' => 'O cliente encerrou a conversa.',
        ])]);
        $message = $this->clientSays('Não preciso de mais nada, obrigado!');

        app(ConversationAssistant::class)->analyze($message);

        $conversation = $this->conversation->fresh();
        $this->assertSame('Nós que agradecemos! Até sexta na limpeza do split. Qualquer coisa, é só chamar.', $conversation->suggestion_body);
        $this->assertFalse($conversation->needs_human);

        Http::assertSent(fn (Request $request): bool => str_contains(
            $request['system_instruction']['parts'][0]['text'],
            'Quando o cliente encerrar a conversa',
        ));
    }

    public function test_greeting_after_a_closing_starts_a_new_attendance(): void
    {
        Http::fake([self::GEMINI_URL => $this->geminiJson([
            'action' => 'reply',
            'reply' => 'Boa tarde! Como posso te ajudar?',
            'reason' => 'O cliente voltou a falar depois do encerramento.',
        ])]);
        $this->clientSays('Não, obrigado');
        $message = $this->clientSays('Boa tarde');

        app(ConversationAssistant::class)->analyze($message);

        $this->assertSame('Boa tarde! Como posso te ajudar?', $this->conversation->fresh()->suggestion_body);

        Http::assertSent(fn (Request $request): bool => str_contains(
            $request['system_instruction']['parts'][0]['text'],
            'é um novo atendimento: cumprimente de volta e pergunte como pode ajudar',
        ));
    }

    public function test_assistant_answers_by_itself_when_asked_about_another_line_of_business(): void
    {
        Http::fake([self::GEMINI_URL => $this->geminiJson([
            'action' => 'reply',
            'reply' => 'Boa tarde! Não, aqui a gente trabalha só com ar-condicionado. Posso te ajudar com algo nessa área?',
            'reason' => 'O cliente perguntou por um produto de outro ramo.',
        ])]);
        $message = $this->clientSays('Ola boa tarde, vocês vendem lanche?');

        app(ConversationAssistant::class)->analyze($message);

        $conversation = $this->conversation->fresh();
        $this->assertSame('Boa tarde! Não, aqui a gente trabalha só com ar-condicionado. Posso te ajudar com algo nessa área?', $conversation->suggestion_body);
        $this->assertFalse($conversation->needs_human);

        Http::assertSent(function (Request $request): bool {
            $instructions = $request['system_instruction']['parts'][0]['text'];

            return str_contains($instructions, 'claramente de outro ramo')
                && str_contains($instructions, 'Se for um serviço parecido com os do negócio que só não está cadastrado, não responda: peça atendimento humano.')
                && ! str_contains($instructions, 'sem relação com o negócio');
        });
    }

    public function test_assistant_can_hand_the_conversation_to_the_provider(): void
    {
        Http::fake([self::GEMINI_URL => $this->geminiJson([
            'action' => 'human',
            'reply' => '',
            'reason' => 'O cliente pediu desconto.',
        ])]);
        $message = $this->clientSays('Faz por 100?');

        app(ConversationAssistant::class)->analyze($message);

        $conversation = $this->conversation->fresh();
        $this->assertTrue($conversation->needs_human);
        $this->assertSame('O cliente pediu desconto.', $conversation->human_reason);
        $this->assertNull($conversation->suggestion_body);
    }

    public function test_unreadable_media_goes_to_the_provider_without_calling_the_ai(): void
    {
        Http::preventStrayRequests();
        $message = $this->clientSays(null, ['type' => 'sticker', 'payload' => ['type' => 'sticker', 'sticker' => ['id' => 'MEDIA1', 'mime_type' => 'image/webp']]]);

        app(ConversationAssistant::class)->analyze($message);

        $this->assertTrue($this->conversation->fresh()->needs_human);
        $this->assertSame(ConversationAssistant::UNREADABLE_REASON, $this->conversation->fresh()->human_reason);
    }

    public function test_video_is_not_sent_to_the_ai_and_the_suggestion_asks_for_text_pdf_or_audio(): void
    {
        Http::preventStrayRequests();
        $message = $this->clientSays('Olha o barulho do aparelho', ['type' => 'video', 'payload' => ['type' => 'video', 'video' => ['id' => 'MEDIA1', 'mime_type' => 'video/mp4']]]);

        app(ConversationAssistant::class)->analyze($message);

        $conversation = $this->conversation->fresh();
        $this->assertFalse($conversation->needs_human);
        $this->assertSame(ConversationAssistant::VIDEO_REPLY, $conversation->suggestion_body);
        $this->assertNull($message->fresh()->media_text);
    }

    public function test_with_auto_reply_video_gets_the_request_for_text_pdf_or_audio_without_calling_the_ai(): void
    {
        $this->account->organization->update(['auto_reply' => true]);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.VIDEO1']]])]);
        $message = $this->clientSays(null, ['type' => 'video', 'payload' => ['type' => 'video', 'video' => ['id' => 'MEDIA1', 'mime_type' => 'video/mp4']]]);

        app(ConversationAssistant::class)->analyze($message);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => ($request['text']['body'] ?? null) === ConversationAssistant::VIDEO_REPLY);
        $this->assertTrue($this->conversation->messages()->latest('id')->first()->sent_by_assistant);
    }

    public function test_audio_is_transcribed_and_answered_like_text(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=MEDIA1', 'mime_type' => 'audio/ogg; codecs=opus', 'file_size' => 2048]),
            'lookaside.fbsbx.com/*' => Http::response('audio-falso', 200, ['Content-Type' => 'audio/ogg']),
            self::GEMINI_URL => Http::sequence()
                ->pushResponse($this->geminiText('Quanto custa a limpeza do split?'))
                ->pushResponse($this->geminiJson(['action' => 'reply', 'reply' => 'A limpeza de split sai por R$ 180,00.', 'reason' => 'Preço cadastrado.'])),
        ]);
        $message = $this->clientSays(null, ['type' => 'audio', 'payload' => ['type' => 'audio', 'audio' => ['id' => 'MEDIA1', 'mime_type' => 'audio/ogg; codecs=opus', 'voice' => true]]]);

        app(ConversationAssistant::class)->analyze($message);

        $this->assertSame('Quanto custa a limpeza do split?', $message->fresh()->media_text);
        $this->assertSame('A limpeza de split sai por R$ 180,00.', $this->conversation->fresh()->suggestion_body);
        $this->assertFalse($this->conversation->fresh()->needs_human);

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'lookaside.fbsbx.com') && $request->hasHeader('Authorization'));
        Http::assertSent(fn (Request $request): bool => ($request['contents'][0]['parts'][1]['inline_data']['mime_type'] ?? null) === 'audio/ogg'
            && $request['contents'][0]['parts'][1]['inline_data']['data'] === base64_encode('audio-falso'));
        Http::assertSent(fn (Request $request): bool => str_contains($request['contents'][0]['parts'][0]['text'] ?? '', '[áudio transcrito] Quanto custa a limpeza do split?'));

        Livewire::test('pages::messages', ['conversation' => $this->conversation->id])
            ->assertSee('Transcrição:')
            ->assertSee('Quanto custa a limpeza do split?');
    }

    public function test_photo_is_not_sent_to_the_ai_and_the_suggestion_asks_for_text_pdf_or_audio(): void
    {
        Http::preventStrayRequests();
        $message = $this->clientSays('Tá pingando', ['type' => 'image', 'payload' => ['type' => 'image', 'image' => ['id' => 'MEDIA2', 'mime_type' => 'image/jpeg', 'caption' => 'Tá pingando']]]);

        app(ConversationAssistant::class)->analyze($message);

        $conversation = $this->conversation->fresh();
        $this->assertFalse($conversation->needs_human);
        $this->assertSame(ConversationAssistant::PHOTO_REPLY, $conversation->suggestion_body);
        $this->assertNull($message->fresh()->media_text);
    }

    public function test_photo_sent_before_a_text_is_not_read_by_the_ai(): void
    {
        Http::fake([self::GEMINI_URL => $this->geminiJson(['action' => 'reply', 'reply' => 'A limpeza sai por R$ 180,00.', 'reason' => 'Preço cadastrado.'])]);
        $this->clientSays(null, ['type' => 'image', 'payload' => ['type' => 'image', 'image' => ['id' => 'MEDIA2', 'mime_type' => 'image/jpeg']]]);
        $message = $this->clientSays('Quanto custa a limpeza?');

        app(ConversationAssistant::class)->analyze($message);

        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'graph.facebook.com') || str_contains($request->url(), 'lookaside'));
        $this->assertSame('A limpeza sai por R$ 180,00.', $this->conversation->fresh()->suggestion_body);
    }

    public function test_media_that_cannot_be_downloaded_goes_to_the_provider(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['error' => ['message' => 'Media not found', 'code' => 100]], 404),
            self::GEMINI_URL => Http::response([], 500),
        ]);
        $message = $this->clientSays(null, ['type' => 'audio', 'payload' => ['type' => 'audio', 'audio' => ['id' => 'MEDIA3', 'mime_type' => 'audio/ogg']]]);

        app(ConversationAssistant::class)->analyze($message);

        $this->assertNull($message->fresh()->media_text);
        $this->assertSame(ConversationAssistant::UNREADABLE_REASON, $this->conversation->fresh()->human_reason);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'generativelanguage'));
    }

    public function test_media_larger_than_the_limit_is_not_downloaded(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=MEDIA4', 'mime_type' => 'application/pdf', 'file_size' => 50 * 1024 * 1024]),
        ]);
        $message = $this->clientSays(null, ['type' => 'document', 'payload' => ['type' => 'document', 'document' => ['id' => 'MEDIA4', 'mime_type' => 'application/pdf']]]);

        app(ConversationAssistant::class)->analyze($message);

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'lookaside.fbsbx.com'));
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'generativelanguage.googleapis.com'));
        $this->assertFalse($this->conversation->fresh()->needs_human);
        $this->assertSame(ConversationAssistant::DOCUMENT_TOO_LARGE_REPLY, $this->conversation->fresh()->suggestion_body);
    }

    public function test_pdf_with_too_many_pages_is_not_sent_to_the_ai(): void
    {
        $this->account->organization->update(['auto_reply' => true]);
        $pdf = '%PDF-1.4 '.str_repeat('<< /Type /Page /Parent 2 0 R >> ', 21).'<< /Type /Pages /Count 21 >>';
        Http::fake([
            'graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.PDF1']]]),
            'graph.facebook.com/*' => Http::response(['url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=MEDIA5', 'mime_type' => 'application/pdf', 'file_size' => strlen($pdf)]),
            'lookaside.fbsbx.com/*' => Http::response($pdf, 200, ['Content-Type' => 'application/pdf']),
        ]);
        $message = $this->clientSays(null, ['type' => 'document', 'payload' => ['type' => 'document', 'document' => ['id' => 'MEDIA5', 'mime_type' => 'application/pdf']]]);

        app(ConversationAssistant::class)->analyze($message);

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'generativelanguage.googleapis.com'));
        Http::assertSent(fn (Request $request): bool => ($request['text']['body'] ?? null) === ConversationAssistant::DOCUMENT_TOO_LARGE_REPLY);
    }

    public function test_assistant_ignores_outdated_messages_answered_conversations_and_closed_windows(): void
    {
        Http::preventStrayRequests();

        $older = $this->clientSays('Oi', ['sent_at' => now()->subMinutes(3)]);
        $this->clientSays('Tem horário amanhã?', ['sent_at' => now()->subMinute()]);
        app(ConversationAssistant::class)->analyze($older);

        $answered = Conversation::factory()->for($this->account, 'whatsappAccount')->create();
        $question = Message::factory()->for($answered)->create(['sent_at' => now()->subMinutes(2)]);
        Message::factory()->for($answered)->outbound()->create(['sent_at' => now()->subMinute()]);
        app(ConversationAssistant::class)->analyze($question);

        $closed = Conversation::factory()->for($this->account, 'whatsappAccount')->withClosedWindow()->create();
        $late = Message::factory()->for($closed)->create(['sent_at' => now()->subDays(2)]);
        app(ConversationAssistant::class)->analyze($late);

        $this->assertNull($this->conversation->fresh()->suggestion_body);
        $this->assertFalse($answered->fresh()->needs_human);
        $this->assertFalse($closed->fresh()->needs_human);
    }

    public function test_message_delivered_late_after_a_provider_reply_still_gets_a_suggestion(): void
    {
        Http::fake([self::GEMINI_URL => $this->geminiJson(['action' => 'reply', 'reply' => 'Atendo em Campinas.', 'reason' => 'Região cadastrada.'])]);
        Message::factory()->for($this->conversation)->outbound()->create(['sent_at' => now()->subSeconds(20)]);
        $late = $this->clientSays('Em qual cidade?', ['sent_at' => now()->subSeconds(30)]);

        app(ConversationAssistant::class)->analyze($late);

        $this->assertSame('Atendo em Campinas.', $this->conversation->fresh()->suggestion_body);
    }

    public function test_without_ai_key_nothing_is_suggested(): void
    {
        config(['services.gemini.key' => '']);
        Http::preventStrayRequests();

        app(ConversationAssistant::class)->analyze($this->clientSays('Oi'));

        $this->assertNull($this->conversation->fresh()->suggestion_body);
        $this->assertFalse($this->conversation->fresh()->needs_human);
    }

    public function test_provider_sends_the_suggestion_from_the_messages_screen(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.OUT1']]])]);
        $message = $this->clientSays('Quanto custa a limpeza?');
        $this->conversation->update([
            'suggestion_body' => 'A limpeza sai por R$ 180,00.',
            'suggestion_reason' => 'Preço cadastrado.',
            'suggestion_message_id' => $message->id,
        ]);

        Livewire::test('pages::messages', ['conversation' => $this->conversation->id])
            ->assertSee('A limpeza sai por R$ 180,00.')
            ->assertSee('Preço cadastrado.')
            ->call('sendSuggestion')
            ->assertSet('notice', null);

        Http::assertSent(fn (Request $request): bool => $request['text']['body'] === 'A limpeza sai por R$ 180,00.');
        $this->assertNull($this->conversation->fresh()->suggestion_body);
    }

    public function test_provider_can_dismiss_a_suggestion_and_resolve_human_attention(): void
    {
        $this->clientSays('Faz por 100?');
        $this->conversation->update(['suggestion_body' => 'Sugestão qualquer', 'suggestion_reason' => 'Motivo']);

        Livewire::test('pages::messages', ['conversation' => $this->conversation->id])
            ->call('dismissSuggestion')
            ->assertDontSee('Sugestão qualquer');

        $this->conversation->update(['needs_human' => true, 'human_reason' => 'O cliente pediu desconto.']);

        Livewire::test('pages::messages', ['conversation' => $this->conversation->id])
            ->assertSee('O cliente pediu desconto.')
            ->call('resolveHumanAttention');

        $conversation = $this->conversation->fresh();
        $this->assertNull($conversation->suggestion_body);
        $this->assertFalse($conversation->needs_human);
    }

    public function test_with_auto_reply_the_assistant_answers_the_client_by_itself(): void
    {
        $this->account->organization->update(['auto_reply' => true]);
        Http::fake([
            self::GEMINI_URL => $this->geminiJson(['action' => 'reply', 'reply' => 'A limpeza de split sai por R$ 180,00.', 'reason' => 'Preço cadastrado.']),
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.AUTO1']]]),
        ]);

        app(ConversationAssistant::class)->analyze($this->clientSays('Quanto custa a limpeza?'));

        Http::assertSent(fn (Request $request): bool => ($request['text']['body'] ?? null) === 'A limpeza de split sai por R$ 180,00.');
        $reply = $this->conversation->messages()->latest('id')->first();
        $this->assertSame('wamid.AUTO1', $reply->wa_message_id);
        $this->assertTrue($reply->sent_by_assistant);
        $this->assertNull($this->conversation->fresh()->suggestion_body);

        Livewire::test('pages::messages', ['conversation' => $this->conversation->id])
            ->assertSee('Enviada pelo assistente')
            ->assertDontSee('Sugestão pronta');
    }

    public function test_with_auto_reply_the_assistant_only_suggests_while_the_provider_is_in_the_conversation(): void
    {
        $this->account->organization->update(['auto_reply' => true]);
        Http::fake([self::GEMINI_URL => $this->geminiJson(['action' => 'reply', 'reply' => 'Atendemos sim em Regente Feijó.', 'reason' => 'O prestador confirmou.'])]);
        Message::factory()->for($this->conversation)->outbound()->create(['body' => 'Vou confirmar com o Maycon.', 'sent_by_assistant' => true, 'sent_at' => now()->subMinutes(3)]);
        Message::factory()->for($this->conversation)->outbound()->create(['body' => 'Sim, atendemos', 'sent_at' => now()->subMinutes(2)]);

        app(ConversationAssistant::class)->analyze($this->clientSays('E qual o valor?'));

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'graph.facebook.com'));
        Http::assertSent(function (Request $request): bool {
            $prompt = $request['contents'][0]['parts'][0]['text'];

            return str_contains($prompt, 'Assistente (') && str_contains($prompt, ': Vou confirmar com o Maycon.')
                && str_contains($prompt, 'Prestador (') && str_contains($prompt, ': Sim, atendemos');
        });
        $this->assertSame('Atendemos sim em Regente Feijó.', $this->conversation->fresh()->suggestion_body);

        $this->travel(ConversationAssistant::PROVIDER_ACTIVE_MINUTES + 1)->minutes();
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.AUTO2']]])]);

        app(ConversationAssistant::class)->analyze($this->clientSays('Pode ser amanhã?', ['sent_at' => now()]));

        Http::assertSent(fn (Request $request): bool => ($request['text']['body'] ?? null) === 'Atendemos sim em Regente Feijó.');
    }

    public function test_with_auto_reply_the_assistant_answers_again_when_the_provider_leaves_the_client_unanswered(): void
    {
        $this->account->organization->update(['auto_reply' => true]);
        Http::fake([
            self::GEMINI_URL => $this->geminiJson(['action' => 'reply', 'reply' => 'Não trabalhamos com lanches, só com ar-condicionado.', 'reason' => 'Outro ramo.']),
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.AUTO3']]]),
        ]);
        Message::factory()->for($this->conversation)->outbound()->create(['body' => 'Precisa de mais alguma coisa?', 'sent_at' => now()->subMinutes(12)]);
        $this->clientSays('Boa tarde', ['sent_at' => now()->subMinutes(6)]);

        app(ConversationAssistant::class)->analyze($this->clientSays('Vocês vendem lanche?', ['sent_at' => now()]));

        Http::assertSent(fn (Request $request): bool => ($request['text']['body'] ?? null) === 'Não trabalhamos com lanches, só com ar-condicionado.');
        $this->assertNull($this->conversation->fresh()->suggestion_body);
    }

    public function test_with_auto_reply_messages_in_a_row_keep_the_pause_while_the_provider_is_in_the_conversation(): void
    {
        $this->account->organization->update(['auto_reply' => true]);
        Http::fake([self::GEMINI_URL => $this->geminiJson(['action' => 'reply', 'reply' => 'Tudo ótimo! Como posso ajudar?', 'reason' => 'Saudação.'])]);
        Message::factory()->for($this->conversation)->outbound()->create(['body' => 'Olá!', 'sent_at' => now()->subMinutes(3)]);
        $this->clientSays('Oi', ['sent_at' => now()->subMinutes(2)]);

        app(ConversationAssistant::class)->analyze($this->clientSays('Tudo bem?', ['sent_at' => now()]));

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'graph.facebook.com'));
        $this->assertSame('Tudo ótimo! Como posso ajudar?', $this->conversation->fresh()->suggestion_body);
    }

    public function test_with_auto_reply_sensitive_requests_still_go_to_the_provider(): void
    {
        $this->account->organization->update(['auto_reply' => true]);
        Http::fake([self::GEMINI_URL => $this->geminiJson(['action' => 'human', 'reply' => '', 'reason' => 'O cliente pediu desconto.'])]);

        app(ConversationAssistant::class)->analyze($this->clientSays('Faz por 100?'));

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'graph.facebook.com'));
        $this->assertTrue($this->conversation->fresh()->needs_human);
        $this->assertSame(1, $this->conversation->messages()->count());
    }

    public function test_with_auto_reply_the_client_gets_a_holding_reply_while_the_provider_is_called(): void
    {
        $this->account->organization->update(['auto_reply' => true]);
        $holdingReply = 'Vou confirmar a agenda com o responsável e já te retorno. Qual dia e horário ficam melhor pra você?';
        Http::fake([
            self::GEMINI_URL => $this->geminiJson(['action' => 'human', 'reply' => $holdingReply, 'reason' => 'O cliente quer agendar.']),
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.HOLD1']]]),
        ]);

        app(ConversationAssistant::class)->analyze($this->clientSays('Que dia você pode vir aqui?'));

        Http::assertSent(fn (Request $request): bool => ($request['text']['body'] ?? null) === $holdingReply);
        $this->assertTrue($this->conversation->messages()->latest('id')->first()->sent_by_assistant);
        $conversation = $this->conversation->fresh();
        $this->assertTrue($conversation->needs_human);
        $this->assertSame('O cliente quer agendar.', $conversation->human_reason);
    }

    public function test_holding_reply_is_not_sent_while_the_provider_is_in_the_conversation(): void
    {
        $this->account->organization->update(['auto_reply' => true]);
        Http::fake([self::GEMINI_URL => $this->geminiJson(['action' => 'human', 'reply' => 'Vou confirmar e já te retorno.', 'reason' => 'O cliente quer agendar.'])]);
        Message::factory()->for($this->conversation)->outbound()->create(['body' => 'Oi, tudo bem?', 'sent_at' => now()->subMinutes(2)]);

        app(ConversationAssistant::class)->analyze($this->clientSays('Pode vir amanhã?'));

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'graph.facebook.com'));
        $this->assertTrue($this->conversation->fresh()->needs_human);
    }

    public function test_turning_auto_reply_on_asks_for_confirmation_and_turning_off_is_immediate(): void
    {
        $this->clientSays('Oi');

        Livewire::test('pages::messages')
            ->assertSee('Resposta automática')
            ->set('autoReply', true)
            ->assertSet('autoReply', false)
            ->assertDispatched('open-modal', name: 'ligar-resposta-automatica');

        $this->assertFalse($this->account->organization->fresh()->auto_reply);

        Livewire::test('pages::messages')
            ->call('enableAutoReply')
            ->assertSet('autoReply', true)
            ->set('autoReply', false);

        $this->assertFalse($this->account->organization->fresh()->auto_reply);

        Livewire::test('pages::messages')->call('enableAutoReply');
        $this->assertTrue($this->account->organization->fresh()->auto_reply);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function clientSays(?string $body, array $attributes = []): Message
    {
        return Message::factory()->for($this->conversation)->create([
            'body' => $body,
            'sent_at' => now()->subMinute(),
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    private function incoming(string $id, string $type, array $content): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => $this->account->business_account_id,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $this->account->phone_number_id],
                        'contacts' => [['wa_id' => '5511999990000', 'profile' => ['name' => 'Joana']]],
                        'messages' => [['id' => $id, 'from' => '5511999990000', 'timestamp' => (string) now()->getTimestamp(), 'type' => $type, ...$content]],
                    ],
                ]],
            ]],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postSignedWebhook(array $payload): void
    {
        $body = json_encode($payload);

        $this->call('POST', route('webhooks.whatsapp.receive'), server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'test-app-secret'),
        ], content: $body)->assertOk();
    }

    private function geminiText(string $text): mixed
    {
        return Http::response([
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [['text' => $text]]],
                'finishReason' => 'STOP',
            ]],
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
