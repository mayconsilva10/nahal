<?php

namespace Tests\Feature;

use App\Enums\MessageDirection;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Organization;
use App\Models\Quote;
use App\Models\Service;
use App\Models\WhatsAppAccount;
use App\Support\Live\LiveQuoteRecipients;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class LiveQuotesTest extends TestCase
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

    public function test_list_shows_only_the_quotes_of_the_organization(): void
    {
        $contact = Contact::factory()->for($this->organization)->create(['name' => 'Bruna Prado']);
        Quote::factory()->for($this->organization)->for($contact)->create(['client_name' => 'Bruna Prado']);
        Quote::factory()->create(['client_name' => 'Cliente de outra empresa']);

        $this->get(route('orcamentos.index'))
            ->assertOk()
            ->assertSee('Bruna Prado')
            ->assertSee('R$ 450,00 em aberto')
            ->assertDontSee('Cliente de outra empresa')
            ->assertDontSee('Carlos Souza');
    }

    public function test_new_organization_sees_the_empty_list_and_no_fictitious_clients(): void
    {
        $this->get(route('orcamentos.index'))->assertOk()->assertDontSee('Carlos Souza');

        $this->get(route('orcamentos.create'))
            ->assertOk()
            ->assertSee('Ainda não há clientes')
            ->assertDontSee('Carlos Souza');
    }

    public function test_quote_from_a_conversation_is_saved_for_the_whatsapp_contact(): void
    {
        $conversation = $this->conversation(['name' => 'Bruna Prado']);
        $service = Service::factory()->for($this->organization)->create(['name' => 'Limpeza de split', 'price_type' => 'fixed', 'price' => 180, 'active' => true]);

        $component = Livewire::withQueryParams(['conversa' => $conversation->id])
            ->test('pages::quotes.form')
            ->assertSet('clientId', (string) $conversation->contact_id)
            ->assertSet('conversationId', $conversation->id)
            ->assertSee('conversa no WhatsApp')
            ->call('addCatalogItem', 'service', $service->id)
            ->call('incrementQuantity', 0)
            ->call('save')
            ->assertHasNoErrors();

        $quote = $this->organization->quotes()->sole();
        $component->assertRedirect(route('orcamentos.show', $quote->id));

        $this->assertSame($conversation->contact_id, $quote->contact_id);
        $this->assertSame($conversation->id, $quote->conversation_id);
        $this->assertSame('Bruna Prado', $quote->client_name);
        $this->assertSame('Rascunho', $quote->status);
        $this->assertSame([['type' => 'service', 'catalog_id' => $service->id, 'name' => 'Limpeza de split', 'quantity' => 2, 'unit_price' => 180]], $quote->items);
    }

    public function test_quote_from_a_conversation_is_sent_in_one_step_and_returns_to_the_conversation(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.QUOTE1']]])]);
        $conversation = $this->conversation(['name' => 'Bruna Prado']);

        $component = Livewire::withQueryParams(['conversa' => $conversation->id])
            ->test('pages::quotes.form')
            ->assertSee('Enviar para Bruna')
            ->assertSee('Só salvar, envio depois')
            ->assertSee(route('mensagens.show', $conversation->id))
            ->call('addCustomItem')
            ->set('items.0.name', 'Visita técnica')
            ->set('items.0.price', '90,00')
            ->call('saveAndSend')
            ->assertHasNoErrors();

        $component->assertRedirect(route('mensagens.show', $conversation->id));

        $quote = $this->organization->quotes()->sole();
        $this->assertSame('Enviado', $quote->status);
        $this->assertTrue($conversation->messages()->sole()->sent_by_system);

        $this->get(route('mensagens.show', $conversation->id))
            ->assertSee('Orçamento enviado para Bruna.')
            ->assertSee('data-orcamento-conversa="'.$quote->id.'"', false)
            ->assertSee(route('orcamentos.show', ['quote' => $quote->id, 'de' => 'conversa']), false);
    }

    public function test_one_step_send_keeps_the_draft_when_the_window_is_closed(): void
    {
        Http::preventStrayRequests();
        $conversation = Conversation::factory()->withClosedWindow()->for($this->account, 'whatsappAccount')->create();

        $component = Livewire::withQueryParams(['conversa' => $conversation->id])
            ->test('pages::quotes.form')
            ->assertSee('Faz mais de 24 horas')
            ->call('addCustomItem')
            ->set('items.0.name', 'Visita técnica')
            ->set('items.0.price', '90,00')
            ->call('saveAndSend');

        $quote = $this->organization->quotes()->sole();
        $component->assertRedirect(route('orcamentos.show', $quote->id));
        $this->assertSame('Rascunho', $quote->status);
        $this->assertDatabaseCount('messages', 0);

        $this->get(route('orcamentos.show', $quote->id))->assertSee('O orçamento foi salvo, mas não foi enviado');
    }

    public function test_quote_opened_from_the_conversation_goes_back_to_it(): void
    {
        $conversation = $this->conversation(['name' => 'Bruna Prado']);
        $quote = $this->quoteFor($conversation);

        Livewire::test('pages::quotes.show', ['quote' => $quote->id])->assertSet('cameFromConversation', false);

        Livewire::withQueryParams(['de' => 'conversa'])
            ->test('pages::quotes.show', ['quote' => $quote->id])
            ->assertSet('cameFromConversation', true)
            ->assertSeeHtml('href="'.route('mensagens.show', $conversation->id).'"');
    }

    public function test_client_is_found_by_name_or_phone_among_many_contacts(): void
    {
        Contact::factory()->for($this->organization)->count(30)
            ->sequence(fn ($sequence) => ['name' => 'Cliente '.$sequence->index, 'profile_name' => 'Perfil '.$sequence->index, 'wa_id' => '551130000'.str_pad((string) $sequence->index, 4, '0', STR_PAD_LEFT)])
            ->create();
        $bruna = Contact::factory()->for($this->organization)->create(['name' => 'Bruna Prado', 'wa_id' => '5518997134115']);
        Contact::factory()->create(['name' => 'Bruna de outra empresa']);

        $component = Livewire::test('pages::quotes.form')
            ->assertCount('clientResults', 8)
            ->set('clientSearch', 'bruna')
            ->assertCount('clientResults', 1)
            ->assertSee('Bruna Prado')
            ->assertDontSee('Bruna de outra empresa')
            ->set('clientSearch', '97134')
            ->assertCount('clientResults', 1)
            ->set('clientSearch', 'ninguém com esse nome')
            ->assertSee('Nenhum cliente com');

        $component->call('chooseClient', $bruna->id)
            ->assertSet('clientId', (string) $bruna->id)
            ->assertSet('clientSearch', '')
            ->assertSee('(18) 99713-4115')
            ->call('changeClient')
            ->assertSet('clientId', '');
    }

    public function test_recent_conversations_come_first_when_nothing_was_typed(): void
    {
        $old = $this->conversation(['name' => 'Antigo']);
        $old->update(['last_message_at' => now()->subWeek()]);
        $recent = $this->conversation(['name' => 'Recente']);

        $results = Livewire::test('pages::quotes.form')->get('clientResults');

        $this->assertSame([$recent->contact_id, $old->contact_id], array_column($results, 'id'));
    }

    public function test_client_from_another_organization_cannot_be_chosen(): void
    {
        $this->conversation(['name' => 'Bruna Prado']);
        $stranger = Contact::factory()->create(['name' => 'Outra empresa']);

        Livewire::test('pages::quotes.form')
            ->assertDontSee('Outra empresa')
            ->set('clientId', (string) $stranger->id)
            ->call('addCustomItem')
            ->set('items.0.name', 'Visita técnica')
            ->set('items.0.price', '90,00')
            ->call('save')
            ->assertHasErrors('clientId');

        $this->assertDatabaseCount('quotes', 0);
    }

    public function test_sending_delivers_the_quote_through_the_whatsapp_conversation(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.QUOTE1']]])]);
        $conversation = $this->conversation(['name' => 'Bruna Prado']);
        $quote = $this->quoteFor($conversation);

        Livewire::test('pages::quotes.show', ['quote' => $quote->id])
            ->call('send')
            ->assertSet('error', null)
            ->assertSee('Orçamento enviado pelo WhatsApp para Bruna Prado.');

        $this->assertSame('Enviado', $quote->fresh()->status);
        $this->assertNotNull($quote->fresh()->sent_at);

        $message = $conversation->messages()->sole();
        $this->assertSame(MessageDirection::Outbound, $message->direction);
        $this->assertStringContainsString('Total: R$ 450,00', $message->body);

        Http::assertSent(fn (Request $request): bool => $request['to'] === $conversation->contact->wa_id
            && str_contains($request['text']['body'], 'Olá, Bruna!'));
    }

    public function test_closed_service_window_blocks_sending_and_explains_why(): void
    {
        Http::preventStrayRequests();
        $conversation = Conversation::factory()->withClosedWindow()->for($this->account, 'whatsappAccount')->create();
        $quote = $this->quoteFor($conversation);

        Livewire::test('pages::quotes.show', ['quote' => $quote->id])
            ->assertSee('Faz mais de 24 horas')
            ->call('send')
            ->assertSet('error', LiveQuoteRecipients::WINDOW_CLOSED);

        $this->assertSame('Rascunho', $quote->fresh()->status);
        $this->assertDatabaseCount('messages', 0);
    }

    public function test_api_failure_keeps_the_quote_as_draft(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Erro', 'code' => 131000]], 400)]);
        $quote = $this->quoteFor($this->conversation());

        Livewire::test('pages::quotes.show', ['quote' => $quote->id])
            ->call('send')
            ->assertSet('error', LiveQuoteRecipients::REQUEST_FAILED);

        $this->assertSame('Rascunho', $quote->fresh()->status);
    }

    public function test_reminder_is_sent_and_waits_for_the_answer(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.REMIND1']]])]);
        $conversation = $this->conversation(['name' => 'Bruna Prado']);
        $quote = $this->quoteFor($conversation, ['status' => 'Enviado', 'sent_at' => now()->subDay()]);

        Livewire::test('pages::quotes.show', ['quote' => $quote->id])
            ->call('remind')
            ->assertSet('error', null);

        $this->assertSame('Aguardando resposta', $quote->fresh()->status);
        $this->assertStringContainsString('Passando para saber', $conversation->messages()->sole()->body);
    }

    public function test_approval_creates_the_service_order_in_the_database(): void
    {
        $conversation = $this->conversation(['name' => 'Bruna Prado', 'address' => 'Rua das Flores, 10', 'neighborhood' => 'Centro']);
        $quote = $this->quoteFor($conversation, [
            'status' => 'Enviado',
            'sent_at' => now()->subDay(),
            'items' => [
                ['type' => 'service', 'catalog_id' => null, 'name' => 'Instalação de split', 'quantity' => 1, 'unit_price' => 500.0],
                ['type' => 'product', 'catalog_id' => null, 'name' => 'Suporte metálico', 'quantity' => 2, 'unit_price' => 40.0],
            ],
        ]);

        Livewire::test('pages::quotes.show', ['quote' => $quote->id])
            ->assertSee('Já criar a ordem de serviço')
            ->call('approve')
            ->assertSee('ordem de serviço criada');

        $order = $this->organization->serviceOrders()->sole();
        $this->assertSame($conversation->contact_id, $order->contact_id);
        $this->assertSame($quote->id, $order->quote_id);
        $this->assertSame('Instalação de split', $order->service);
        $this->assertSame('Rua das Flores, 10 - Centro', $order->address);
        $this->assertSame(580.0, $order->total);
        $this->assertSame([['name' => 'Suporte metálico', 'quantity' => 2]], $order->materials);
        $this->assertSame('Aguardando execução', $order->status);
        $this->assertSame($order->id, $quote->fresh()->service_order_id);
    }

    public function test_refuse_cancel_duplicate_and_delete_change_the_database(): void
    {
        $conversation = $this->conversation();
        $refused = $this->quoteFor($conversation, ['status' => 'Enviado', 'sent_at' => now()->subDay()]);

        Livewire::test('pages::quotes.show', ['quote' => $refused->id])
            ->set('refusalReason', 'Achou caro')
            ->call('refuse');

        $this->assertSame('Recusado', $refused->fresh()->status);
        $this->assertSame('Achou caro', $refused->fresh()->refusal_reason);

        Livewire::test('pages::quotes.show', ['quote' => $refused->id])->call('duplicate');
        $copy = $this->organization->quotes()->latest('id')->first();
        $this->assertNotSame($refused->id, $copy->id);
        $this->assertSame('Rascunho', $copy->status);
        $this->assertSame($refused->contact_id, $copy->contact_id);

        Livewire::test('pages::quotes.show', ['quote' => $copy->id])
            ->call('deleteDraft')
            ->assertRedirect(route('orcamentos.index'));
        $this->assertModelMissing($copy);

        $waiting = $this->quoteFor($conversation, ['status' => 'Aguardando resposta', 'sent_at' => now()->subDay()]);
        Livewire::test('pages::quotes.show', ['quote' => $waiting->id])->call('cancel');
        $this->assertSame('Cancelado', $waiting->fresh()->status);
    }

    public function test_editing_a_sent_quote_returns_it_to_draft(): void
    {
        $quote = $this->quoteFor($this->conversation(), ['status' => 'Enviado', 'sent_at' => now()->subDay()]);

        Livewire::test('pages::quotes.form', ['quote' => $quote->id])
            ->set('items.0.price', '500,00')
            ->call('save')
            ->assertHasNoErrors();

        $quote->refresh();
        $this->assertSame('Rascunho', $quote->status);
        $this->assertNull($quote->sent_at);
        $this->assertEquals(500, $quote->items[0]['unit_price']);
    }

    public function test_sent_quotes_expire_after_the_validity(): void
    {
        $quote = $this->quoteFor($this->conversation(), ['status' => 'Enviado', 'sent_at' => now()->subDays(10), 'valid_until' => now()->subDay()]);
        $draft = $this->quoteFor($this->conversation(), ['valid_until' => now()->subDay()]);

        $this->get(route('orcamentos.show', $quote->id))->assertOk()->assertSee('O prazo de validade acabou sem resposta.');

        $this->assertSame('Expirado', $quote->fresh()->status);
        $this->assertSame('Rascunho', $draft->fresh()->status);
    }

    public function test_quote_of_another_organization_is_not_found(): void
    {
        $other = Quote::factory()->create();

        $this->get(route('orcamentos.show', $other->id))->assertNotFound();
        $this->get(route('orcamentos.edit', $other->id))->assertNotFound();
    }

    /**
     * @param  array<string, mixed>  $contact
     */
    private function conversation(array $contact = []): Conversation
    {
        $conversation = Conversation::factory()->for($this->account, 'whatsappAccount')->create();

        if ($contact !== []) {
            $conversation->contact->update($contact);
        }

        return $conversation;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function quoteFor(Conversation $conversation, array $attributes = []): Quote
    {
        return Quote::factory()->for($this->organization)->create([
            'contact_id' => $conversation->contact_id,
            'conversation_id' => $conversation->id,
            'client_name' => $conversation->contact->displayName(),
            ...$attributes,
        ]);
    }
}
