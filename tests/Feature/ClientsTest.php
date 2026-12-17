<?php

namespace Tests\Feature;

use App\Support\ClientOverview;
use App\Support\Demo\ClientRepository;
use App\Support\Demo\ConversationRepository;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class ClientsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::create(2026, 12, 12, 10, 0));
        $this->signIn();
    }

    public function test_list_shows_clients_by_latest_contact_with_key_information(): void
    {
        $this->get(route('clientes.index'))
            ->assertOk()
            ->assertSee('<title>Clientes · ServiceFlow</title>', false)
            ->assertSee('7 clientes')
            ->assertSeeInOrder(['Carlos Souza', 'Fernanda Lima', 'Patrícia Rocha', 'Roberto Alves', 'Juliana Mendes', 'Marcos Silva', 'Antônio Ferreira'])
            ->assertSee('(19) 99812-3344')
            ->assertSee('Instalação de ar-condicionado')
            ->assertSee('Em negociação')
            ->assertSee('Cliente ativo')
            ->assertSee('09:24')
            ->assertSee('Ontem')
            ->assertSee('Último contato')
            ->assertSee(route('clientes.show', 1), false)
            ->assertSee(route('clientes.create'), false);
    }

    public function test_filters_show_counts_and_narrow_the_list(): void
    {
        $component = Livewire::test('pages::clients.index')
            ->assertSeeInOrder(['Todos', '7', 'Novos', '1', 'Em negociação', '2', 'Ativos', '3', 'Inativos', '1']);

        $component->call('setFilter', 'inativos')
            ->assertSee('Antônio Ferreira')
            ->assertDontSee('Carlos Souza');

        $component->call('setFilter', 'negociacao')
            ->assertSee('Carlos Souza')
            ->assertSee('Juliana Mendes')
            ->assertDontSee('Fernanda Lima');

        $component->call('setFilter', 'invalido')->assertSet('filter', 'todos');
    }

    public function test_search_matches_name_phone_interest_and_neighborhood(): void
    {
        Livewire::test('pages::clients.index')
            ->set('search', 'cambuí')
            ->assertSee('Patrícia Rocha')
            ->assertDontSee('Carlos Souza')
            ->set('search', '99621')
            ->assertSee('Roberto Alves')
            ->assertDontSee('Patrícia Rocha')
            ->set('search', 'limpeza')
            ->assertSee('Fernanda Lima')
            ->assertSee('Marcos Silva')
            ->assertDontSee('Roberto Alves')
            ->set('search', 'geladeira')
            ->assertSee('Nenhum cliente encontrado')
            ->call('clearSearch')
            ->assertSet('search', '')
            ->assertSee('Antônio Ferreira');
    }

    public function test_empty_state_is_simulated(): void
    {
        $this->get(route('clientes.index', ['simular' => 'vazio']))
            ->assertOk()
            ->assertSee('Nenhum cliente ainda')
            ->assertSee('Cadastrar cliente');
    }

    public function test_detail_gathers_contact_addresses_conversations_quotes_services_and_history(): void
    {
        $this->get(route('clientes.show', 2))
            ->assertOk()
            ->assertSee('<title>Fernanda Lima · ServiceFlow</title>', false)
            ->assertSee('(19) 99734-5566')
            ->assertSee('fernanda.lima@email.com')
            ->assertSee('Av. Brasil, 560 - Guanabara - Campinas - SP')
            ->assertSee('Loja')
            ->assertSee('Rua Conceição, 233')
            ->assertSee('Tem dois aparelhos de 12.000 BTUs.')
            ->assertSee('Próximo compromisso')
            ->assertSee('Limpeza de ar-condicionado')
            ->assertSee('R$ 300,00')
            ->assertSee('Instalação de dois aparelhos split')
            ->assertSee('Histórico')
            ->assertSee('Mensagem recebida')
            ->assertSee('Orçamento enviado')
            ->assertSee('Serviço concluído')
            ->assertSee('Cliente cadastrado')
            ->assertSee(route('mensagens.show', 2), false)
            ->assertSee(route('clientes.edit', 2), false);
    }

    public function test_detail_links_to_conversation_and_new_quote(): void
    {
        $html = $this->get(route('clientes.show', 1))->getContent();

        $this->assertMatchesRegularExpression('/href="'.preg_quote(route('mensagens.show', 1), '/').'"[^>]*data-atalho="conversa"/', $html);
        $this->assertMatchesRegularExpression('/href="'.preg_quote(e(route('orcamentos.create', ['cliente' => 1, 'conversa' => 1])), '/').'"[^>]*data-atalho="orcamento"/', $html);
    }

    public function test_client_without_conversation_shows_empty_sections(): void
    {
        $this->get(route('clientes.show', 7))
            ->assertOk()
            ->assertSee('Nenhuma conversa pelo WhatsApp ainda.')
            ->assertSee('Nenhum serviço feito ou agendado ainda.')
            ->assertSee('data-atalho="whatsapp"', false)
            ->assertSee('https://wa.me/5519992118833', false);
    }

    public function test_unknown_client_returns_not_found(): void
    {
        $this->get('/clientes/999')->assertNotFound();
        $this->get('/clientes/999/editar')->assertNotFound();
    }

    public function test_status_can_be_changed_from_detail(): void
    {
        Livewire::test('pages::clients.show', ['client' => 7])
            ->call('setStatus', 'Cliente ativo')
            ->assertSee('Situação alterada para "Cliente ativo".')
            ->call('setStatus', 'Qualquer coisa');

        $this->assertSame('Cliente ativo', app(ClientRepository::class)->find(7)['status']);
    }

    public function test_new_client_requires_only_name_and_valid_whatsapp(): void
    {
        Livewire::test('pages::clients.form')
            ->call('save')
            ->assertHasErrors(['name' => 'required', 'phone' => 'required'])
            ->set('name', 'Bruna Teixeira')
            ->set('phone', '1999')
            ->set('email', 'não-é-email')
            ->call('save')
            ->assertHasErrors(['phone', 'email' => 'email'])
            ->assertSee('Informe o WhatsApp com DDD');
    }

    public function test_new_client_is_created_and_shown_in_list_and_detail(): void
    {
        Livewire::test('pages::clients.form')
            ->set('name', 'Bruna Teixeira')
            ->set('phone', '(19) 98765-4321')
            ->set('interest', 'Limpeza de ar-condicionado')
            ->call('addAddress')
            ->call('save')
            ->assertHasErrors(['otherAddresses.0.address' => 'required'])
            ->call('removeAddress', 0)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('clientes.show', 8));

        $client = app(ClientRepository::class)->find(8);
        $this->assertSame('Bruna Teixeira', $client['name']);
        $this->assertSame('Novo contato', $client['status']);
        $this->assertNull($client['email']);

        $this->get(route('clientes.show', 8))
            ->assertOk()
            ->assertSee('Bruna Teixeira')
            ->assertSee('Nenhum endereço ainda.')
            ->assertSee('Nenhum orçamento para este cliente.');

        $this->get(route('clientes.index'))->assertSee('Bruna Teixeira')->assertSee('8 clientes');
    }

    public function test_duplicate_whatsapp_is_rejected(): void
    {
        Livewire::test('pages::clients.form')
            ->set('name', 'Outro Carlos')
            ->set('phone', '(19) 99812-3344')
            ->call('save')
            ->assertHasErrors('phone')
            ->assertSee('Este WhatsApp já é de Carlos Souza.');
    }

    public function test_new_client_form_can_be_prefilled_from_a_conversation(): void
    {
        $this->get(route('clientes.create', ['nome' => 'Lucas Prado', 'telefone' => '(19) 99000-1122']))
            ->assertOk()
            ->assertSee('<title>Novo cliente · ServiceFlow</title>', false)
            ->assertSee('Lucas Prado')
            ->assertSee('(19) 99000-1122');
    }

    public function test_existing_client_can_be_edited(): void
    {
        $this->get(route('clientes.edit', 3))
            ->assertOk()
            ->assertSee('<title>Editar cliente · ServiceFlow</title>', false)
            ->assertSee('Roberto Alves');

        Livewire::test('pages::clients.form', ['client' => 3])
            ->assertSet('name', 'Roberto Alves')
            ->assertCount('otherAddresses', 1)
            ->set('email', 'Roberto.Alves@Email.com')
            ->set('notes', 'Portão azul.')
            ->set('status', 'Em negociação')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('clientes.show', 3));

        $client = app(ClientRepository::class)->find(3);
        $this->assertSame('roberto.alves@email.com', $client['email']);
        $this->assertSame('Portão azul.', $client['notes']);
        $this->assertSame('Em negociação', $client['status']);
        $this->assertSame('(19) 99621-7788', $client['phone']);
    }

    public function test_last_contact_follows_new_messages_in_the_conversation(): void
    {
        $overview = app(ClientOverview::class);
        $this->assertSame('Antônio Ferreira', $overview->list()->last()['name']);

        Carbon::setTestNow(Carbon::create(2026, 12, 12, 11, 0));
        app(ConversationRepository::class)->send(6, 'Oi Marcos, tudo certo com o aparelho?');

        $this->assertSame('Marcos Silva', $overview->list()->first()['name']);
    }
}
