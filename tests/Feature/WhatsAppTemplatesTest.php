<?php

namespace Tests\Feature;

use App\Enums\MessageStatus;
use App\Enums\UsageEventType;
use App\Models\Conversation;
use App\Models\Organization;
use App\Models\UsageEvent;
use App\Models\WhatsAppAccount;
use App\Support\WhatsApp\MessageSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WhatsAppTemplatesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function countries(): array
    {
        return [
            'Brasil' => ['BR', 'pt_BR', 'Olá! Aqui é da Clima Bom. Podemos continuar nossa conversa? É só responder esta mensagem.'],
            'México' => ['MX', 'es', '¡Hola! Te escribimos de Clima Bom. ¿Seguimos con nuestra conversación? Solo responde este mensaje.'],
            'Espanha' => ['ES', 'es', '¡Hola! Te escribimos de Clima Bom. ¿Seguimos con nuestra conversación? Solo responde este mensaje.'],
        ];
    }

    #[DataProvider('countries')]
    public function test_template_is_sent_in_the_language_of_the_organization_assistant(string $country, string $languageCode, string $expectedBody): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.TPL1']]])]);
        $conversation = $this->conversationOf(Organization::factory()->inCountry($country)->create(), closedWindow: true);
        $account = $conversation->whatsappAccount;

        $message = app(MessageSender::class)->sendTemplate($conversation, 'retomar_conversa', ['Clima Bom']);

        $this->assertSame(MessageStatus::Sent, $message->status);
        $this->assertSame('template', $message->type);
        $this->assertSame($expectedBody, $message->body);
        $this->assertTrue($message->sent_by_system);

        Http::assertSent(fn (Request $request): bool => $request->url() === "https://graph.facebook.com/v23.0/{$account->phone_number_id}/messages"
            && $request['type'] === 'template'
            && $request['to'] === $conversation->contact->wa_id
            && $request['template']['name'] === 'retomar_conversa'
            && $request['template']['language']['code'] === $languageCode
            && $request['template']['components'][0]['parameters'][0] === ['type' => 'text', 'text' => 'Clima Bom']);
    }

    public function test_assistant_language_wins_over_the_country(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.TPL1']]])]);
        $organization = Organization::factory()->inCountry('BR')->create(['assistant_locale' => 'es']);

        app(MessageSender::class)->sendTemplate($this->conversationOf($organization), 'retomar_conversa', ['Clima Bom']);

        Http::assertSent(fn (Request $request): bool => $request['template']['language']['code'] === 'es');
    }

    public function test_each_sent_template_is_recorded_as_usage_of_its_organization_only(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.TPL1']]])]);
        $organization = Organization::factory()->create();
        $otherOrganization = Organization::factory()->create();

        app(MessageSender::class)->sendTemplate($this->conversationOf($organization), 'retomar_conversa', ['Clima Bom']);

        $event = UsageEvent::query()->sole();
        $this->assertSame($organization->id, $event->organization_id);
        $this->assertSame(UsageEventType::WhatsAppTemplate, $event->type);
        $this->assertSame(1, $event->units);
        $this->assertSame(0, UsageEvent::query()->where('organization_id', $otherOrganization->id)->count());
    }

    public function test_failed_template_is_marked_as_failed_and_not_recorded_as_usage(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response([
            'error' => ['message' => '(#132001) Template name does not exist in the translation', 'code' => 132001],
        ], 404)]);

        $message = app(MessageSender::class)->sendTemplate($this->conversationOf(Organization::factory()->create()), 'retomar_conversa', ['Clima Bom']);

        $this->assertSame(MessageStatus::Failed, $message->status);
        $this->assertSame(132001, $message->error['details']['code']);
        $this->assertDatabaseCount('usage_events', 0);
    }

    public function test_unknown_template_is_refused_without_calling_the_api(): void
    {
        Http::preventStrayRequests();
        $conversation = $this->conversationOf(Organization::factory()->create());

        $this->expectException(InvalidArgumentException::class);

        try {
            app(MessageSender::class)->sendTemplate($conversation, 'nao_existe');
        } finally {
            $this->assertDatabaseCount('messages', 0);
        }
    }

    public function test_every_template_has_a_text_in_every_language_with_a_meta_language_code(): void
    {
        foreach (config('serviceflow.whatsapp_templates') as $name => $texts) {
            foreach (array_keys(config('serviceflow.locales')) as $locale) {
                $this->assertNotEmpty($texts[$locale] ?? null, "Template {$name} sem texto em {$locale}.");
                $this->assertNotEmpty(config("serviceflow.whatsapp_template_languages.{$locale}"), "Sem código da Meta para {$locale}.");
            }
        }
    }

    public function test_send_command_sends_a_template_with_a_closed_window(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.TPL1']]])]);
        $conversation = $this->conversationOf(Organization::factory()->inCountry('MX')->create(), closedWindow: true);

        $this->artisan('whatsapp:send', ['to' => $conversation->contact->wa_id, '--template' => 'retomar_conversa', '--param' => ['Clima Bom']])
            ->expectsOutputToContain('wamid.TPL1')
            ->assertSuccessful();

        Http::assertSent(fn (Request $request): bool => $request['template']['language']['code'] === 'es');
    }

    private function conversationOf(Organization $organization, bool $closedWindow = false): Conversation
    {
        $factory = Conversation::factory()->state([
            'whatsapp_account_id' => WhatsAppAccount::factory()->create(['organization_id' => $organization->id])->id,
        ]);

        return ($closedWindow ? $factory->withClosedWindow() : $factory)->create();
    }
}
