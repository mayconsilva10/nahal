<?php

namespace Tests\Feature;

use App\Enums\PlanPauseReason;
use App\Enums\PlanStatus;
use App\Jobs\SuggestConversationReply;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Organization;
use App\Models\WhatsAppAccount;
use App\Support\Ai\ConversationAssistant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PlanPauseTest extends TestCase
{
    use RefreshDatabase;

    private const STRIPE_SECRET = 'whsec_test_secret';

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-01 09:00:00');
        config([
            'cashier.webhook.secret' => self::STRIPE_SECRET,
            'services.gemini.key' => 'test-key',
            'services.whatsapp.live_mode' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_end_of_the_trial_pauses_the_assistant_without_deleting_anything(): void
    {
        $ended = Organization::factory()->create();
        $conversation = $this->conversationOf($ended);
        Message::factory()->for($conversation)->count(3)->create();
        Carbon::setTestNow('2026-12-10 09:00:00');
        $running = Organization::factory()->create();
        $paying = Organization::factory()->active()->create();

        Carbon::setTestNow('2026-12-15 09:00:01');
        $this->assertTrue($ended->fresh()->isAssistantPaused(), 'O assistente para na hora, antes do comando agendado.');
        $this->assertSame(PlanPauseReason::TrialEnded, $ended->fresh()->planPauseReason());

        $this->artisan('billing:pause-ended-trials')->assertSuccessful();

        $ended->refresh();
        $this->assertSame(PlanStatus::Paused, $ended->plan_status);
        $this->assertSame(PlanPauseReason::TrialEnded, $ended->plan_pause_reason);
        $this->assertTrue($ended->plan_paused_at->equalTo(now()));
        $this->assertSame(PlanStatus::Trial, $running->fresh()->plan_status);
        $this->assertFalse($running->fresh()->isAssistantPaused());
        $this->assertSame(PlanStatus::Active, $paying->fresh()->plan_status);

        $this->assertSame(1, Conversation::where('organization_id', $ended->id)->count());
        $this->assertSame(1, Contact::where('organization_id', $ended->id)->count());
        $this->assertSame(3, $conversation->messages()->count());
    }

    public function test_paused_assistant_does_not_answer_nor_suggest(): void
    {
        Http::fake();
        $organization = Organization::factory()->paused()->create(['auto_reply' => true]);
        $message = $this->clientSays($this->conversationOf($organization), 'Quanto custa a limpeza?');

        app(ConversationAssistant::class)->analyze($message);

        Http::assertNothingSent();
        $conversation = $message->conversation->fresh();
        $this->assertNull($conversation->suggestion_body);
        $this->assertSame(1, $conversation->messages()->count());
    }

    public function test_assistant_stops_as_soon_as_the_trial_ends(): void
    {
        Http::fake();
        $organization = Organization::factory()->create(['auto_reply' => true]);

        Carbon::setTestNow('2026-12-16 09:00:00');
        $message = $this->clientSays($this->conversationOf($organization), 'Oi, tudo bem?');

        app(ConversationAssistant::class)->analyze($message);

        Http::assertNothingSent();
    }

    public function test_messages_received_while_paused_are_kept(): void
    {
        Queue::fake([SuggestConversationReply::class]);
        $organization = Organization::factory()->paused()->create();
        $account = WhatsAppAccount::factory()->for($organization)->create();

        $this->postWhatsAppWebhook($account, 'wamid.PAUSED1', 'Vocês atendem sábado?');

        $message = Message::where('wa_message_id', 'wamid.PAUSED1')->sole();
        $this->assertSame('Vocês atendem sábado?', $message->body);
        $this->assertSame($organization->id, $message->conversation->organization_id);
    }

    public function test_declined_payment_pauses_only_the_organization_that_was_paying(): void
    {
        $organization = Organization::factory()->active()->create(['stripe_id' => 'cus_paying']);
        $other = Organization::factory()->active()->create(['stripe_id' => 'cus_other']);

        $this->sendStripeWebhook($this->invoiceEvent('invoice.payment_failed', 'cus_paying', 'in_failed'))->assertOk();

        $organization->refresh();
        $this->assertSame(PlanStatus::Paused, $organization->plan_status);
        $this->assertSame(PlanPauseReason::PaymentFailed, $organization->plan_pause_reason);
        $this->assertTrue($organization->isAssistantPaused());
        $this->assertSame(PlanStatus::Active, $other->fresh()->plan_status);
    }

    public function test_ended_subscription_pauses_the_assistant(): void
    {
        $organization = Organization::factory()->active()->create(['stripe_id' => 'cus_paying']);

        $this->sendStripeWebhook([
            'id' => 'evt_deleted',
            'type' => 'customer.subscription.deleted',
            'data' => ['object' => ['id' => 'sub_123', 'customer' => 'cus_paying', 'status' => 'canceled']],
        ])->assertOk();

        $organization->refresh();
        $this->assertSame(PlanStatus::Paused, $organization->plan_status);
        $this->assertSame(PlanPauseReason::SubscriptionEnded, $organization->plan_pause_reason);
    }

    public function test_approved_payment_reactivates_the_assistant_right_away(): void
    {
        $organization = Organization::factory()->paused()->create(['stripe_id' => 'cus_paused']);

        $this->sendStripeWebhook($this->invoiceEvent('invoice.payment_succeeded', 'cus_paused', 'in_paid'))->assertOk();

        $organization->refresh();
        $this->assertSame(PlanStatus::Active, $organization->plan_status);
        $this->assertNull($organization->plan_pause_reason);
        $this->assertNull($organization->plan_paused_at);
        $this->assertFalse($organization->isAssistantPaused());
        $this->assertNull($organization->planPauseReason());
    }

    private function conversationOf(Organization $organization): Conversation
    {
        $account = WhatsAppAccount::factory()->for($organization)->create();

        return Conversation::factory()->for($account, 'whatsappAccount')->create();
    }

    private function clientSays(Conversation $conversation, string $body): Message
    {
        return Message::factory()->for($conversation)->create(['body' => $body, 'sent_at' => now()->subMinute()]);
    }

    private function postWhatsAppWebhook(WhatsAppAccount $account, string $id, string $body): void
    {
        $payload = (string) json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => $account->business_account_id,
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => $account->phone_number_id],
                        'contacts' => [['wa_id' => '5511999990000', 'profile' => ['name' => 'Joana']]],
                        'messages' => [['id' => $id, 'from' => '5511999990000', 'timestamp' => (string) now()->getTimestamp(), 'type' => 'text', 'text' => ['body' => $body]]],
                    ],
                ]],
            ]],
        ]);

        $this->call('POST', route('webhooks.whatsapp.receive'), server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $payload, 'test-app-secret'),
        ], content: $payload)->assertOk();
    }

    /**
     * @return array<string, mixed>
     */
    private function invoiceEvent(string $type, string $customer, string $invoiceId): array
    {
        return [
            'id' => 'evt_'.$invoiceId,
            'type' => $type,
            'data' => ['object' => [
                'object' => 'invoice',
                'id' => $invoiceId,
                'customer' => $customer,
                'amount_paid' => 6900,
                'amount_due' => 6900,
                'currency' => 'brl',
                'billing_reason' => 'subscription_cycle',
                'created' => now()->timestamp,
                'status_transitions' => ['paid_at' => now()->timestamp],
                'lines' => ['data' => [['period' => ['start' => now()->timestamp, 'end' => now()->addMonth()->timestamp]]]],
            ]],
        ];
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function sendStripeWebhook(array $event): TestResponse
    {
        $payload = (string) json_encode($event);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, self::STRIPE_SECRET);

        return $this->call('POST', route('cashier.webhook'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        ], $payload);
    }
}
