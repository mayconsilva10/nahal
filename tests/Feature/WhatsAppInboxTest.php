<?php

namespace Tests\Feature;

use App\Enums\MessageStatus;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\WhatsAppAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsAppInboxTest extends TestCase
{
    use RefreshDatabase;

    private WhatsAppAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.whatsapp.live_mode' => true]);
        $this->account = WhatsAppAccount::factory()->create(['display_phone_number' => '+1 555-639-8071']);
        $this->signIn($this->account->organization);
    }

    public function test_inbox_lists_real_conversations_instead_of_the_demo(): void
    {
        $conversation = $this->conversationWith('Joana', 'Quanto custa a limpeza?');

        $this->get(route('mensagens.index'))
            ->assertOk()
            ->assertSee('WhatsApp conectado · +1 555-639-8071')
            ->assertSee('Joana')
            ->assertSee('Quanto custa a limpeza?')
            ->assertSee('Novo contato')
            ->assertSee(route('mensagens.show', $conversation), false)
            ->assertDontSee('Carlos Souza');
    }

    public function test_conversations_of_other_organizations_are_not_shown(): void
    {
        $other = Conversation::factory()->create();
        Message::factory()->for($other)->create(['body' => 'Mensagem de outra empresa']);

        $this->get(route('mensagens.index'))
            ->assertSee('Nenhuma conversa ainda')
            ->assertDontSee('Mensagem de outra empresa');

        $this->get(route('mensagens.show', $other))->assertNotFound();
    }

    public function test_opening_a_conversation_marks_it_as_read_and_formats_the_phone(): void
    {
        $conversation = $this->conversationWith('Joana', 'Oi', ['wa_id' => '5518997134115']);
        $conversation->update(['unread_count' => 2]);

        Livewire::test('pages::messages', ['conversation' => $conversation->id])
            ->assertSee('(18) 99713-4115')
            ->assertSee('Oi');

        $this->assertSame(0, $conversation->fresh()->unread_count);
    }

    public function test_reply_is_sent_through_the_cloud_api(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.OUT1']]])]);
        $conversation = $this->conversationWith('Joana', 'Oi');

        Livewire::test('pages::messages', ['conversation' => $conversation->id])
            ->set('draft', 'Olá, Joana! A limpeza custa R$ 180,00.')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSet('notice', null)
            ->assertSee('Olá, Joana! A limpeza custa R$ 180,00.');

        $message = $conversation->messages()->latest('id')->first();
        $this->assertSame(MessageStatus::Sent, $message->status);
        $this->assertSame('wamid.OUT1', $message->wa_message_id);
    }

    public function test_failed_reply_can_be_retried(): void
    {
        Http::fakeSequence('graph.facebook.com/*')
            ->push(['error' => ['message' => 'Recipient phone number not in allowed list', 'code' => 131030]], 400)
            ->push(['messages' => [['id' => 'wamid.OUT2']]]);
        $conversation = $this->conversationWith('Joana', 'Oi');

        $component = Livewire::test('pages::messages', ['conversation' => $conversation->id])
            ->set('draft', 'Olá!')
            ->call('send')
            ->assertSee('Não foi possível enviar pelo WhatsApp')
            ->assertSee('Tentar de novo');

        $component->call('retry', 1)->assertSet('notice', null);

        $message = $conversation->messages()->latest('id')->first();
        $this->assertSame(MessageStatus::Sent, $message->status);
        $this->assertSame('wamid.OUT2', $message->wa_message_id);
        $this->assertSame(2, $conversation->messages()->count());
    }

    public function test_closed_service_window_replaces_the_composer(): void
    {
        Http::preventStrayRequests();
        $conversation = $this->conversationWith('Joana', 'Oi', closedWindow: true);

        Livewire::test('pages::messages', ['conversation' => $conversation->id])
            ->assertSee('A janela de 24 horas fechou')
            ->assertDontSee('Escreva uma mensagem')
            ->set('draft', 'Oi?')
            ->call('send')
            ->assertSet('notice', 'Não foi possível enviar: a janela de 24 horas desta conversa fechou.');

        $this->assertSame(1, $conversation->messages()->count());
    }

    public function test_warns_when_the_service_window_is_about_to_close(): void
    {
        $conversation = $this->conversationWith('Joana', 'Oi');
        $conversation->update(['last_inbound_at' => now()->subHours(22)]);

        Livewire::test('pages::messages', ['conversation' => $conversation->id])
            ->assertSee('depois disso, a janela de 24 horas do WhatsApp fecha');
    }

    public function test_confirming_a_new_contact_saves_the_profile_name(): void
    {
        $conversation = $this->conversationWith('Joana', 'Oi');

        Livewire::test('pages::messages', ['conversation' => $conversation->id])
            ->call('confirmContact')
            ->assertDontSee('Salvar como cliente');

        $this->assertSame('Joana', $conversation->contact->fresh()->name);
    }

    public function test_polling_brings_new_messages(): void
    {
        $conversation = $this->conversationWith('Joana', 'Oi');
        $component = Livewire::test('pages::messages', ['conversation' => $conversation->id]);

        Message::factory()->for($conversation)->create(['body' => 'Ainda está aí?', 'sent_at' => now()]);

        $component->call('refreshInbox')->assertSee('Ainda está aí?');
    }

    /**
     * @param  array<string, mixed>  $contactAttributes
     */
    private function conversationWith(string $profileName, string $body, array $contactAttributes = [], bool $closedWindow = false): Conversation
    {
        $contact = Contact::factory()->create([
            'organization_id' => $this->account->organization_id,
            'profile_name' => $profileName,
            ...$contactAttributes,
        ]);

        $factory = Conversation::factory()->for($this->account, 'whatsappAccount')->for($contact);
        $conversation = ($closedWindow ? $factory->withClosedWindow() : $factory)->create(['organization_id' => $this->account->organization_id]);

        Message::factory()->for($conversation)->create([
            'body' => $body,
            'sent_at' => $closedWindow ? now()->subDays(2) : now()->subMinutes(5),
        ]);

        return $conversation;
    }
}
