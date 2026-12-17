<?php

namespace Tests\Feature;

use App\Enums\UsageEventType;
use App\Models\Organization;
use App\Models\UsageEvent;
use App\Support\Ai\AiContext;
use App\Support\Ai\AiProvider;
use App\Support\Ai\AiRequestFailed;
use App\Support\Triage\TriageCard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiLanguageTest extends TestCase
{
    use RefreshDatabase;

    private const GEMINI_URL = 'generativelanguage.googleapis.com/*';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.ai.provider' => 'gemini',
            'services.gemini.key' => 'chave-de-teste',
            'services.gemini.model' => 'gemini-teste',
        ]);
    }

    public function test_brazilian_organization_gets_answers_in_brazilian_portuguese(): void
    {
        $organization = Organization::factory()->inCountry('BR')->create();
        $this->signIn($organization);
        Http::fake([self::GEMINI_URL => $this->geminiJson(['reply' => 'Olá'])]);

        app(AiProvider::class)->generateJson('Responda ao cliente.', 'Quanto custa?', $this->schema());

        Http::assertSent(fn (Request $request): bool => str_contains($this->systemInstruction($request), 'português do Brasil')
            && str_contains($this->systemInstruction($request), 'O negócio fica em Brasil')
            && str_starts_with($this->systemInstruction($request), 'Responda ao cliente.'));
    }

    public function test_spanish_speaking_organization_gets_answers_in_neutral_spanish(): void
    {
        $organization = Organization::factory()->inCountry('MX')->create();
        $this->signIn($organization);
        Http::fake([self::GEMINI_URL => $this->geminiJson(['reply' => 'Hola'])]);

        app(AiProvider::class)->generateJson('Responda ao cliente.', '¿Cuánto cuesta?', $this->schema());

        Http::assertSent(fn (Request $request): bool => str_contains($this->systemInstruction($request), 'espanhol neutro')
            && str_contains($this->systemInstruction($request), 'O negócio fica em México')
            && ! str_contains($this->systemInstruction($request), 'português do Brasil'));
    }

    public function test_audio_transcription_expects_the_language_of_the_organization(): void
    {
        $organization = Organization::factory()->inCountry('CO')->create();
        $this->signIn($organization);
        Http::fake([self::GEMINI_URL => $this->geminiText('Instalo aires acondicionados.')]);

        $text = app(AiProvider::class)->transcribe('audio-binario', 'audio/ogg');

        $this->assertSame('Instalo aires acondicionados.', $text);
        Http::assertSent(fn (Request $request): bool => str_contains($request['contents'][0]['parts'][0]['text'], 'A língua esperada é espanhol neutro'));
    }

    public function test_each_ai_call_is_recorded_for_the_organization_that_made_it(): void
    {
        $organization = Organization::factory()->create();
        $other = Organization::factory()->create();
        $this->signIn($organization);
        Http::fake([self::GEMINI_URL => $this->geminiJson(['reply' => 'Olá'], tokens: 812)]);

        app(AiProvider::class)->generateJson('Responda.', 'Oi', $this->schema());

        $event = UsageEvent::sole();
        $this->assertTrue($event->organization->is($organization));
        $this->assertSame(UsageEventType::AiCall, $event->type);
        $this->assertSame(1, $event->units);
        $this->assertSame(812, $event->tokens);
        $this->assertSame(0, UsageEvent::where('organization_id', $other->id)->count());
    }

    public function test_work_done_outside_the_screens_uses_the_language_and_bill_of_the_given_organization(): void
    {
        $brazilian = Organization::factory()->inCountry('BR')->create();
        $spanish = Organization::factory()->inCountry('ES')->create();
        $this->signIn($brazilian);
        Http::fake([self::GEMINI_URL => $this->geminiJson(['reply' => 'Hola'])]);

        app(AiContext::class)->for($spanish, fn (): array => app(AiProvider::class)->generateJson('Responda.', 'Hola', $this->schema()));

        Http::assertSent(fn (Request $request): bool => str_contains($this->systemInstruction($request), 'espanhol neutro')
            && str_contains($this->systemInstruction($request), 'Espanha'));
        $this->assertSame($spanish->id, UsageEvent::sole()->organization_id);
    }

    public function test_failed_ai_call_is_not_recorded_as_usage(): void
    {
        $this->signIn(Organization::factory()->create());
        Http::fake([self::GEMINI_URL => Http::response(['error' => ['message' => 'API key not valid']], 401)]);

        try {
            app(AiProvider::class)->generateJson('Responda.', 'Oi', $this->schema());
            $this->fail('A chamada deveria falhar.');
        } catch (AiRequestFailed) {
            $this->assertSame(0, UsageEvent::count());
        }
    }

    public function test_polite_decline_to_the_customer_uses_the_assistant_language(): void
    {
        $organization = Organization::factory()->inCountry('MX')->create();
        $this->signIn($organization);
        app()->setLocale('pt_BR');

        $this->assertStringStartsWith('¡Hola, Ana!', TriageCard::declineMessage('Ana Paula'));
    }

    /**
     * @return array<string, mixed>
     */
    private function schema(): array
    {
        return ['type' => 'object', 'properties' => ['reply' => ['type' => 'string']], 'required' => ['reply']];
    }

    private function systemInstruction(Request $request): string
    {
        return (string) data_get($request->data(), 'system_instruction.parts.0.text');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function geminiJson(array $data, int $tokens = 300): mixed
    {
        return $this->geminiText(json_encode($data), $tokens);
    }

    private function geminiText(string $text, int $tokens = 300): mixed
    {
        return Http::response([
            'candidates' => [[
                'content' => ['role' => 'model', 'parts' => [['text' => $text]]],
                'finishReason' => 'STOP',
            ]],
            'usageMetadata' => ['totalTokenCount' => $tokens],
        ]);
    }
}
