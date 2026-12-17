<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Organization;
use App\Models\Quote;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Support\Billing\SubscriptionCheckout;
use App\Support\Privacy\OrganizationDeletion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mockery\MockInterface;
use Stripe\ApiRequestor;
use Stripe\Exception\ApiConnectionException;
use Stripe\HttpClient\ClientInterface;
use Tests\TestCase;

/**
 * "Apagar minha conta" (Etapa 21b): cancela o plano no Stripe (simulado), apaga só a própria organização e audita.
 */
class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_shows_the_delete_button_and_a_clear_confirmation(): void
    {
        $this->signIn(Organization::factory()->create());

        $this->get(route('mais.configuracoes'))
            ->assertOk()
            ->assertSee('data-privacy-action="delete"', false)
            ->assertSee('Apagar minha conta')
            ->assertSee('Apagar sua conta para sempre?')
            ->assertSee('Sim, apagar tudo');
    }

    public function test_delete_button_is_translated_to_spanish(): void
    {
        $user = $this->signIn(Organization::factory()->create());
        $user->update(['locale' => 'es']);

        $this->get(route('mais.configuracoes'))
            ->assertOk()
            ->assertSee('Eliminar mi cuenta')
            ->assertSee('Sí, eliminar todo');
    }

    public function test_deleting_removes_only_the_own_organization_and_signs_out(): void
    {
        Storage::fake('local');

        $organization = Organization::factory()->create();
        $account = WhatsAppAccount::factory()->create(['organization_id' => $organization->id]);
        $conversation = Conversation::factory()->create(['whatsapp_account_id' => $account->id]);
        Message::factory()->create(['conversation_id' => $conversation->id]);
        Contact::factory()->create(['organization_id' => $organization->id]);
        Quote::factory()->create(['organization_id' => $organization->id]);
        Storage::disk('local')->put('whatsapp-media/'.$conversation->id.'/foto.jpg', 'foto');

        $other = Organization::factory()->create();
        $otherUser = User::factory()->for($other)->create();
        $otherAccount = WhatsAppAccount::factory()->create(['organization_id' => $other->id]);
        $otherConversation = Conversation::factory()->create(['whatsapp_account_id' => $otherAccount->id]);
        Contact::factory()->create(['organization_id' => $other->id]);
        Storage::disk('local')->put('whatsapp-media/'.$otherConversation->id.'/foto.jpg', 'foto');

        $user = $this->signIn(User::factory()->for($organization)->create());
        $this->mockStripeCancellation();

        Livewire::test('pages::more.settings')
            ->call('deleteAccount')
            ->assertRedirect(route('entrar'));

        $this->assertGuest();
        $this->assertModelMissing($organization);
        $this->assertModelMissing($user);
        $this->assertDatabaseMissing('contacts', ['organization_id' => $organization->id]);
        $this->assertDatabaseMissing('conversations', ['id' => $conversation->id]);
        $this->assertDatabaseMissing('quotes', ['organization_id' => $organization->id]);
        Storage::disk('local')->assertMissing('whatsapp-media/'.$conversation->id.'/foto.jpg');

        $this->assertModelExists($other);
        $this->assertModelExists($otherUser);
        $this->assertModelExists($otherConversation);
        $this->assertDatabaseHas('contacts', ['organization_id' => $other->id]);
        Storage::disk('local')->assertExists('whatsapp-media/'.$otherConversation->id.'/foto.jpg');
    }

    public function test_active_subscription_is_cancelled_in_stripe_before_deleting(): void
    {
        $organization = Organization::factory()->create(['stripe_id' => 'cus_test_1']);
        $this->subscribe($organization, ['stripe_id' => 'sub_ativa']);
        $this->subscribe($organization, ['stripe_id' => 'sub_antiga', 'stripe_status' => 'canceled', 'ends_at' => now()->subMonth()]);
        $this->signIn($organization);

        config(['cashier.secret' => 'sk_test_fake']);
        $stripeRequests = new \ArrayObject;
        ApiRequestor::setHttpClient(new class($stripeRequests) implements ClientInterface
        {
            public function __construct(private \ArrayObject $requests) {}

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $this->requests->append($method.' '.parse_url($absUrl, PHP_URL_PATH));

                return [json_encode(['id' => 'sub_ativa', 'object' => 'subscription', 'status' => 'canceled']), 200, ['request-id' => 'req_test']];
            }
        });

        Livewire::test('pages::more.settings')->call('deleteAccount');

        $this->assertSame(['delete /v1/subscriptions/sub_ativa'], $stripeRequests->getArrayCopy());
        $this->assertModelMissing($organization);
        $this->assertDatabaseCount('subscriptions', 0);

        $log = AuditLog::query()->where('action', 'privacy.account_deleted')->sole();
        $this->assertSame($organization->id, $log->target_id);
        $this->assertSame(1, $log->data['subscriptions_cancelled']);
        $this->assertSame('cus_test_1', $log->data['stripe_id']);
        $this->assertSame(1, $log->data['users_deleted']);
        $this->assertSame($organization->name, $log->data['organization_name']);
        $this->assertNotEmpty($log->data['requested_by']);
    }

    public function test_nothing_is_deleted_when_stripe_fails(): void
    {
        $organization = Organization::factory()->create(['stripe_id' => 'cus_test_2']);
        $this->subscribe($organization);
        $user = $this->signIn($organization);

        $this->partialMock(OrganizationDeletion::class, function (MockInterface $mock): void {
            $mock->shouldReceive('cancelSubscriptions')->once()->andThrow(new ApiConnectionException('Stripe fora do ar'));
        });

        Livewire::test('pages::more.settings')
            ->call('deleteAccount')
            ->assertRedirect(route('mais.configuracoes'));

        $this->assertAuthenticatedAs($user);
        $this->assertModelExists($organization);
        $this->assertDatabaseCount('subscriptions', 1);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'privacy.account_deleted']);
    }

    public function test_demo_user_without_organization_cannot_delete_anything(): void
    {
        $other = Organization::factory()->create();
        $this->signIn(User::factory()->create(['organization_id' => null]));

        Livewire::test('pages::more.settings')
            ->assertDontSee('data-privacy-action="delete"', false)
            ->call('deleteAccount');

        $this->assertModelExists($other);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);

        parent::tearDown();
    }

    private function mockStripeCancellation(): void
    {
        $this->partialMock(OrganizationDeletion::class, function (MockInterface $mock): void {
            $mock->shouldReceive('cancelSubscriptions')->once()->andReturn(0);
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function subscribe(Organization $organization, array $attributes = []): void
    {
        $organization->subscriptions()->create([
            'type' => SubscriptionCheckout::SUBSCRIPTION,
            'stripe_id' => 'sub_test_'.$organization->id,
            'stripe_status' => 'active',
            'stripe_price' => 'price_test',
            'quantity' => 1,
            ...$attributes,
        ]);
    }
}
