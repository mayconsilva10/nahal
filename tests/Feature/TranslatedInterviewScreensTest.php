<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Support\Demo\InterviewScript;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Entrevista e "Ensine seu assistente" em espanhol: telas sem português e perguntas no idioma do assistente.
 */
class TranslatedInterviewScreensTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config(['services.whatsapp.live_mode' => true]);
        $this->organization = Organization::factory()->inCountry('MX')->create(['activity' => 'Electricista']);
        $this->signIn(User::factory()->for($this->organization)->create(['locale' => 'es']));
    }

    public function test_interview_introduction_in_spanish_has_no_portuguese_text(): void
    {
        $response = $this->get(route('entrevista'), ['Accept-Language' => 'pt-BR'])->assertOk();

        $response->assertSee('¿Conocemos tu negocio?')
            ->assertSee('Voy a conocer un poco tu negocio')
            ->assertSee('Toca para empezar')
            ->assertSee('Son 11 preguntas, unos 5 minutos.');
        $this->assertNoPortuguese($response);
    }

    public function test_knowledge_screen_in_spanish_has_no_portuguese_text(): void
    {
        $response = $this->get(route('conhecimento'), ['Accept-Language' => 'pt-BR'])->assertOk();

        $response->assertSee('Enseña a tu asistente')
            ->assertSee('Tu asistente todavía no conoce tu negocio')
            ->assertSee('Falta enseñarme (11)')
            ->assertSee('¿Qué servicio haces?')
            ->assertSee('Reglas de la casa');
        $this->assertNoPortuguese($response);
    }

    public function test_default_questions_follow_the_spanish_assistant(): void
    {
        app()->setLocale('es');

        $questions = app(InterviewScript::class)->questions();

        $this->assertCount(InterviewScript::BUSINESS_QUESTION_COUNT + 1, $questions);
        $this->assertSame('¿Qué servicio haces?', $questions['services']['question']);
        $this->assertSame('¿Qué formas de pago aceptas?', $questions['payment']['question']);
        $this->assertSame('Reglas de la casa', $questions[InterviewScript::ONBOARDING]['topic']);
        $this->assertSame('Trabajo como electricista y atiendo casas y pequeños comercios.', $questions['services']['sample']);
    }

    public function test_questions_use_the_assistant_language_even_when_the_screen_is_in_portuguese(): void
    {
        auth()->user()->update(['locale' => 'pt_BR']);
        app()->setLocale('pt_BR');

        Livewire::test('pages::interview')
            ->call('start')
            ->assertSee('Pergunta 1 de 11')
            ->assertSee('¿Qué servicio haces?')
            ->assertDontSee('Qual serviço você faz?');
    }

    public function test_portuguese_assistant_keeps_portuguese_questions_on_a_spanish_screen(): void
    {
        $this->organization->update(['assistant_locale' => 'pt_BR']);
        app()->setLocale('es');

        Livewire::test('pages::interview')
            ->call('start')
            ->assertSee('Pregunta 1 de 11')
            ->assertSee('Qual serviço você faz?');
    }

    public function test_whole_interview_in_spanish_has_no_portuguese_text(): void
    {
        app()->setLocale('es');

        $interview = Livewire::test('pages::interview')
            ->call('start')
            ->call('startRecording')
            ->call('stopRecording')
            ->call('transcribe')
            ->assertSee('Revisa lo que entendí')
            ->assertSet('transcript', 'Trabajo como electricista y atiendo casas y pequeños comercios.')
            ->call('submitTranscript')
            ->assertSee('Lo que entendí')
            ->assertSee('Electricista para casas y pequeños comercios.')
            ->assertSee('¡Excelente! Voy a usar esto para responder cuando pregunten qué haces.');
        $this->assertNoPortuguese($interview->html());

        $interview->call('confirmUnderstanding');

        while ($interview->get('phase') === 'question') {
            $interview->call('skip')->assertSee('Dejo esta pregunta como pendiente')->call('confirmUnderstanding');
        }

        $interview->assertSet('phase', 'summary')
            ->assertSee('Revisa lo que aprendí')
            ->assertSee('Sobre tu trabajo')
            ->assertSee('Nombre y actividad')
            ->assertSee('Pregunta saltada');
        $this->assertNoPortuguese($interview->html());

        $interview->call('confirmProfile')
            ->assertSee('¡Perfil guardado!')
            ->assertSee('Nunca inventes precios, horarios ni condiciones que no se hayan confirmado.');
        $this->assertNoPortuguese($interview->html());
    }

    public function test_unsure_spanish_answer_stays_pending(): void
    {
        app()->setLocale('es');

        Livewire::test('pages::interview')
            ->call('start', 'text')
            ->set('typedAnswer', 'Todavía no sé, tengo que pensarlo.')
            ->call('submitTyped')
            ->assertSee('No hay problema. Lo dejo como pendiente');
    }

    public function test_knowledge_test_chat_answers_in_spanish(): void
    {
        app()->setLocale('es');

        $knowledge = Livewire::test('pages::knowledge')
            ->call('openTest')
            ->assertSee('Probar cómo responde')
            ->assertSee('¿Cuánto cuesta?')
            ->set('testMessage', '¿Cuánto cuesta?')
            ->call('sendTest')
            ->assertSee('Lo confirmo con')
            ->assertSee('Todavía no me enseñaste sobre “Precio”.');
        $this->assertNoPortuguese($knowledge->html());
    }

    public function test_teaching_a_topic_in_spanish(): void
    {
        app()->setLocale('es');

        $knowledge = Livewire::test('pages::knowledge')
            ->call('answer', 'payment')
            ->assertSee('¿Qué formas de pago aceptas?')
            ->call('useTyping')
            ->set('text', 'Efectivo y tarjeta.')
            ->call('learn')
            ->assertSee('¡Entendido! Desde ahora voy a responder así.')
            ->call('save')
            ->assertSee('¡Listo, aprendí! Lo guardé en “Pago”.')
            ->assertSee('Lo que ya sé (1)');
        $this->assertNoPortuguese($knowledge->html());
    }
}
