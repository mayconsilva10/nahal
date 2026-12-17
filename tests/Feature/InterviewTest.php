<?php

namespace Tests\Feature;

use App\Support\Demo\BusinessRepository;
use App\Support\Demo\InterviewRepository;
use App\Support\Demo\InterviewScript;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class InterviewTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->signIn();
    }

    public function test_interview_page_shows_introduction(): void
    {
        $this->get(route('entrevista'))
            ->assertOk()
            ->assertSee('<title>Entrevista · ServiceFlow</title>', false)
            ->assertSee('Vamos conhecer seu negócio?')
            ->assertSee('Vou conhecer um pouco sobre seu negócio')
            ->assertSee('Toque para começar')
            ->assertSee('Prefiro digitar')
            ->assertSee('Você pode pausar e continuar depois')
            ->assertDontSee('Navegação principal');
    }

    public function test_first_question_follows_the_document(): void
    {
        Livewire::test('pages::interview')
            ->call('start')
            ->assertSet('phase', 'question')
            ->assertSet('questionId', 'services')
            ->assertSee('Pergunta 1 de 11')
            ->assertSee('Qual serviço você faz?')
            ->assertSee('Toque para falar');
    }

    public function test_voice_answer_goes_through_recording_processing_review_and_confirmation(): void
    {
        Livewire::test('pages::interview')
            ->call('start')
            ->call('startRecording')
            ->assertSet('micState', 'recording')
            ->assertSee('Ouvindo... toque para parar')
            ->call('stopRecording')
            ->assertSet('micState', 'processing')
            ->assertSee('Entendendo o que você disse...')
            ->call('transcribe')
            ->assertSet('phase', 'review')
            ->assertSee('Confira o que eu entendi')
            ->assertSet('transcript', 'Sou técnico de ar-condicionado e faço instalação, limpeza e manutenção preventiva de aparelhos split.')
            ->call('submitTranscript')
            ->assertSet('phase', 'answer')
            ->assertSee('O que eu entendi')
            ->assertSee('Instalação, limpeza e manutenção preventiva de ar-condicionado split.')
            ->assertSee('Isso mesmo')
            ->call('confirmUnderstanding')
            ->assertSet('questionId', 'restrictions')
            ->assertSee('Pergunta 2 de 11');

        $state = app(InterviewRepository::class)->state();
        $this->assertSame('voice', $state['answers']['services']['origin']);
    }

    public function test_transcript_can_be_corrected_before_sending(): void
    {
        Livewire::test('pages::interview')
            ->call('start')
            ->call('stopRecording')
            ->call('transcribe')
            ->set('transcript', '')
            ->call('submitTranscript')
            ->assertHasErrors(['transcript' => 'required'])
            ->assertSee('Escreva sua resposta ou grave de novo.')
            ->set('transcript', 'faço instalação de ar-condicionado e conserto de geladeira')
            ->call('submitTranscript')
            ->assertHasNoErrors()
            ->assertSee('Faço instalação de ar-condicionado e conserto de geladeira')
            ->call('correct')
            ->assertSet('phase', 'edit')
            ->assertSet('editMode', 'correct')
            ->assertSet('editText', 'faço instalação de ar-condicionado e conserto de geladeira')
            ->assertSee('Corrigir o que ensinei')
            ->call('speakEdit')
            ->assertSet('phase', 'question')
            ->assertSet('micState', 'idle')
            ->assertDontSee('Pular pergunta');
    }

    public function test_correcting_from_summary_brings_the_previous_text_to_edit(): void
    {
        $this->completeInterview()
            ->call('answerNow', 'payment')
            ->assertSet('phase', 'edit')
            ->assertSet('editText', 'Pix, dinheiro e cartão. No cartão parcelo em até 3 vezes.')
            ->assertSee('O que eu sei hoje')
            ->set('editText', 'Pix e dinheiro.')
            ->call('submitEdit')
            ->assertSet('phase', 'answer')
            ->assertSet('answers.payment.summary', 'Pix e dinheiro.')
            ->assertSet('editMode', null)
            ->call('confirmUnderstanding')
            ->assertSet('phase', 'summary');
    }

    public function test_a_confirmed_item_can_be_complemented_from_summary(): void
    {
        $this->completeInterview()
            ->assertSee('Complementar')
            ->call('complement', 'payment')
            ->assertSet('phase', 'edit')
            ->assertSet('editText', '')
            ->assertSee('Complementar o que ensinei')
            ->call('submitEdit')
            ->assertHasErrors(['editText' => 'required'])
            ->set('editText', 'Também aceito boleto para empresas.')
            ->call('submitEdit')
            ->assertSet('phase', 'answer')
            ->assertSet('answers.payment.answer', 'Pix, dinheiro e cartão. No cartão parcelo em até 3 vezes. Também aceito boleto para empresas.')
            ->call('confirmUnderstanding')
            ->assertSet('phase', 'summary');
    }

    public function test_complementing_a_pending_item_is_ignored_and_cancel_returns_to_summary(): void
    {
        $this->completeInterview()
            ->call('complement', 'emergency')
            ->assertSet('phase', 'summary')
            ->call('complement', 'payment')
            ->call('cancelEdit')
            ->assertSet('phase', 'summary')
            ->assertSet('editMode', null)
            ->assertSet('answers.payment.summary', 'Pix, dinheiro e cartão (até 3x no cartão).');
    }

    public function test_typing_is_an_alternative_to_the_microphone(): void
    {
        Livewire::test('pages::interview')
            ->call('start', 'text')
            ->assertSet('inputMode', 'text')
            ->assertSee('Enviar resposta')
            ->call('submitTyped')
            ->assertHasErrors(['typedAnswer' => 'required'])
            ->set('typedAnswer', 'Faço instalação e manutenção de ar-condicionado.')
            ->call('submitTyped')
            ->assertHasNoErrors()
            ->assertSet('phase', 'answer')
            ->assertSee('Entrevista por texto')
            ->call('confirmUnderstanding')
            ->call('useVoice')
            ->assertSet('inputMode', 'voice')
            ->assertSee('Toque para falar');
    }

    public function test_pricing_that_depends_on_evaluation_is_not_quoted_as_final(): void
    {
        $component = $this->answerUntil('pricing');

        $component->call('stopRecording')
            ->call('transcribe')
            ->call('submitTranscript')
            ->assertSee('não informar um preço definitivo sem conhecer as condições do serviço');
    }

    public function test_microphone_denied_and_recording_failure_explain_how_to_solve(): void
    {
        Livewire::test('pages::interview')
            ->call('start')
            ->call('microphoneDenied')
            ->assertSet('micError', 'denied')
            ->assertSee('O microfone está bloqueado')
            ->assertSee('permita o microfone')
            ->call('dismissError')
            ->assertSet('micError', null)
            ->call('recordingFailed')
            ->assertSee('Não consegui ouvir sua resposta')
            ->call('useTyping')
            ->assertSet('inputMode', 'text')
            ->assertSet('micError', null);
    }

    public function test_simulated_failure_happens_once_and_then_recording_works(): void
    {
        Livewire::withQueryParams(['simular' => 'falha'])
            ->test('pages::interview')
            ->assertSet('simulate', 'falha')
            ->call('start')
            ->call('startRecording')
            ->call('stopRecording')
            ->call('transcribe')
            ->assertSet('micError', 'failed')
            ->assertSet('phase', 'question')
            ->call('startRecording')
            ->call('stopRecording')
            ->call('transcribe')
            ->assertSet('phase', 'review');
    }

    public function test_unknown_simulation_is_ignored(): void
    {
        Livewire::withQueryParams(['simular' => 'qualquer'])
            ->test('pages::interview')
            ->assertSet('simulate', null);
    }

    public function test_unsure_answer_becomes_pending_instead_of_invented(): void
    {
        $component = $this->answerUntil('emergency');

        $component->call('stopRecording')
            ->call('transcribe')
            ->assertSet('transcript', 'Ainda não sei, preciso pensar.')
            ->call('submitTranscript')
            ->assertSee('Pendente')
            ->assertSee('O assistente não vai inventar uma resposta.');

        $this->assertSame(InterviewScript::STATUS_PENDING, $component->get('answers')['emergency']['status']);
    }

    public function test_emergency_question_is_skipped_when_hours_already_mention_it(): void
    {
        $component = $this->answerUntil('hours');

        $component->call('start', 'text')
            ->set('typedAnswer', 'Segunda a sábado, das 8h às 18h, e faço plantão de emergência 24h.')
            ->call('submitTyped')
            ->call('confirmUnderstanding')
            ->assertSet('questionId', 'payment')
            ->assertSee('de 10');
    }

    public function test_pause_keeps_answers_and_resume_continues_where_it_stopped(): void
    {
        $component = $this->answerUntil('products');

        $component->call('pause')
            ->assertSet('phase', 'paused')
            ->assertSee('Entrevista pausada')
            ->assertSee('2 de 11')
            ->assertSee('Continuar agora');

        Livewire::test('pages::interview')
            ->assertSet('phase', 'paused')
            ->call('resume')
            ->assertSet('phase', 'question')
            ->assertSet('questionId', 'products');
    }

    public function test_pause_with_every_question_answered_offers_the_summary(): void
    {
        $this->completeInterview()
            ->call('pause')
            ->assertSee('Ver resumo')
            ->assertDontSee('Continuar agora')
            ->call('resume')
            ->assertSet('phase', 'summary');
    }

    public function test_restart_clears_answers(): void
    {
        $this->answerUntil('products')->call('pause');

        Livewire::test('pages::interview')
            ->call('restart')
            ->assertSet('phase', 'intro')
            ->assertSet('answers', []);

        $this->assertFalse(app(InterviewRepository::class)->hasProgress());
    }

    public function test_summary_lists_confirmed_and_pending_items_coherent_with_answers(): void
    {
        $component = $this->completeInterview();

        $component->assertSet('phase', 'summary')
            ->assertSee('Confira o que aprendi')
            ->assertSee('Sobre o seu trabalho')
            ->assertSee('Regras comerciais')
            ->assertSee('Como atender')
            ->assertSee('Maycon Climatização · Técnico de ar-condicionado')
            ->assertSee('Origem: Cadastro')
            ->assertSee('Pix, dinheiro e cartão (até 3x no cartão).')
            ->assertSee('Atendimento de emergência')
            ->assertSee('Falta responder')
            ->assertSee('11 confirmadas')
            ->assertSee('1 pendente')
            ->assertSee('O que ficou pendente não será inventado');
    }

    public function test_pending_item_can_be_answered_from_summary(): void
    {
        $component = $this->completeInterview();

        $component->call('answerNow', 'emergency')
            ->assertSet('phase', 'question')
            ->assertSee('E emergência fora desse horário, você atende?')
            ->call('start', 'text')
            ->set('typedAnswer', 'Atendo emergência só para clientes antigos, com taxa extra.')
            ->call('submitTyped')
            ->call('confirmUnderstanding')
            ->assertSet('phase', 'summary')
            ->assertSee('12 confirmadas')
            ->assertDontSee('Falta responder');
    }

    public function test_answer_now_ignores_unknown_question(): void
    {
        $this->completeInterview()
            ->call('answerNow', 'inexistente')
            ->assertSet('phase', 'summary');
    }

    public function test_confirming_profile_saves_knowledge_progress(): void
    {
        $component = $this->completeInterview();

        $component->call('confirmProfile')
            ->assertSet('phase', 'done')
            ->assertSee('Perfil salvo!')
            ->assertSee('Ficou 1 informação pendente')
            ->assertSee('92%')
            ->assertSee(route('inicio'), false);

        $profile = app(BusinessRepository::class)->profile();
        $this->assertSame(92, $profile['knowledge_progress']);
        $this->assertSame('Instalação, limpeza e manutenção preventiva de ar-condicionado split.', $profile['services_summary']);

        Livewire::test('pages::interview')
            ->assertSet('phase', 'done')
            ->call('reviewAnswers')
            ->assertSet('phase', 'summary');
    }

    public function test_skipped_question_is_pending(): void
    {
        Livewire::test('pages::interview')
            ->call('start')
            ->call('skip')
            ->assertSet('phase', 'answer')
            ->assertSee('Pulei esta pergunta')
            ->assertSee('Responder agora')
            ->call('answerAgain')
            ->assertSet('phase', 'question')
            ->assertSet('questionId', 'services');
    }

    public function test_questions_adapt_to_the_registered_activity(): void
    {
        app(BusinessRepository::class)->update(['activity' => 'Eletricista', 'region' => 'Centro de Sorocaba', 'city' => 'Sorocaba - SP']);

        $script = app(InterviewScript::class);
        $questions = $script->questions();

        $this->assertSame('Trabalho como eletricista e atendo casas e pequenos comércios.', $questions['services']['sample']);
        $this->assertStringContainsString('Centro de Sorocaba', $questions['region']['question']);
        $this->assertStringContainsString('Em Sorocaba não cobro', $questions['region']['sample']);
        $this->assertStringNotContainsString('Na instalação', $questions['pricing']['question']);
    }

    /**
     * Responde por voz (fala simulada) todas as perguntas até chegar à informada.
     */
    private function answerUntil(string $questionId): Testable
    {
        $component = Livewire::test('pages::interview')->call('start');

        while ($component->get('questionId') !== $questionId) {
            $component->call('stopRecording')
                ->call('transcribe')
                ->call('submitTranscript')
                ->call('confirmUnderstanding');
        }

        return $component;
    }

    /**
     * Responde todo o roteiro com as falas simuladas e chega ao resumo.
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
