<?php

namespace Tests\Feature;

use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Models\Conversation;
use App\Support\WhatsApp\MessageSender;
use App\Support\WhatsApp\ServiceWindowClosed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppSendingTest extends TestCase
{
    use RefreshDatabase;

    public function test_text_is_sent_with_the_token_and_number_of_the_conversation_account(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.OUT1']]])]);
        $conversation = Conversation::factory()->create();
        $account = $conversation->whatsappAccount;

        $message = app(MessageSender::class)->sendText($conversation, 'Olá! A limpeza custa R$ 180,00.');

        $this->assertSame(MessageDirection::Outbound, $message->direction);
        $this->assertSame(MessageStatus::Sent, $message->status);
        $this->assertSame('wamid.OUT1', $message->wa_message_id);

        Http::assertSent(fn (Request $request): bool => $request->url() === "https://graph.facebook.com/v23.0/{$account->phone_number_id}/messages"
            && $request->hasHeader('Authorization', 'Bearer '.$account->access_token)
            && $request['to'] === $conversation->contact->wa_id
            && $request['text']['body'] === 'Olá! A limpeza custa R$ 180,00.');
    }

    public function test_free_text_is_refused_when_the_service_window_is_closed(): void
    {
        Http::preventStrayRequests();
        $conversation = Conversation::factory()->withClosedWindow()->create();

        $this->expectException(ServiceWindowClosed::class);

        try {
            app(MessageSender::class)->sendText($conversation, 'Oi');
        } finally {
            $this->assertDatabaseCount('messages', 0);
        }
    }

    public function test_api_errors_mark_the_message_as_failed_without_exposing_the_token(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response([
            'error' => ['message' => '(#131030) Recipient phone number not in allowed list', 'code' => 131030],
        ], 400)]);
        $conversation = Conversation::factory()->create();

        $message = app(MessageSender::class)->sendText($conversation, 'Oi');

        $this->assertSame(MessageStatus::Failed, $message->status);
        $this->assertNull($message->wa_message_id);
        $this->assertSame(131030, $message->error['details']['code']);
        $this->assertStringNotContainsString($conversation->whatsappAccount->access_token, json_encode($message->error));
    }

    public function test_send_command_replies_to_the_contact_conversation(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.OUT1']]])]);
        $conversation = Conversation::factory()->create();

        $this->artisan('whatsapp:send', ['to' => '+'.$conversation->contact->wa_id, 'message' => 'Oi!'])
            ->expectsOutputToContain('wamid.OUT1')
            ->assertSuccessful();
    }

    public function test_send_command_explains_when_the_window_is_closed(): void
    {
        Http::preventStrayRequests();
        $conversation = Conversation::factory()->withClosedWindow()->create();

        $this->artisan('whatsapp:send', ['to' => $conversation->contact->wa_id, 'message' => 'Oi!'])
            ->expectsOutputToContain('janela de 24 horas')
            ->assertFailed();
    }

    public function test_access_token_is_encrypted_at_rest_and_hidden_from_serialization(): void
    {
        $account = Conversation::factory()->create()->whatsappAccount;

        $stored = $account->getConnection()->table('whatsapp_accounts')->value('access_token');

        $this->assertNotSame($account->access_token, $stored);
        $this->assertArrayNotHasKey('access_token', $account->toArray());
    }
}
