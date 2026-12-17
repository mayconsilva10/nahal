<?php

namespace Tests\Feature;

use App\Support\Ai\InterviewAssistant;
use App\Support\Demo\BusinessRepository;
use App\Support\Demo\InterviewRepository;
use App\Support\Demo\InterviewScript;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class InterviewAiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->signIn();
    }

    private const GEMINI_URL = 'generativelanguage.googleapis.com/*';

    public function test_without_ai_key_the_interview_uses_the_simulated_rules(): void
    {
        Http::preventStrayRequests();

        $this->assertFalse(app(InterviewAssistant::class)->isEnabled());

        Livewire::test('pages::interview')
            ->assertDontSee('Respostas entendidas por IA')
            ->call('start', 'text')
            ->set('typedAnswer', 'Faço instalação de ar-condicionado.')
            ->call('submitTyped')
            ->assertSet('answers.services.status', 'confirmed')
            ->assertSet('answers.services.summary', 'Faço instalação de ar-condicionado.');
    }

    public function test_ai_understands_the_answer_with_context_of_the_business(): void
    {
        $this->enableGemini();
        Http::fake([self::GEMINI_URL => $this->geminiJson([
            'status' => 'confirmed',
            'summary' => 'Instala e limpa ar-condicionado split em casas.',
            'reply' => 'Perfeito! Vou contar isso aos clientes que perguntarem.',
        ])]);

        Livewire::test('pages::interview')
            ->assertSee('Respostas entendidas por IA (Gemini)')
            ->call('start', 'text')
            ->set('typedAnswer', 'Eu instalo e limpo split, só em casa.')
            ->call('submitTyped')
            ->assertSet('phase', 'answer')
            ->assertSet('answers.services.status', 'confirmed')
            ->assertSet('answers.services.summary', 'Instala e limpa ar-condicionado split em casas.')
            ->assertSee('Perfeito! Vou contar isso aos clientes que perguntarem.');

        Http::assertSent(function (Request $request): bool {
            return $request->hasHeader('x-goog-api-key', 'chave-de-teste')
                && str_contains($request->url(), 'models/gemini-teste:generateContent')
                && $request['generationConfig']['responseSchema']['type'] === 'OBJECT'
                && data_get($request->data(), 'generationConfig.responseSchema.properties.status.type') === 'STRING'
                && str_contains($request['contents'][0]['parts'][0]['text'], 'Maycon Climatização')
                && str_contains($request['contents'][0]['parts'][0]['text'], 'Eu instalo e limpo split, só em casa.');
        });
    }

    public function test_ai_builds_ten_questions_for_the_kind_of_business_and_ends_with_the_onboarding(): void
    {
        $this->enableGemini();
        app(BusinessRepository::class)->update(['business_name' => 'Lima Advocacia', 'activity' => 'Advogado']);
        Http::fake([self::GEMINI_URL => Http::sequence()
            ->push($this->geminiPayload(['questions' => [
                $this->generated('services', 'Em quais áreas do direito você atua?'),
                $this->generated('documents', 'Que documentos o cliente traz na primeira consulta?', 'Documentos da consulta'),
                $this->generated('Id-Invalido', 'Pergunta com id inválido'),
                $this->generated('onboarding', 'Pergunta que tenta ocupar o lugar do complemento'),
                $this->generated('pricing', 'Você cobra consulta ou os honorários dependem do caso?'),
            ]]))
            ->push($this->geminiPayload(['status' => 'confirmed', 'summary' => 'Atua em direito trabalhista.', 'reply' => 'Anotado!']))
            ->push($this->geminiPayload(['questions' => [
                $this->generated('documents', 'Para causas trabalhistas, que documentos o cliente traz?', 'Documentos da consulta'),
                $this->generated('pricing', 'Você cobra consulta ou os honorários dependem do caso?'),
            ]]))]);

        $component = Livewire::test('pages::interview')
            ->call('start', 'text')
            ->assertSee('Pergunta 1 de 11')
            ->assertSee('Em quais áreas do direito você atua?')
            ->assertDontSee('Pergunta com id inválido')
            ->assertDontSee('Pergunta que tenta ocupar o lugar do complemento');

        $questions = app(InterviewScript::class)->questions();
        $this->assertCount(11, $questions);
        $this->assertSame(['services', 'documents', 'pricing'], array_slice(array_keys($questions), 0, 3));
        $this->assertSame('onboarding', array_key_last($questions));
        $this->assertSame('Documentos da consulta', $questions['documents']['label']);
        $this->assertSame('Agora imagine que o assistente é um funcionário novo. O que ele precisa saber para atender do seu jeito?', $questions['onboarding']['question']);

        foreach (InterviewScript::REQUIRED_TOPICS as $required) {
            $this->assertArrayHasKey($required, $questions);
        }

        $component->set('typedAnswer', 'Trabalhista.')
            ->call('submitTyped')
            ->assertSet('answers.services.summary', 'Atua em direito trabalhista.')
            ->call('confirmUnderstanding')
            ->assertSet('questionId', 'documents')
            ->assertSee('Para causas trabalhistas, que documentos o cliente traz?');

        // O assunto já respondido continua na entrevista, mesmo que a IA o tenha deixado de fora.
        $questions = app(InterviewScript::class)->questions();
        $this->assertSame('services', array_key_first($questions));
        $this->assertCount(11, $questions);

        Http::assertSent(fn (Request $request): bool => str_contains($request['contents'][0]['parts'][0]['text'], 'Pergunta feita: Em quais áreas do direito você atua?'));
        Http::assertSent(fn (Request $request): bool => str_contains($request['contents'][0]['parts'][0]['text'], 'Lima Advocacia (Advogado)'));
        Http::assertSentCount(3);

        $component->call('pause')->call('resume');
        Http::assertSentCount(3);
    }

    public function test_without_ai_there_are_ten_default_questions_and_the_onboarding_comes_last(): void
    {
        app(BusinessRepository::class)->update(['activity' => 'Advogado', 'region' => '']);

        $questions = app(InterviewScript::class)->questions();

        $this->assertSame(['services', 'restrictions', 'products', 'pricing', 'timeline', 'region', 'hours', 'emergency', 'payment', 'warranty', 'onboarding'], array_keys($questions));
        $this->assertSame('Além do seu serviço, você vende algum produto?', $questions['products']['question']);
        $this->assertStringNotContainsString('peças', $questions['products']['hint']);
        $this->assertStringStartsWith('Em quais cidades ou bairros você atende?', $questions['region']['question']);
    }

    public function test_onboarding_that_contradicts_an_answer_asks_the_provider_to_choose(): void
    {
        $component = $this->answerUntilOnboarding();

        $this->enableGemini();
        Http::fake([self::GEMINI_URL => $this->geminiJson([
            'conflict' => true,
            'message' => 'Antes você disse que só cobra depois de ver o local, e agora diz para passar o preço na hora.',
            'conflicting_ids' => ['pricing'],
            'prevail' => [
                ['id' => 'onboarding', 'summary' => 'Fala de um jeito simples. Passa o preço da instalação na hora: R$ 450,00.'],
                ['id' => 'pricing', 'summary' => 'Instalação por R$ 450,00, sem precisar avaliar o local.'],
            ],
            'exception' => [],
        ])]);

        $component->assertSee('Agora imagine que o assistente é um funcionário novo.')
            ->set('typedAnswer', 'Fale simples e já passe o preço da instalação na hora: 450 reais.')
            ->call('submitTyped')
            ->assertSet('phase', 'conflict')
            ->assertSee('Antes você disse que só cobra depois de ver o local')
            ->assertSee('Vale o novo')
            ->assertDontSee('Manter como estava')
            ->call('resolveConflict', 'rewrite')
            ->assertSet('phase', 'edit')
            ->assertSet('editText', 'Fale simples e já passe o preço da instalação na hora: 450 reais.')
            ->call('cancelEdit')
            ->assertSet('phase', 'question')
            ->assertSet('questionId', 'onboarding')
            ->set('typedAnswer', 'Fale simples e já passe o preço da instalação na hora: 450 reais.')
            ->call('submitTyped')
            ->assertSet('phase', 'conflict')
            ->call('resolveConflict', 'prevail')
            ->assertSet('phase', 'answer')
            ->assertSet('answers.onboarding.summary', 'Fala de um jeito simples. Passa o preço da instalação na hora: R$ 450,00.')
            ->assertSet('answers.pricing.summary', 'Instalação por R$ 450,00, sem precisar avaliar o local.');

        Http::assertSent(fn (Request $request): bool => str_contains($request->body(), 'regras de como o assistente deve trabalhar')
            && str_contains($request['contents'][0]['parts'][0]['text'], '[pricing] Preços e orçamentos'));
    }

    public function test_ai_can_leave_a_vague_answer_pending(): void
    {
        $this->enableGemini();
        Http::fake([self::GEMINI_URL => $this->geminiJson([
            'status' => 'pending',
            'summary' => 'algo inventado',
            'reply' => 'Deixo marcado para confirmar depois.',
        ])]);

        Livewire::test('pages::interview')
            ->call('start', 'text')
            ->set('typedAnswer', 'Ah, um pouco de tudo')
            ->call('submitTyped')
            ->assertSet('answers.services.status', 'pending')
            ->assertSet('answers.services.summary', '')
            ->assertSee('Pendente');
    }

    public function test_ai_failure_falls_back_to_the_rules_without_blocking_the_interview(): void
    {
        $this->enableGemini();
        Http::fake([self::GEMINI_URL => Http::response(['error' => ['message' => 'API key not valid']], 401)]);

        Livewire::test('pages::interview')
            ->call('start', 'text')
            ->set('typedAnswer', 'Faço instalação de ar-condicionado.')
            ->call('submitTyped')
            ->assertSet('phase', 'answer')
            ->assertSet('answers.services.status', 'confirmed')
            ->assertSet('answers.services.summary', 'Faço instalação de ar-condicionado.');
    }

    public function test_recorded_voice_is_transcribed_by_the_ai_for_review(): void
    {
        $this->enableGemini();
        Http::fake([self::GEMINI_URL => $this->geminiText('Faço instalação e limpeza de split.')]);

        Livewire::test('pages::interview')
            ->call('start')
            ->call('startRecording')
            ->call('stopRecording')
            ->assertSet('micState', 'processing')
            ->call('receiveAudio', base64_encode('audio-falso'), 'audio/webm')
            ->assertSet('phase', 'review')
            ->assertSet('transcript', 'Faço instalação e limpeza de split.')
            ->assertSet('micState', 'idle');

        Http::assertSent(fn (Request $request): bool => data_get($request->data(), 'contents.0.parts.1.inline_data') === [
            'mime_type' => 'audio/webm',
            'data' => base64_encode('audio-falso'),
        ]);
    }

    public function test_transcription_failure_offers_to_try_again_or_type(): void
    {
        $this->enableGemini();
        Http::fake([self::GEMINI_URL => $this->geminiText('')]);

        Livewire::test('pages::interview')
            ->call('start')
            ->call('stopRecording')
            ->call('receiveAudio', base64_encode('silencio'), 'audio/webm')
            ->assertSet('phase', 'question')
            ->assertSet('micError', 'failed')
            ->assertSee('Não consegui ouvir sua resposta');
    }

    public function test_invalid_audio_is_rejected_without_calling_the_ai(): void
    {
        $this->enableGemini();
        Http::fake();

        $component = Livewire::test('pages::interview')->call('start');
        $sentBeforeRecording = count(Http::recorded());

        $component->call('receiveAudio', base64_encode('x'), 'text/html')
            ->assertSet('micError', 'failed')
            ->call('dismissError')
            ->call('receiveAudio', 'não é base64!', 'audio/webm')
            ->assertSet('micError', 'failed');

        Http::assertSentCount($sentBeforeRecording);
    }

    public function test_simulated_demonstrations_keep_the_simulated_transcription(): void
    {
        $this->enableGemini();

        $this->get(route('entrevista', ['simular' => 'voz']))->assertOk();

        Livewire::withQueryParams(['simular' => 'voz'])
            ->test('pages::interview')
            ->assertSet('simulate', 'voz')
            ->call('start')
            ->call('stopRecording')
            ->assertSeeHtml('$wire.transcribe()');
    }

    public function test_saved_profile_shows_how_the_assistant_will_serve_customers_built_by_ai(): void
    {
        $component = $this->completeInterview();

        $this->enableGemini();
        Http::fake([self::GEMINI_URL => $this->geminiJson([
            'instructions' => [
                'Cumprimente o cliente pelo nome, de forma simpática.',
                'Não informe preço final de instalação sem avaliar o local.',
            ],
            'example' => 'Oi, Carlos! Fazemos sim instalação de split. Posso marcar uma avaliação?',
        ])]);

        $component->call('confirmProfile')
            ->assertSet('phase', 'done')
            ->assertSee('Como vou atender seus clientes')
            ->assertSee('Montado pela IA')
            ->assertSee('Não informe preço final de instalação sem avaliar o local.')
            ->assertSee('Oi, Carlos! Fazemos sim instalação de split.')
            ->assertDontSee('Refazer a entrevista');

        $guide = app(InterviewRepository::class)->state()['guide'];
        $this->assertSame(InterviewAssistant::SOURCE_AI, $guide['source']);
        $this->assertCount(2, $guide['instructions']);

        Livewire::test('pages::interview')
            ->assertSet('phase', 'done')
            ->assertSee('Cumprimente o cliente pelo nome, de forma simpática.');
    }

    public function test_without_ai_the_service_guide_uses_only_confirmed_answers(): void
    {
        $this->completeInterview()
            ->call('confirmProfile')
            ->assertSee('Como vou atender seus clientes')
            ->assertDontSee('Montado pela IA')
            ->assertSee('Serviços oferecidos: Instalação, limpeza e manutenção preventiva de ar-condicionado split.')
            ->assertSee('Nunca invente preço, horário ou condição que não foi confirmada.');

        $this->assertSame(InterviewAssistant::SOURCE_RULES, app(InterviewRepository::class)->state()['guide']['source']);
    }

    public function test_a_completed_profile_cannot_be_restarted_from_scratch(): void
    {
        $component = $this->completeInterview()->call('confirmProfile');
        $guide = app(InterviewRepository::class)->state()['guide'];

        $component->call('restart')
            ->assertSet('phase', 'done')
            ->assertNotSet('answers', []);

        $state = app(InterviewRepository::class)->state();
        $this->assertTrue($state['completed']);
        $this->assertSame($guide, $state['guide']);
        $this->assertFalse(app(InterviewRepository::class)->canRestart());
    }

    public function test_correcting_an_item_after_completion_keeps_the_service_guide_active(): void
    {
        $component = $this->completeInterview()->call('confirmProfile');
        $guide = app(InterviewRepository::class)->state()['guide'];

        $component->call('reviewAnswers')
            ->call('answerNow', 'payment')
            ->set('editText', 'Pix e dinheiro.')
            ->call('submitEdit')
            ->assertSet('answers.payment.summary', 'Pix e dinheiro.');

        $state = app(InterviewRepository::class)->state();
        $this->assertTrue($state['completed']);
        $this->assertSame($guide, $state['guide']);
        $this->assertFalse(app(InterviewRepository::class)->hasProgress());

        Livewire::test('pages::interview')
            ->assertSet('phase', 'done')
            ->assertDontSee('Recomeçar do zero');
    }

    public function test_teach_the_ai_is_always_reachable_from_the_app(): void
    {
        $this->get(route('agenda.index'))
            ->assertOk()
            ->assertSee('Ensinar a IA')
            ->assertSee(route('conhecimento'), false);

        $this->completeInterview()->call('confirmProfile');

        $this->get(route('inicio'))
            ->assertOk()
            ->assertDontSee('Ensine seu negócio ao assistente')
            ->assertSee('O assistente conhece 92% do seu negócio')
            ->assertSee('Ensinar a IA')
            ->assertSee(route('conhecimento'), false);
    }

    public function test_complement_that_contradicts_a_rule_warns_and_offers_options(): void
    {
        $component = $this->completeInterview();

        $this->enableGemini();
        Http::fake([self::GEMINI_URL => $this->geminiJson($this->restrictionsConflict())]);

        $component->call('complement', 'services')
            ->set('editText', 'Também instalo acima do segundo andar.')
            ->call('submitEdit')
            ->assertSet('phase', 'conflict')
            ->assertSee('Isso vai contra uma regra sua')
            ->assertSee('Você disse antes que não instala acima do 2º andar.')
            ->assertSee('Não faz instalação acima do 2º andar nem ar-condicionado automotivo.')
            ->assertSee('Vale o novo')
            ->assertSee('Abrir uma exceção')
            ->assertSee('Manter como estava')
            ->call('resolveConflict', 'prevail')
            ->assertSet('phase', 'answer')
            ->assertSet('answers.services.summary', 'Instala, limpa e faz manutenção de split, inclusive acima do 2º andar.')
            ->assertSet('answers.restrictions.summary', 'Não faz ar-condicionado automotivo.')
            ->assertSee('também ajustei: serviços que não faz')
            ->call('confirmUnderstanding')
            ->assertSet('phase', 'summary');

        $this->assertStringEndsWith('Também instalo acima do segundo andar.', app(InterviewRepository::class)->state()['answers']['services']['answer']);

        Http::assertSent(fn (Request $request): bool => str_contains($request['contents'][0]['parts'][0]['text'], '[restrictions] Serviços que não faz')
            && str_contains($request['contents'][0]['parts'][0]['text'], 'Também instalo acima do segundo andar.'));
    }

    public function test_conflict_can_be_kept_as_it_was_or_rewritten(): void
    {
        $component = $this->completeInterview();

        $this->enableGemini();
        Http::fake([self::GEMINI_URL => $this->geminiJson($this->restrictionsConflict())]);

        $component->call('complement', 'services')
            ->set('editText', 'Também instalo acima do segundo andar.')
            ->call('submitEdit')
            ->call('resolveConflict', 'rewrite')
            ->assertSet('phase', 'edit')
            ->assertSet('editMode', 'complement')
            ->assertSet('editText', 'Também instalo acima do segundo andar.')
            ->call('submitEdit')
            ->call('resolveConflict', 'keep')
            ->assertSet('phase', 'summary')
            ->assertSet('conflict', null)
            ->assertSet('answers.restrictions.summary', 'Não faz instalação acima do 2º andar nem ar-condicionado automotivo.')
            ->assertSet('answers.services.summary', 'Instalação, limpeza e manutenção preventiva de ar-condicionado split.');
    }

    public function test_complement_without_conflict_is_understood_together_with_what_was_taught(): void
    {
        $component = $this->completeInterview();

        $this->enableGemini();
        Http::fake([self::GEMINI_URL => Http::sequence()
            ->pushResponse($this->geminiJson(['conflict' => false, 'message' => '', 'conflicting_ids' => [], 'prevail' => [], 'exception' => []]))
            ->pushResponse($this->geminiJson([
                'status' => 'confirmed',
                'summary' => 'Instalação, limpeza e manutenção de split, e também higienização.',
                'reply' => 'Anotado!',
            ])),
        ]);

        $component->call('complement', 'services')
            ->set('editText', 'Também faço higienização.')
            ->call('submitEdit')
            ->assertSet('phase', 'answer')
            ->assertSet('answers.services.summary', 'Instalação, limpeza e manutenção de split, e também higienização.');

        Http::assertSentCount(2);
    }

    /**
     * Resposta da IA apontando que o complemento contradiz a regra de serviços que não faz.
     *
     * @return array<string, mixed>
     */
    private function restrictionsConflict(): array
    {
        return [
            'conflict' => true,
            'message' => 'Você disse antes que não instala acima do 2º andar.',
            'conflicting_ids' => ['restrictions', 'inventado'],
            'prevail' => [
                ['id' => 'services', 'summary' => 'Instala, limpa e faz manutenção de split, inclusive acima do 2º andar.'],
                ['id' => 'restrictions', 'summary' => 'Não faz ar-condicionado automotivo.'],
            ],
            'exception' => [
                ['id' => 'services', 'summary' => 'Instala split; acima do 2º andar só com avaliação.'],
            ],
        ];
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
     */
    private function geminiJson(array $data): mixed
    {
        return $this->geminiText(json_encode($data));
    }

    /**
     * Corpo da resposta do Gemini com um JSON (para sequências de respostas).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function geminiPayload(array $data): array
    {
        return [
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [['text' => json_encode($data)]]],
                'finishReason' => 'STOP',
            ]],
        ];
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
     * Pergunta gerada pela IA para o ramo.
     *
     * @return array<string, string>
     */
    private function generated(string $id, string $question, string $label = 'Assunto do ramo'): array
    {
        return ['id' => $id, 'title' => 'Assunto', 'label' => $label, 'section' => 'work', 'question' => $question, 'hint' => 'Ex.: algo.', 'client_question' => 'Pergunta do cliente?'];
    }

    /**
     * Responde as 10 perguntas sobre o ramo com as falas simuladas (sem IA) e para no complemento final.
     */
    private function answerUntilOnboarding(): Testable
    {
        $component = Livewire::test('pages::interview')->call('start');

        while ($component->get('phase') === 'question' && $component->get('questionId') !== InterviewScript::ONBOARDING) {
            $component->call('stopRecording')
                ->call('transcribe')
                ->call('submitTranscript')
                ->call('confirmUnderstanding');
        }

        return $component->call('useTyping');
    }

    /**
     * Responde todo o roteiro com as falas simuladas (sem IA) e chega ao resumo.
     */
    private function completeInterview(): Testable
    {
        $component = Livewire::test('pages::interview')->call('start');

        while ($component->get('phase') === 'question') {
            $component->call('stopRecording')
                ->call('transcribe')
                ->call('submitTranscript')
                ->call('confirmUnderstanding');
        }

        return $component;
    }
}
