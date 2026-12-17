<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsAppAccount;
use App\Support\Dashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class LiveHomeDashboardTest extends TestCase
{
    use RefreshDatabase;

    private WhatsAppAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        // Meio do dia: mensagens de "5 minutos atrás" continuam sendo de hoje (perto da meia-noite seriam de ontem).
        $this->travelTo(Carbon::create(2026, 12, 16, 14, 0));
        config(['services.whatsapp.live_mode' => true]);
        $this->account = WhatsAppAccount::factory()->create();
        $this->signIn($this->account->organization);
    }

    public function test_home_summarizes_the_real_conversations_instead_of_the_demo(): void
    {
        $this->conversationWith('Joana', 'Vocês atendem no Cambuí?', ['unread_count' => 2]);
        $this->conversationWith('Pedro', 'Tem garantia do serviço?', ['needs_human' => true], ['name' => 'Pedro Alves']);
        $this->conversationWith('Ana', 'Qual o valor da limpeza?', ['suggestion_body' => 'A limpeza custa R$ 180,00.', 'suggestion_reason' => 'Preço do catálogo'], ['name' => 'Ana Lima']);

        $this->get(route('inicio'))
            ->assertOk()
            ->assertSee('Conversas hoje')
            ->assertSee('+1 nova')
            ->assertSee('Novo contato: Joana')
            ->assertSee('Pedro Alves precisa de você')
            ->assertSee('1 sugestão de resposta')
            ->assertSee('Ana Lima')
            ->assertDontSee('Carlos Souza')
            ->assertDontSee('Patrícia Rocha');

        $stats = collect(app(Dashboard::class)->stats())->keyBy('key');
        $this->assertSame('3', $stats['conversas']['value']);
    }

    public function test_conversations_of_other_organizations_do_not_count(): void
    {
        $other = Conversation::factory()->create(['unread_count' => 1]);
        Message::factory()->for($other)->create(['body' => 'Mensagem de outra empresa']);

        $this->assertTrue(app(Dashboard::class)->isEmpty());
        $this->get(route('inicio'))->assertOk()->assertSee('Seu negócio está começando por aqui');
    }

    public function test_dismissed_items_are_saved_on_the_organization(): void
    {
        $conversation = $this->conversationWith('Joana', 'Oi');
        $key = 'contato-'.$conversation->id;

        Livewire::test('pages::home')
            ->call('dismiss', $key)
            ->assertDontSee('Novo contato: Joana');

        $this->assertSame([$key], $this->account->organization->fresh()->dismissed_alerts);

        $this->app->forgetScopedInstances();
        $this->assertSame([], app(Dashboard::class)->attentionItems());

        Livewire::test('pages::home')
            ->call('restoreDismissed')
            ->assertSee('Novo contato: Joana');

        $this->assertNull($this->account->organization->fresh()->dismissed_alerts);
    }

    /**
     * @param  array<string, mixed>  $conversationAttributes
     * @param  array<string, mixed>  $contactAttributes
     */
    private function conversationWith(string $profileName, string $body, array $conversationAttributes = [], array $contactAttributes = []): Conversation
    {
        $contact = Contact::factory()->create([
            'organization_id' => $this->account->organization_id,
            'profile_name' => $profileName,
            ...$contactAttributes,
        ]);

        $conversation = Conversation::factory()->for($this->account, 'whatsappAccount')->for($contact)->create([
            'organization_id' => $this->account->organization_id,
            ...$conversationAttributes,
        ]);

        Message::factory()->for($conversation)->create(['body' => $body, 'sent_at' => now()->subMinutes(5)]);

        return $conversation;
    }
}
