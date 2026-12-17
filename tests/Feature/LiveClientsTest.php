<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Organization;
use App\Models\Quote;
use App\Models\WhatsAppAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LiveClientsTest extends TestCase
{
    use RefreshDatabase;

    private WhatsAppAccount $account;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.whatsapp.live_mode' => true]);
        $this->account = WhatsAppAccount::factory()->create();
        $this->organization = $this->account->organization;
        $this->signIn($this->organization);
    }

    public function test_list_shows_only_saved_contacts_of_the_organization(): void
    {
        Contact::factory()->for($this->organization)->create(['name' => 'Bruna Prado', 'wa_id' => '5518997134115', 'interest' => 'Limpeza de split', 'status' => 'Em negociação']);
        Contact::factory()->for($this->organization)->create(['name' => null, 'profile_name' => 'Só mandou oi']);
        Contact::factory()->create(['name' => 'Cliente de outra empresa']);

        $this->get(route('clientes.index'))
            ->assertOk()
            ->assertSee('Bruna Prado')
            ->assertSee('(18) 99713-4115')
            ->assertSee('Limpeza de split')
            ->assertSee('Em negociação')
            ->assertDontSee('Só mandou oi')
            ->assertDontSee('Cliente de outra empresa')
            ->assertDontSee('Carlos Souza');
    }

    public function test_new_organization_has_no_fictitious_clients(): void
    {
        $this->get(route('clientes.index'))->assertOk()->assertDontSee('Carlos Souza');
    }

    public function test_search_and_filter_use_the_database(): void
    {
        Contact::factory()->for($this->organization)->create(['name' => 'Bruna Prado', 'wa_id' => '5518997134115', 'status' => 'Cliente ativo']);
        Contact::factory()->for($this->organization)->create(['name' => 'Diego Ramos', 'status' => 'Novo contato']);

        Livewire::test('pages::clients.index')
            ->set('search', '97134')
            ->assertSee('Bruna Prado')
            ->assertDontSee('Diego Ramos')
            ->set('search', '')
            ->call('setFilter', 'novos')
            ->assertSee('Diego Ramos')
            ->assertDontSee('Bruna Prado');
    }

    public function test_new_client_is_saved_as_a_contact(): void
    {
        $component = Livewire::test('pages::clients.form')
            ->set('name', 'Diego Ramos')
            ->set('phone', '(19) 99123-4567')
            ->set('email', 'Diego@Email.com')
            ->set('city', 'Campinas - SP')
            ->set('status', 'Em negociação')
            ->call('addAddress')
            ->set('otherAddresses.0.label', 'Loja')
            ->set('otherAddresses.0.address', 'Rua Conceição, 233')
            ->set('otherAddresses.0.neighborhood', 'Centro')
            ->call('save')
            ->assertHasNoErrors();

        $contact = $this->organization->contacts()->sole();
        $component->assertRedirect(route('clientes.show', $contact->id));

        $this->assertSame('5519991234567', $contact->wa_id);
        $this->assertSame('Diego Ramos', $contact->name);
        $this->assertSame('diego@email.com', $contact->email);
        $this->assertSame('Em negociação', $contact->status);
        $this->assertSame([['label' => 'Loja', 'address' => 'Rua Conceição, 233', 'neighborhood' => 'Centro', 'city' => null]], $contact->other_addresses);

        $this->get(route('clientes.show', $contact->id))->assertSee('Rua Conceição, 233 - Centro');
    }

    public function test_registering_a_number_that_already_wrote_reuses_the_contact(): void
    {
        $conversation = $this->conversationWithMessage(['name' => null, 'wa_id' => '551899713411'], 'Oi, quanto custa a limpeza?');

        Livewire::test('pages::clients.form')
            ->set('name', 'Bruna Prado')
            ->set('phone', '(18) 99971-3411')
            ->call('save')
            ->assertHasNoErrors();

        $contact = $this->organization->contacts()->sole();
        $this->assertSame($conversation->contact_id, $contact->id);
        $this->assertSame('Bruna Prado', $contact->name);
        $this->assertSame('551899713411', $contact->wa_id);

        $this->get(route('clientes.show', $contact->id))
            ->assertOk()
            ->assertSee('Oi, quanto custa a limpeza?');
    }

    public function test_phone_of_another_saved_client_is_refused(): void
    {
        Contact::factory()->for($this->organization)->create(['name' => 'Bruna Prado', 'wa_id' => '5518997134115']);

        Livewire::test('pages::clients.form')
            ->set('name', 'Outra pessoa')
            ->set('phone', '(18) 99713-4115')
            ->call('save')
            ->assertHasErrors(['phone']);

        $this->assertSame(1, $this->organization->contacts()->count());
    }

    public function test_edit_and_status_change_update_the_database(): void
    {
        $contact = Contact::factory()->for($this->organization)->create(['name' => 'Bruna Prado', 'wa_id' => '5518997134115']);

        Livewire::test('pages::clients.form', ['client' => $contact->id])
            ->assertSet('phone', '(18) 99713-4115')
            ->set('address', 'Rua das Flores, 10')
            ->set('phone', '(18) 99713-0000')
            ->call('save')
            ->assertHasNoErrors();

        $contact->refresh();
        $this->assertSame('Rua das Flores, 10', $contact->address);
        $this->assertSame('5518997130000', $contact->wa_id);

        Livewire::test('pages::clients.show', ['client' => $contact->id])
            ->call('setStatus', 'Cliente ativo')
            ->assertSee('Situação alterada para "Cliente ativo".');

        $this->assertSame('Cliente ativo', $contact->fresh()->status);
    }

    public function test_foreign_number_can_be_kept_when_editing(): void
    {
        $contact = Contact::factory()->for($this->organization)->create(['name' => 'Ana Costa', 'wa_id' => '351912345678']);

        Livewire::test('pages::clients.form', ['client' => $contact->id])
            ->assertSet('phone', '+351912345678')
            ->set('notes', 'Mora em Portugal.')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('351912345678', $contact->fresh()->wa_id);
        $this->assertSame('Mora em Portugal.', $contact->fresh()->notes);
    }

    public function test_detail_shows_real_conversations_and_quotes_without_fictitious_orders(): void
    {
        $conversation = $this->conversationWithMessage(['name' => 'Bruna Prado'], 'Pode vir amanhã?');
        Quote::factory()->for($this->organization)->create([
            'contact_id' => $conversation->contact_id,
            'conversation_id' => $conversation->id,
            'client_name' => 'Bruna Prado',
        ]);

        $this->get(route('clientes.show', $conversation->contact_id))
            ->assertOk()
            ->assertSee('Bruna Prado')
            ->assertSee('Pode vir amanhã?')
            ->assertSee('R$ 450,00')
            ->assertSee(route('orcamentos.create', ['cliente' => $conversation->contact_id, 'conversa' => $conversation->id]))
            ->assertSee('Nenhum serviço feito ou agendado ainda.');
    }

    public function test_whatsapp_and_call_links_use_the_dial_code_of_the_country(): void
    {
        $this->organization->update(['country' => 'MX']);
        $mexican = Contact::factory()->for($this->organization)->create(['name' => 'Lucía Torres', 'wa_id' => '5215512345678']);
        $spanish = Contact::factory()->for($this->organization)->create(['name' => 'Pablo Ruiz', 'wa_id' => '34612345678']);

        $this->get(route('clientes.show', $mexican->id))
            ->assertOk()
            ->assertSee('https://wa.me/525512345678', false)
            ->assertSee('tel:+525512345678', false)
            ->assertDontSee('wa.me/55', false);

        $this->get(route('clientes.show', $spanish->id))
            ->assertOk()
            ->assertSee('https://wa.me/34612345678', false)
            ->assertSee('tel:+34612345678', false);
    }

    public function test_unsaved_contact_and_other_organization_are_not_found(): void
    {
        $unsaved = Contact::factory()->for($this->organization)->create(['name' => null]);
        $foreign = Contact::factory()->create(['name' => 'Cliente de outra empresa']);

        $this->get(route('clientes.show', $unsaved->id))->assertNotFound();
        $this->get(route('clientes.show', $foreign->id))->assertNotFound();
    }

    public function test_messages_link_saved_contacts_to_their_client_page(): void
    {
        $saved = $this->conversationWithMessage(['name' => 'Bruna Prado'], 'Olá');
        $unsaved = $this->conversationWithMessage(['name' => null, 'profile_name' => 'Diego', 'wa_id' => '5519991234567'], 'Oi');

        $this->get(route('mensagens.show', $saved->id))
            ->assertSee(route('clientes.show', $saved->contact_id), false);

        $this->get(route('mensagens.show', $unsaved->id))
            ->assertSee(route('clientes.create', ['nome' => 'Diego', 'telefone' => '(19) 99123-4567']));
    }

    public function test_approved_quote_turns_the_contact_into_an_active_client(): void
    {
        $conversation = $this->conversationWithMessage(['name' => null, 'profile_name' => 'Diego'], 'Fechado!');
        $quote = Quote::factory()->for($this->organization)->create([
            'contact_id' => $conversation->contact_id,
            'conversation_id' => $conversation->id,
            'client_name' => 'Diego',
            'status' => 'Enviado',
            'sent_at' => now()->subDay(),
        ]);

        Livewire::test('pages::quotes.show', ['quote' => $quote->id])->call('approve');

        $contact = $conversation->contact->fresh();
        $this->assertSame('Cliente ativo', $contact->status);
        $this->assertSame('Diego', $contact->name);
    }

    /**
     * @param  array<string, mixed>  $contact
     */
    private function conversationWithMessage(array $contact, string $body): Conversation
    {
        $conversation = Conversation::factory()->for($this->account, 'whatsappAccount')->create();
        $conversation->contact->update($contact);
        Message::factory()->for($conversation)->create(['body' => $body, 'sent_at' => now()->subMinutes(10)]);

        return $conversation->refresh();
    }
}
