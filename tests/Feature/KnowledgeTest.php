<?php

namespace Tests\Feature;

use App\Support\Ai\BusinessKnowledge;
use App\Support\Ai\KnowledgeCoach;
use App\Support\Demo\BusinessRepository;
use App\Support\Demo\InterviewRepository;
use App\Support\Demo\InterviewScript;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class KnowledgeTest extends TestCase
{
    private const GEMINI_URL = 'generativelanguage.googleapis.com/*';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->signIn();
    }

    public function test_page_is_reachable_from_its_route(): void
    {
        $this->get(route('conhecimento'))
            ->assertOk()
            ->assertSee('Ensine seu assistente');
    }

    public function test_without_an_interview_it_invites_to_start_the_conversation(): void
    {
        Livewire::test('pages::knowledge')
            ->assertSee('Seu assistente ainda não conhece seu negócio')
            ->assertSee(route('entrevista'), false)
            ->assertSee('0 de 11')
            ->assertSee('Falta me ensinar (11)');
    }

    public function test_what_the_assistant_knows_is_shown_as_a_conversation_example(): void
    {
        $this->teachEverythingButEmergency();

        Livewire::test('pages::knowledge')
            ->assertDontSee('Seu assistente ainda não conhece seu negócio')
            ->assertSee('10 de 11')
            ->assertSee('Falta me ensinar (1)')
            ->assertSee('E emergência fora desse horário, você atende?')
            ->assertSee('O que eu já sei (10)')
            ->assertSee('Aceita cartão?')
            ->assertSee('Aceito Pix, dinheiro e cartão. No cartão, parcelo em até 3 vezes.');
    }

    public function test_a_missing_topic_is_answered_by_voice_checked_and_saved(): void
    {
        $this->teachEverythingButEmergency();

        $component = Livewire::test('pages::knowledge')
            ->call('answer', 'emergency')
            ->assertSet('phase', 'teach')
            ->assertSee('E emergência fora desse horário, você atende?')
            ->call('startRecording')
            ->call('stopRecording')
            ->assertSet('micState', 'processing')
            ->call('simulateTranscription')
            ->assertSet('heard', true)
            ->assertSee('Confira o que eu ouvi')
            ->call('learn')
            ->assertSet('phase', 'preview')
            ->assertSee('Não entendi direito');

        $component->call('tryAgain')
            ->assertSet('phase', 'teach')
            ->call('useTyping')
            ->set('text', 'Atendo emergência até as 22h, com taxa de R$ 100.')
            ->call('learn')
            ->assertSee('Isso mesmo, pode guardar')
            ->assertSee('Atendo emergência até as 22h, com taxa de R$ 100.')
            ->call('save')
            ->assertSet('phase', 'overview')
            ->assertSee('Pronto, aprendi! Guardei em “Urgência”.')
            ->assertSee('11 de 11');

        $state = app(InterviewRepository::class)->state();
        $this->assertSame('confirmed', $state['answers']['emergency']['status']);
        $this->assertSame('text', $state['answers']['emergency']['origin']);
        $this->assertSame(100, app(BusinessRepository::class)->profile()['knowledge_progress']);
    }

    public function test_free_teaching_without_ai_becomes_an_extra_rule_that_reaches_the_guide_and_can_be_forgotten(): void
    {
        $this->teachEverythingButEmergency();

        $component = Livewire::test('pages::knowledge')
            ->call('teach')
            ->assertSee('O que você quer me ensinar?')
            ->call('useTyping')
            ->call('learn')
            ->assertHasErrors(['text' => 'required'])
            ->set('text', 'Levo minhas próprias ferramentas.')
            ->call('learn')
            ->assertSet('lesson.topic', KnowledgeCoach::TOPIC_EXTRA)
            ->assertSee('Regra nova')
            ->call('save')
            ->assertSee('Outras coisas que você me ensinou')
            ->assertSee('Levo minhas próprias ferramentas.');

        $state = app(InterviewRepository::class)->state();
        $this->assertCount(1, $state['extras']);
        $this->assertContains('Levo minhas próprias ferramentas.', $state['guide']['instructions']);

        $component->call('confirmForget', $state['extras'][0]['id'])
            ->assertDispatched('open-modal', name: 'esquecer-regra')
            ->call('forget')
            ->assertSee('Pronto, esqueci essa regra.')
            ->assertDontSee('Outras coisas que você me ensinou');

        $this->assertSame([], app(InterviewRepository::class)->extras());
    }

    public function test_cancel_returns_to_the_overview_without_saving(): void
    {
        $this->teachEverythingButEmergency();

        Livewire::test('pages::knowledge')
            ->call('change', 'payment')
            ->assertSee('O que mudou?')
            ->assertSee('Hoje eu respondo:')
            ->call('cancel')
            ->assertSet('phase', 'overview')
            ->assertSet('topicId', null);
    }

    public function test_unknown_topic_is_ignored(): void
    {
        Livewire::test('pages::knowledge')
            ->call('answer', 'nao-existe')
            ->assertSet('phase', 'overview');
    }

    public function test_microphone_denied_explains_how_to_solve(): void
    {
        Livewire::test('pages::knowledge')
            ->call('teach')
            ->call('microphoneDenied')
            ->assertSee('O microfone está bloqueado')
            ->call('useTyping')
            ->assertSet('inputMode', 'text');
    }

    public function test_with_ai_a_change_merges_with_what_was_known_and_shows_how_it_will_answer(): void
    {
        $this->teachEverythingButEmergency();
        $this->enableGemini();
        Http::fake([self::GEMINI_URL => Http::sequence()
            ->push($this->geminiBody([
                'understood' => true,
                'topic' => 'payment',
                'summary' => 'Pix, dinheiro, cartão (até 3x) e boleto.',
                'client' => 'Aceita boleto?',
                'reply' => 'Aceito sim! Também tem Pix, dinheiro e cartão em até 3x.',
                'message' => 'Entendi! Agora vou dizer que você também aceita boleto.',
            ]))
            ->push($this->geminiBody(['instructions' => ['Informe que aceita boleto.'], 'example' => '']))]);

        Livewire::test('pages::knowledge')
            ->call('change', 'payment')
            ->call('useTyping')
            ->set('text', 'Agora também aceito boleto.')
            ->call('learn')
            ->assertSee('Entendi! Agora vou dizer que você também aceita boleto.')
            ->assertSee('Aceita boleto?')
            ->call('save')
            ->assertSee('Pronto, aprendi! Guardei em “Pagamento”.')
            ->assertSee('Aceito sim! Também tem Pix, dinheiro e cartão em até 3x.');

        $state = app(InterviewRepository::class)->state();
        $this->assertSame('Pix, dinheiro, cartão (até 3x) e boleto.', $state['answers']['payment']['summary']);
        $this->assertStringEndsWith('Agora também aceito boleto.', $state['answers']['payment']['answer']);
        $this->assertSame('Aceita boleto?', $state['examples']['payment']['client']);
        $this->assertSame(['Informe que aceita boleto.'], $state['guide']['instructions']);

        Http::assertSent(fn (Request $request): bool => str_contains($request['contents'][0]['parts'][0]['text'], 'Pix, dinheiro e cartão (até 3x no cartão).')
            && str_contains($request['contents'][0]['parts'][0]['text'], 'O prestador tocou no assunto [payment]')
            && str_contains($request['contents'][0]['parts'][0]['text'], 'Agora também aceito boleto.'));
    }

    public function test_with_ai_examples_are_generated_once_and_kept(): void
    {
        $this->teachEverythingButEmergency();
        $this->enableGemini();
        Http::fake([self::GEMINI_URL => Http::response($this->geminiBody(['items' => [
            ['id' => 'payment', 'client' => 'Posso pagar no cartão?', 'reply' => 'Pode sim! Parcelo em até 3x.'],
        ]]))]);

        Livewire::test('pages::knowledge')
            ->assertSee('Preparando um exemplo de conversa...')
            ->call('loadExamples')
            ->assertSee('Posso pagar no cartão?')
            ->assertSee('Pode sim! Parcelo em até 3x.');

        Livewire::test('pages::knowledge')->assertSee('Pode sim! Parcelo em até 3x.');

        // Uma chamada adapta as perguntas ao ramo e outra gera os exemplos; a segunda visita não chama a IA.
        Http::assertSentCount(2);
    }

    public function test_with_ai_the_topics_are_asked_in_the_terms_of_the_business(): void
    {
        app(BusinessRepository::class)->update(['business_name' => 'Lima Advocacia', 'activity' => 'Advogado']);
        $this->enableGemini();
        Http::fake([self::GEMINI_URL => Http::response($this->geminiBody(['questions' => [
            ['id' => 'warranty', 'title' => 'Desistência', 'question' => 'O que acontece se o cliente desistir do contrato ou faltar à consulta?', 'hint' => 'Ex.: cobro a consulta.'],
        ]]))]);

        Livewire::test('pages::knowledge')
            ->assertSee('Você dá garantia? E se o cliente cancelar em cima da hora?')
            ->call('loadExamples')
            ->assertSee('Desistência')
            ->assertSee('O que acontece se o cliente desistir do contrato ou faltar à consulta?')
            ->assertDontSee('Você dá garantia? E se o cliente cancelar em cima da hora?');

        Http::assertSent(fn (Request $request): bool => str_contains($request['contents'][0]['parts'][0]['text'], 'Lima Advocacia (Advogado)'));
    }

    public function test_test_mode_without_ai_answers_with_what_was_taught_and_calls_the_provider_when_needed(): void
    {
        $this->teachEverythingButEmergency();

        Livewire::test('pages::knowledge')
            ->call('openTest')
            ->assertSee('Nada é enviado para ninguém.')
            ->call('askSuggestion', 2)
            ->assertSet('chat.0.text', 'Aceita cartão?')
            ->assertSet('chat.1.text', 'Aceito Pix, dinheiro e cartão. No cartão, parcelo em até 3 vezes.')
            ->call('askSuggestion', 4)
            ->assertSet('chat.3.action', 'human')
            ->assertSee('Nesta hora eu chamo você.')
            ->set('testMessage', 'Vocês atendem de madrugada? É urgente.')
            ->call('sendTest')
            ->assertSet('chat.5.action', 'human')
            ->assertSee('Você ainda não me ensinou sobre “Urgência”.')
            ->call('clearTest')
            ->assertSet('chat', []);
    }

    public function test_a_wrong_answer_in_the_test_can_be_fixed_and_returns_to_the_test(): void
    {
        $this->teachEverythingButEmergency();

        Livewire::test('pages::knowledge')
            ->call('openTest')
            ->call('askSuggestion', 2)
            ->call('fix', 1)
            ->assertSet('phase', 'teach')
            ->assertSet('testContext.client', 'Aceita cartão?')
            ->assertSee('Como eu devia ter respondido?')
            ->call('useTyping')
            ->set('text', 'Diga que no cartão de débito não tem parcelamento.')
            ->call('learn')
            ->call('save')
            ->assertSet('phase', 'test')
            ->assertSee('Pronto, aprendi! Pergunte de novo para ver a resposta nova.');

        $this->assertSame('Diga que no cartão de débito não tem parcelamento.', app(InterviewRepository::class)->extras()[0]['text']);
    }

    public function test_test_mode_with_ai_uses_the_same_knowledge_as_whatsapp_and_sends_nothing(): void
    {
        $this->teachEverythingButEmergency();
        app(InterviewRepository::class)->addExtra('Não trabalha em feriados.', InterviewRepository::ORIGIN_TEXT);
        $this->enableGemini();
        Http::fake([self::GEMINI_URL => Http::response($this->geminiBody([
            'action' => 'reply',
            'reply' => 'Em feriado eu não atendo, mas no dia seguinte já posso ir!',
            'reason' => 'Regra de feriados.',
        ]))]);

        Livewire::test('pages::knowledge')
            ->call('openTest')
            ->set('testMessage', 'Vocês atendem no feriado?')
            ->call('sendTest')
            ->assertSet('testMessage', '')
            ->assertSee('Em feriado eu não atendo, mas no dia seguinte já posso ir!');

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => str_contains($request['contents'][0]['parts'][0]['text'], '## O que o prestador ensinou')
            && str_contains($request['contents'][0]['parts'][0]['text'], '- Não trabalha em feriados.')
            && str_contains($request['contents'][0]['parts'][0]['text'], 'Cliente: Vocês atendem no feriado?'));
    }

    public function test_voice_is_transcribed_by_ai_and_shown_for_checking(): void
    {
        $this->enableGemini();
        Http::fake([self::GEMINI_URL => Http::response($this->geminiRaw('Não trabalho em feriados.'))]);

        Livewire::test('pages::knowledge')
            ->call('teach')
            ->call('startRecording')
            ->call('receiveAudio', base64_encode('audio-falso'), 'audio/webm')
            ->assertSet('text', 'Não trabalho em feriados.')
            ->assertSet('origin', InterviewRepository::ORIGIN_VOICE)
            ->assertSee('Confira o que eu ouvi');
    }

    public function test_extra_rules_are_part_of_the_business_knowledge(): void
    {
        $text = app(BusinessKnowledge::class)->describe(
            ['business_name' => 'Clima Bom'],
            ['extras' => [['id' => '1', 'text' => 'Leva as próprias ferramentas.', 'origin' => 'text']]],
            [],
            [],
        );

        $this->assertStringContainsString('## Outras regras ensinadas pelo prestador', $text);
        $this->assertStringContainsString('- Leva as próprias ferramentas.', $text);
    }

    /**
     * Entrevista concluída com as falas de exemplo, deixando só a emergência sem resposta.
     */
    private function teachEverythingButEmergency(): void
    {
        $answers = [];

        foreach (app(InterviewScript::class)->questions() as $id => $question) {
            $answers[$id] = $id === 'emergency'
                ? ['answer' => '', 'summary' => '', 'status' => 'pending', 'reply' => '', 'origin' => 'skipped']
                : ['answer' => $question['sample'], 'summary' => $question['sample_summary'], 'status' => 'confirmed', 'reply' => '', 'origin' => 'voice'];
        }

        app(InterviewRepository::class)->complete($answers, ['instructions' => ['Seja simpático.'], 'example' => '', 'source' => 'rules']);
    }

    private function enableGemini(): void
    {
        config([
            'services.ai.provider' => 'gemini',
            'services.gemini.key' => 'chave-de-teste',
            'services.gemini.model' => 'gemini-teste',
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function geminiBody(array $data): array
    {
        return $this->geminiRaw(json_encode($data));
    }

    /**
     * @return array<string, mixed>
     */
    private function geminiRaw(string $text): array
    {
        return [
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [['text' => $text]]],
                'finishReason' => 'STOP',
            ]],
        ];
    }
}
