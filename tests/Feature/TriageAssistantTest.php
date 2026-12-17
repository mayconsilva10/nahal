<?php

namespace Tests\Feature;

use App\Enums\TriageDecision;
use App\Enums\TriageStatus;
use App\Models\Conversation;
use App\Models\ConversationTriage;
use App\Models\Message;
use App\Models\TriageScript;
use App\Models\WhatsAppAccount;
use App\Support\Ai\ConversationAssistant;
use App\Support\ConversationInbox;
use App\Support\Triage\TriageAnswers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class TriageAssistantTest extends TestCase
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
        $this->account->organization->update(['name' => 'Ferreira Advocacia', 'activity' => 'Advogada trabalhista']);
        $this->conversation = Conversation::factory()->for($this->account, 'whatsappAccount')->create();
    }

    public function test_without_scripts_the_assistant_works_as_before(): void
    {
        Http::fake([self::GEMINI_URL => $this->geminiJson(['action' => 'reply', 'reply' => 'Oi! Como posso ajudar?', 'reason' => 'Cumprimento.'])]);

        app(ConversationAssistant::class)->analyze($this->clientSays('Oi'));

        $this->assertNull($this->conversation->fresh()->triage);
        Http::assertSent(fn (Request $request): bool => ! str_contains($request['system_instruction']['parts'][0]['text'], 'Ficha de triagem')
            && ! isset($request['generationConfig']['responseSchema']['properties']['triage']));
    }

    public function test_assistant_fills_the_triage_with_checked_answers(): void
    {
        $script = TriageScript::factory()->for($this->account->organization)->create();
        TriageScript::factory()->for($this->account->organization)->inactive()->create(['name' => 'Roteiro desligado']);
        Http::fake([self::GEMINI_URL => $this->geminiJson([
            'action' => 'reply',
            'reply' => 'Obrigado, Ana! Seu CPF parece ter um número trocado. Pode conferir, por favor?',
            'reason' => 'Coletando os dados da ficha.',
            'triage' => [
                'script' => 'ação trabalhista',
                'answers' => [
                    ['field' => 'nome_completo', 'value' => 'Ana Paula Ferreira'],
                    ['field' => 'cpf', 'value' => '529.982.247-26'],
                    ['field' => 'Data em que saiu da empresa', 'value' => '2026-03-10'],
                    ['field' => 'campo_que_nao_existe', 'value' => 'qualquer coisa'],
                ],
                'status' => 'pronto',
                'summary' => 'Ana saiu da empresa em março de 2026.',
            ],
        ])]);

        app(ConversationAssistant::class)->analyze($this->clientSays('Sou Ana Paula Ferreira, CPF 529.982.247-26, saí em 10/03/2026'));

        $triage = $this->conversation->fresh()->triage;
        $this->assertSame($script->id, $triage->triage_script_id);
        $this->assertSame('Ação trabalhista', $triage->script_name);
        $this->assertSame(TriageStatus::Collecting, $triage->status, 'A IA disse "pronto", mas faltam respostas e o CPF é inválido.');
        $this->assertSame(['value' => 'Ana Paula Ferreira', 'valid' => true], $triage->answers['nome_completo']);
        $this->assertFalse($triage->answers['cpf']['valid']);
        $this->assertSame('10/03/2026', $triage->answers['data_em_que_saiu_da_empresa']['value']);
        $this->assertArrayNotHasKey('campo_que_nao_existe', $triage->answers);
        $this->assertSame('Ana saiu da empresa em março de 2026.', $triage->summary);

        $this->assertStringNotContainsString('529.982.247', (string) DB::table('conversation_triages')->value('answers'), 'As respostas ficam criptografadas no banco.');

        Http::assertSent(function (Request $request): bool {
            $instructions = $request['system_instruction']['parts'][0]['text'];
            $prompt = $request['contents'][0]['parts'][0]['text'];

            return str_contains($instructions, 'Nunca diga ao cliente se ele tem direito')
                && str_contains($instructions, 'o dado é usado só para analisar o pedido')
                && str_contains($prompt, '### Roteiro "Ação trabalhista"')
                && str_contains($prompt, '- [cpf] CPF: CPF, obrigatório')
                && str_contains($prompt, 'Não atende quando: Saiu da empresa há mais de 2 anos.')
                && ! str_contains($prompt, 'Roteiro desligado')
                && isset($request['generationConfig']['responseSchema']['properties']['triage']);
        });
    }

    public function test_next_analysis_keeps_answers_and_shows_the_current_triage_to_the_ai(): void
    {
        TriageScript::factory()->for($this->account->organization)->create();
        ConversationTriage::factory()->for($this->conversation)->create([
            'answers' => ['nome_completo' => ['value' => 'Ana Paula Ferreira', 'valid' => true], 'cpf' => ['value' => '529.982.247-26', 'valid' => false]],
        ]);
        Http::fake([self::GEMINI_URL => $this->geminiJson([
            'action' => 'reply',
            'reply' => 'Obrigado! Agora me conta: qual o nome da empresa?',
            'reason' => 'Ficha em andamento.',
            'triage' => ['script' => '', 'answers' => [['field' => 'cpf', 'value' => '52998224725']], 'status' => 'coletando', 'summary' => ''],
        ])]);

        app(ConversationAssistant::class)->analyze($this->clientSays('Desculpa, é 529.982.247-25'));

        $triage = $this->conversation->fresh()->triage;
        $this->assertSame('Ana Paula Ferreira', $triage->answers['nome_completo']['value']);
        $this->assertSame(['value' => '529.982.247-25', 'valid' => true], $triage->answers['cpf']);

        Http::assertSent(fn (Request $request): bool => str_contains($request['contents'][0]['parts'][0]['text'], '## Ficha de triagem desta conversa (roteiro "Ação trabalhista")')
            && str_contains($request['contents'][0]['parts'][0]['text'], '- CPF [cpf]: 529.982.247-26 (inválido: peça para o cliente conferir)')
            && str_contains($request['contents'][0]['parts'][0]['text'], '- Nome da empresa [nome_da_empresa]: (falta perguntar)'));
    }

    public function test_complete_triage_becomes_ready_and_out_of_scope_comes_from_the_criteria(): void
    {
        TriageScript::factory()->for($this->account->organization)->create();
        ConversationTriage::factory()->for($this->conversation)->ready()->create(['status' => TriageStatus::Collecting]);
        Http::fake([self::GEMINI_URL => Http::sequence()
            ->pushResponse($this->geminiJson([
                'action' => 'reply',
                'reply' => 'Recebi tudo, obrigado! A doutora vai analisar e te retorna.',
                'reason' => 'Ficha completa.',
                'triage' => ['script' => 'Ação trabalhista', 'answers' => [], 'status' => 'coletando', 'summary' => 'Tudo respondido.'],
            ]))
            ->pushResponse($this->geminiJson([
                'action' => 'reply',
                'reply' => 'Obrigado! A doutora vai analisar e te retorna.',
                'reason' => 'Ficha completa.',
                'triage' => ['script' => 'Ação trabalhista', 'answers' => [['field' => 'data_em_que_saiu_da_empresa', 'value' => '10/01/2022']], 'status' => 'fora', 'summary' => 'Saiu há mais de 2 anos.'],
            ])),
        ]);

        app(ConversationAssistant::class)->analyze($this->clientSays('Fui demitido'));

        $this->assertSame(TriageStatus::Ready, $this->conversation->fresh()->triage->status);

        app(ConversationAssistant::class)->analyze($this->clientSays('Na verdade saí em janeiro de 2022'));

        $triage = $this->conversation->fresh()->triage;
        $this->assertSame(TriageStatus::OutOfScope, $triage->status);
        $this->assertSame('10/01/2022', $triage->answers['data_em_que_saiu_da_empresa']['value']);
        $this->assertNull($triage->decision, 'O assistente nunca recusa o cliente sozinho.');
    }

    public function test_photo_expected_by_the_triage_is_kept_for_the_provider(): void
    {
        TriageScript::factory()->for($this->account->organization)->airConditioning()->create();
        ConversationTriage::factory()->for($this->conversation)->create([
            'script_name' => 'Instalação de ar-condicionado',
            'fields' => TriageScript::factory()->airConditioning()->make()->fields,
        ]);
        Http::fake([self::GEMINI_URL => $this->geminiJson([
            'action' => 'reply',
            'reply' => 'Recebi a foto, obrigado! Qual a potência do aparelho?',
            'reason' => 'Foto guardada; falta a potência.',
            'triage' => ['script' => 'Instalação de ar-condicionado', 'answers' => [], 'status' => 'coletando', 'summary' => ''],
        ])]);

        $message = $this->clientSays(null, ['type' => 'image', 'payload' => ['type' => 'image', 'image' => ['id' => 'MEDIA2', 'mime_type' => 'image/jpeg']]]);
        app(ConversationAssistant::class)->analyze($message);

        $conversation = $this->conversation->fresh();
        $this->assertSame(['value' => TriageAnswers::PHOTO_RECEIVED, 'valid' => true], $conversation->triage->answers['foto_do_local']);
        $this->assertSame('Recebi a foto, obrigado! Qual a potência do aparelho?', $conversation->suggestion_body);
        $this->assertNull($message->fresh()->media_text, 'A IA não vê a foto.');
        Http::assertSent(fn (Request $request): bool => str_contains($request['contents'][0]['parts'][0]['text'], '[foto guardada para o prestador; você não vê o conteúdo]'));
    }

    public function test_photo_without_a_triage_waiting_for_it_still_asks_for_text(): void
    {
        Http::preventStrayRequests();
        TriageScript::factory()->for($this->account->organization)->create();

        $message = $this->clientSays(null, ['type' => 'image', 'payload' => ['type' => 'image', 'image' => ['id' => 'MEDIA2', 'mime_type' => 'image/jpeg']]]);
        app(ConversationAssistant::class)->analyze($message);

        $this->assertSame(ConversationAssistant::PHOTO_REPLY, $this->conversation->fresh()->suggestion_body);
    }

    public function test_accepting_saves_the_contact_with_the_name_from_the_triage(): void
    {
        ConversationTriage::factory()->for($this->conversation)->ready()->create();
        $this->clientSays('Fui demitido');

        $inbox = app(ConversationInbox::class);
        $this->assertSame([$this->conversation->id], $inbox->search('fichas')->pluck('id')->all());

        $inbox->decideTriage($this->conversation->id, TriageDecision::Accepted->value);

        $this->assertSame('Ana Paula Ferreira', $this->conversation->contact->fresh()->name);
        $triage = $this->conversation->fresh()->triage;
        $this->assertSame(TriageDecision::Accepted, $triage->decision);
        $this->assertNotNull($triage->decided_at);
        $this->assertTrue($inbox->search('fichas')->isEmpty());
    }

    public function test_real_conversation_shows_the_triage_and_declining_sends_nothing(): void
    {
        Http::preventStrayRequests();
        ConversationTriage::factory()->for($this->conversation)->ready()->create();
        $this->clientSays('Fui demitido');

        Livewire::test('pages::messages', ['conversation' => $this->conversation->id])
            ->assertSee('Ficha · Ação trabalhista')
            ->assertSee('Pronto para você')
            ->assertSee('***.982.247-**')
            ->assertSee('Vou atender')
            ->call('declineTriage')
            ->assertSet('draft', fn (string $draft): bool => str_starts_with($draft, 'Olá, '))
            ->assertSee('Você não vai atender');

        $this->assertSame(TriageDecision::Declined, $this->conversation->fresh()->triage->decision);
        $this->assertSame(1, Message::query()->count(), 'A resposta fica na caixa de texto; nada é enviado.');
    }

    private function clientSays(?string $body, array $attributes = []): Message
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
