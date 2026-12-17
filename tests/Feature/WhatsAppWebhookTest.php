<?php

namespace Tests\Feature;

use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsAppAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WhatsAppWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_meta_verification_returns_the_challenge_with_the_right_token(): void
    {
        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=test-verify-token&hub.challenge=1158201444')
            ->assertOk()
            ->assertSeeText('1158201444');
    }

    public function test_meta_verification_is_refused_with_a_wrong_token(): void
    {
        $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=1158201444')
            ->assertForbidden();
    }

    public function test_events_without_a_valid_signature_are_refused(): void
    {
        $account = WhatsAppAccount::factory()->create();
        $body = json_encode($this->textMessagePayload($account->phone_number_id, 'wamid.A1', 'Oi'));

        $this->call('POST', '/webhooks/whatsapp', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'other-secret'),
        ], content: $body)->assertForbidden();

        $this->assertDatabaseCount('messages', 0);
    }

    public function test_incoming_text_creates_contact_conversation_and_message(): void
    {
        $account = WhatsAppAccount::factory()->create();

        $this->postSigned($this->textMessagePayload($account->phone_number_id, 'wamid.A1', 'Quanto custa a limpeza do split?'))
            ->assertOk();

        $contact = Contact::query()->sole();
        $this->assertSame($account->organization_id, $contact->organization_id);
        $this->assertSame('5511987654321', $contact->wa_id);
        $this->assertSame('Joana', $contact->profile_name);

        $conversation = Conversation::query()->sole();
        $this->assertSame($account->id, $conversation->whatsapp_account_id);
        $this->assertSame(1, $conversation->unread_count);
        $this->assertTrue($conversation->isServiceWindowOpen());

        $message = Message::query()->sole();
        $this->assertSame(MessageDirection::Inbound, $message->direction);
        $this->assertSame(MessageStatus::Received, $message->status);
        $this->assertSame('Quanto custa a limpeza do split?', $message->body);
        $this->assertSame('text', $message->type);
    }

    public function test_meta_timestamps_are_stored_in_the_app_timezone(): void
    {
        $this->freezeTime();
        $account = WhatsAppAccount::factory()->create();

        $this->postSigned($this->textMessagePayload($account->phone_number_id, 'wamid.A1', 'Oi'));

        $this->assertSame(now()->format('Y-m-d H:i:s'), Message::query()->sole()->sent_at->format('Y-m-d H:i:s'));
        $this->assertSame(now()->format('Y-m-d H:i:s'), Conversation::query()->sole()->last_inbound_at->format('Y-m-d H:i:s'));
    }

    public function test_repeated_events_are_stored_only_once(): void
    {
        $account = WhatsAppAccount::factory()->create();
        $payload = $this->textMessagePayload($account->phone_number_id, 'wamid.A1', 'Oi');

        $this->postSigned($payload)->assertOk();
        $this->postSigned($payload)->assertOk();

        $this->assertDatabaseCount('messages', 1);
        $this->assertSame(1, Conversation::query()->sole()->unread_count);
    }

    public function test_messages_from_the_same_contact_share_the_conversation(): void
    {
        $account = WhatsAppAccount::factory()->create();

        $this->postSigned($this->textMessagePayload($account->phone_number_id, 'wamid.A1', 'Oi'));
        $this->postSigned($this->textMessagePayload($account->phone_number_id, 'wamid.A2', 'Tudo bem?'));

        $this->assertDatabaseCount('conversations', 1);
        $this->assertSame(2, Conversation::query()->sole()->unread_count);
    }

    public function test_events_are_separated_by_the_phone_number_of_each_organization(): void
    {
        $first = WhatsAppAccount::factory()->create();
        $second = WhatsAppAccount::factory()->create();

        $this->postSigned($this->textMessagePayload($first->phone_number_id, 'wamid.A1', 'Oi'));
        $this->postSigned($this->textMessagePayload($second->phone_number_id, 'wamid.B1', 'Oi'));

        $this->assertSame(1, $first->organization->contacts()->count());
        $this->assertSame(1, $second->organization->contacts()->count());
        $this->assertDatabaseCount('contacts', 2);
    }

    public function test_events_for_an_unknown_number_are_ignored(): void
    {
        Log::spy();

        $this->postSigned($this->textMessagePayload('999', 'wamid.A1', 'Oi'))->assertOk();

        $this->assertDatabaseCount('messages', 0);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_button_replies_are_stored_with_readable_text(): void
    {
        $account = WhatsAppAccount::factory()->create();
        $payload = $this->textMessagePayload($account->phone_number_id, 'wamid.A1', '');
        $payload['entry'][0]['changes'][0]['value']['messages'][0] = [
            'from' => '5511987654321',
            'id' => 'wamid.A1',
            'timestamp' => (string) now()->timestamp,
            'type' => 'button',
            'button' => ['text' => 'Sim, vamos continuar', 'payload' => 'continuar'],
        ];

        $this->postSigned($payload)->assertOk();

        $this->assertSame('Sim, vamos continuar', Message::query()->sole()->body);
    }

    public function test_delivery_statuses_update_outbound_messages_without_going_back(): void
    {
        $message = Message::factory()->outbound()->create(['wa_message_id' => 'wamid.OUT']);
        $phoneNumberId = $message->conversation->whatsappAccount->phone_number_id;

        $this->postSigned($this->statusPayload($phoneNumberId, 'wamid.OUT', 'read'))->assertOk();
        $this->postSigned($this->statusPayload($phoneNumberId, 'wamid.OUT', 'delivered'))->assertOk();

        $this->assertSame(MessageStatus::Read, $message->fresh()->status);
    }

    public function test_failed_status_keeps_the_error_from_meta(): void
    {
        $message = Message::factory()->outbound()->create(['wa_message_id' => 'wamid.OUT']);
        $payload = $this->statusPayload($message->conversation->whatsappAccount->phone_number_id, 'wamid.OUT', 'failed');
        $payload['entry'][0]['changes'][0]['value']['statuses'][0]['errors'] = [['code' => 131047, 'title' => 'Re-engagement message']];

        $this->postSigned($payload)->assertOk();

        $message->refresh();
        $this->assertSame(MessageStatus::Failed, $message->status);
        $this->assertSame(131047, $message->error[0]['code']);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postSigned(array $payload): TestResponse
    {
        $body = json_encode($payload);

        return $this->call('POST', '/webhooks/whatsapp', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'test-app-secret'),
        ], content: $body);
    }

    /**
     * @param  array<string, mixed>  $value
     * @return array<string, mixed>
     */
    private function envelope(string $phoneNumberId, array $value): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => '102290129340398',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'metadata' => ['display_phone_number' => '15550783881', 'phone_number_id' => $phoneNumberId],
                        ...$value,
                    ],
                ]],
            ]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function textMessagePayload(string $phoneNumberId, string $messageId, string $body): array
    {
        return $this->envelope($phoneNumberId, [
            'contacts' => [['profile' => ['name' => 'Joana'], 'wa_id' => '5511987654321']],
            'messages' => [[
                'from' => '5511987654321',
                'id' => $messageId,
                'timestamp' => (string) now()->timestamp,
                'type' => 'text',
                'text' => ['body' => $body],
            ]],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function statusPayload(string $phoneNumberId, string $messageId, string $status): array
    {
        return $this->envelope($phoneNumberId, [
            'statuses' => [[
                'id' => $messageId,
                'status' => $status,
                'timestamp' => (string) now()->timestamp,
                'recipient_id' => '5511987654321',
            ]],
        ]);
    }
}
