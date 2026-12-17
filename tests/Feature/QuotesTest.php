<?php

namespace Tests\Feature;

use App\Support\Demo\ClientRepository;
use App\Support\Demo\ConversationRepository;
use App\Support\Demo\QuoteRepository;
use App\Support\Demo\ServiceOrderRepository;
use App\Support\Demo\ServiceRepository;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

class QuotesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->signIn();
    }

    public function test_list_shows_quotes_by_status_with_totals_and_links(): void
    {
        $this->get(route('orcamentos.index'))
            ->assertOk()
            ->assertSee('<title>Orçamentos · ServiceFlow</title>', false)
            ->assertSee('R$ 1.840,00 em aberto')
            ->assertSee('Carlos Souza')
            ->assertSee('R$ 530,00')
            ->assertSee('Instalação de ar-condicionado, Suporte metálico')
            ->assertSee('R$ 400,00')
            ->assertSee(route('orcamentos.show', 1), false)
            ->assertSee(route('orcamentos.create'), false)
            ->assertSeeInOrder(['Todos', '7', 'Rascunhos', '1', 'Enviados', '1', 'Aguardando resposta', '2', 'Aprovados', '1', 'Recusados', '1', 'Expirados ou cancelados', '1']);
    }

    public function test_filter_and_search_narrow_the_list(): void
    {
        $component = Livewire::test('pages::quotes.index')
            ->call('setFilter', 'aguardando')
            ->assertSee('Juliana Mendes')
            ->assertSee('Roberto Alves')
            ->assertDontSee('Fernanda Lima');

        $component->call('clearSearch')
            ->set('search', 'higienização')
            ->assertSee('Marcos Silva')
            ->assertDontSee('Carlos Souza');

        $component->set('search', 'xyz')
            ->assertSee('Nenhum orçamento encontrado')
            ->assertSee('Limpar busca e filtro');

        $component->call('setFilter', 'qualquer')->assertSet('filter', 'todos');
    }

    public function test_empty_state_can_be_simulated(): void
    {
        Livewire::withQueryParams(['simular' => 'vazio'])
            ->test('pages::quotes.index')
            ->assertSee('Nenhum orçamento ainda')
            ->assertSee('Criar orçamento');
    }

    public function test_totals_are_calculated_with_discount_limits(): void
    {
        $items = [
            ['quantity' => 1, 'unit_price' => 450.0],
            ['quantity' => 3, 'unit_price' => 60.0],
        ];

        $this->assertSame(['subtotal' => 630.0, 'discount' => 0.0, 'total' => 630.0], QuoteRepository::calculate($items));
        $this->assertSame(['subtotal' => 630.0, 'discount' => 30.0, 'total' => 600.0], QuoteRepository::calculate($items, 'amount', 30));
        $this->assertSame(['subtotal' => 630.0, 'discount' => 63.0, 'total' => 567.0], QuoteRepository::calculate($items, 'percent', 10));
        $this->assertSame(['subtotal' => 630.0, 'discount' => 630.0, 'total' => 0.0], QuoteRepository::calculate($items, 'amount', 900));
        $this->assertSame(['subtotal' => 630.0, 'discount' => 630.0, 'total' => 0.0], QuoteRepository::calculate($items, 'percent', 150));
        $this->assertSame(['subtotal' => 630.0, 'discount' => 0.0, 'total' => 630.0], QuoteRepository::calculate($items, 'amount', -10));
        $this->assertSame(['subtotal' => 99.9, 'discount' => 3.33, 'total' => 96.57], QuoteRepository::calculate([['quantity' => 3, 'unit_price' => 33.3]], 'percent', 3.333));

        $quotes = app(QuoteRepository::class);
        $this->assertSame(530.0, $quotes->total($quotes->find(1)));
        $this->assertSame(400.0, $quotes->total($quotes->find(7)));
    }

    public function test_create_from_conversation_prefills_client_and_suggests_requested_service(): void
    {
        Livewire::withQueryParams(['cliente' => 1, 'conversa' => 1])
            ->test('pages::quotes.form')
            ->assertSet('clientId', '1')
            ->assertSet('conversationId', 1)
            ->assertSee('conversa no WhatsApp')
            ->assertSee('Carlos pediu:')
            ->call('addCatalogItem', 'service', 1)
            ->assertSet('items.0.name', 'Instalação de ar-condicionado')
            ->assertSet('items.0.price', '450,00')
            ->assertSee('A partir de R$ 450,00. Ajuste se precisar.')
            ->assertDontSee('Carlos pediu:');
    }

    public function test_conversation_from_another_client_is_ignored(): void
    {
        Livewire::withQueryParams(['cliente' => 2, 'conversa' => 1])
            ->test('pages::quotes.form')
            ->assertSet('clientId', '2')
            ->assertSet('conversationId', null);

        Livewire::withQueryParams(['conversa' => 4])
            ->test('pages::quotes.form')
            ->assertSet('clientId', '3')
            ->assertSet('conversationId', 4);
    }

    public function test_picker_only_offers_active_catalog_items(): void
    {
        $component = Livewire::test('pages::quotes.form')
            ->call('openPicker')
            ->assertSee('Higienização completa')
            ->assertDontSee('Instalação de ar de janela')
            ->call('setPickerTab', 'products')
            ->assertSee('Suporte metálico')
            ->assertDontSee('Capa protetora para condensadora');

        $component->call('addCatalogItem', 'service', 11)
            ->call('addCatalogItem', 'product', 5)
            ->assertCount('items', 0);
    }

    public function test_totals_update_as_items_quantities_and_discount_change(): void
    {
        $component = Livewire::test('pages::quotes.form')
            ->call('addCatalogItem', 'service', 1)
            ->call('addCatalogItem', 'product', 1)
            ->assertSeeInOrder(['Subtotal', 'R$ 530,00', 'Desconto', 'R$ 0,00', 'Total', 'R$ 530,00'])
            ->call('addCatalogItem', 'product', 1)
            ->assertSet('items.1.quantity', 2)
            ->assertCount('items', 2)
            ->assertSeeInOrder(['Subtotal', 'R$ 610,00'])
            ->call('decrementQuantity', 1)
            ->call('decrementQuantity', 1)
            ->assertSet('items.1.quantity', 1)
            ->set('items.0.price', '500,00')
            ->assertSeeInOrder(['Subtotal', 'R$ 580,00', 'Total', 'R$ 580,00'])
            ->call('enableDiscount')
            ->assertSee('Desconto só com a sua autorização')
            ->set('discountValue', '80,00')
            ->assertSeeInOrder(['Subtotal', 'R$ 580,00', 'Desconto', '- R$ 80,00', 'Total', 'R$ 500,00'])
            ->set('discountType', 'percent')
            ->set('discountValue', '10')
            ->assertSeeInOrder(['Desconto', '- R$ 58,00', 'Total', 'R$ 522,00'])
            ->call('removeDiscount')
            ->assertSeeInOrder(['Total', 'R$ 580,00']);

        $component->call('removeItem', 0)
            ->assertCount('items', 1)
            ->assertSeeInOrder(['Total', 'R$ 80,00']);
    }

    public function test_save_requires_client_items_and_price_for_service_under_evaluation(): void
    {
        Livewire::test('pages::quotes.form')
            ->call('save')
            ->assertHasErrors(['clientId' => 'required', 'items' => 'required'])
            ->assertSee('Escolha para quem é o orçamento.')
            ->assertSee('Adicione pelo menos um serviço ou produto.');

        Livewire::test('pages::quotes.form')
            ->set('clientId', '2')
            ->call('addCatalogItem', 'service', 2)
            ->assertSet('items.0.price', '')
            ->assertSee('Sob avaliação: informe o valor combinado.')
            ->call('save')
            ->assertHasErrors(['items.0.price' => 'required'])
            ->assertSee('Informe o valor deste item.')
            ->set('items.0.price', 'abc')
            ->call('save')
            ->assertHasErrors(['items.0.price'])
            ->assertSee('Digite só o valor, por exemplo 450,00.');

        Livewire::test('pages::quotes.form')
            ->set('clientId', '2')
            ->call('addCustomItem')
            ->set('items.0.price', '60,00')
            ->call('save')
            ->assertHasErrors(['items.0.name' => 'required']);
    }

    public function test_discount_needs_authorization_and_cannot_exceed_subtotal(): void
    {
        $component = Livewire::test('pages::quotes.form')
            ->set('clientId', '1')
            ->call('addCatalogItem', 'service', 1)
            ->call('enableDiscount')
            ->set('discountValue', '50,00')
            ->call('save')
            ->assertHasErrors(['discountAuthorized' => 'accepted'])
            ->assertSee('Confirme que você autoriza este desconto.');

        $component->set('discountAuthorized', true)
            ->set('discountValue', '900,00')
            ->call('save')
            ->assertHasErrors(['discountValue'])
            ->assertSee('O desconto não pode ser maior que o subtotal (R$ 450,00).');

        $component->set('discountType', 'percent')
            ->set('discountValue', '120')
            ->call('save')
            ->assertHasErrors(['discountValue'])
            ->assertSee('O desconto não pode passar de 100%.');
    }

    public function test_saving_creates_a_draft_and_opens_the_detail(): void
    {
        Livewire::withQueryParams(['cliente' => 2, 'conversa' => 2])
            ->test('pages::quotes.form')
            ->call('addCatalogItem', 'service', 2)
            ->set('items.0.price', '160,00')
            ->call('incrementQuantity', 0)
            ->call('openPicker', 'products')
            ->call('addCatalogItem', 'product', 3)
            ->call('enableDiscount')
            ->set('discountValue', '20,00')
            ->set('discountReason', 'Cliente antigo')
            ->set('discountAuthorized', true)
            ->set('validityDays', 15)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('orcamentos.show', 8));

        $quotes = app(QuoteRepository::class);
        $quote = $quotes->find(8);

        $this->assertSame('Rascunho', $quote['status']);
        $this->assertSame('Fernanda Lima', $quote['client_name']);
        $this->assertSame(2, $quote['conversation_id']);
        $this->assertSame([
            ['type' => 'service', 'catalog_id' => 2, 'name' => 'Limpeza de ar-condicionado', 'quantity' => 2, 'unit_price' => 160.0],
            ['type' => 'product', 'catalog_id' => 3, 'name' => 'Controle remoto universal', 'quantity' => 1, 'unit_price' => 60.0],
        ], $quote['items']);
        $this->assertSame(['subtotal' => 380.0, 'discount' => 20.0, 'total' => 360.0], $quotes->summary($quote));
        $this->assertSame('Cliente antigo', $quote['discount_reason']);
        $this->assertTrue($quote['valid_until']->isSameDay(now()->addDays(15)));

        $this->get(route('orcamentos.show', 8))
            ->assertOk()
            ->assertSee('Orçamento salvo como rascunho.')
            ->assertSeeInOrder(['Subtotal', 'R$ 380,00', 'Desconto', 'Cliente antigo', '- R$ 20,00', 'Total', 'R$ 360,00'])
            ->assertSee('Enviar pelo WhatsApp');
    }

    public function test_detail_matches_the_mockup_and_previews_the_whatsapp_message(): void
    {
        $this->get(route('orcamentos.show', 1))
            ->assertOk()
            ->assertSee('<title>Orçamento de Carlos Souza · ServiceFlow</title>', false)
            ->assertSee('Cliente')
            ->assertSee('Carlos Souza')
            ->assertSee('Itens do orçamento')
            ->assertSeeInOrder(['Instalação de ar-condicionado', '1 un. × R$ 450,00', 'Suporte metálico', '1 un. × R$ 80,00'])
            ->assertSeeInOrder(['Subtotal', 'R$ 530,00', 'Desconto', 'R$ 0,00', 'Total', 'R$ 530,00'])
            ->assertSee('Enviar pelo WhatsApp')
            ->assertSee('Olá, Carlos! Segue o orçamento de Maycon Climatização:')
            ->assertSee(route('orcamentos.edit', 1), false)
            ->assertSee(route('mensagens.show', 1), false);

        $this->get(route('orcamentos.show', 99))->assertNotFound();
    }

    public function test_sending_marks_as_sent_and_posts_in_the_conversation(): void
    {
        Livewire::test('pages::quotes.show', ['quote' => 1])
            ->call('send')
            ->assertSee('Orçamento enviado pelo WhatsApp para Carlos Souza.')
            ->assertSee('Cliente aprovou')
            ->assertDontSee('Excluir rascunho');

        $this->assertSame('Enviado', app(QuoteRepository::class)->find(1)['status']);

        $lastMessage = app(ConversationRepository::class)->lastMessage(app(ConversationRepository::class)->find(1));
        $this->assertSame('business', $lastMessage['from']);
        $this->assertStringContainsString('Total: R$ 530,00', $lastMessage['body']);
    }

    public function test_send_failure_can_be_simulated_and_retried(): void
    {
        Livewire::withQueryParams(['simular' => 'falha-envio'])
            ->test('pages::quotes.show', ['quote' => 1])
            ->call('send')
            ->assertSee('Não foi possível enviar agora.')
            ->assertSee('Enviar pelo WhatsApp')
            ->call('send')
            ->assertSee('Orçamento enviado pelo WhatsApp');

        $this->assertSame('Enviado', app(QuoteRepository::class)->find(1)['status']);
    }

    public function test_reminder_moves_to_waiting_and_approval_generates_service_order(): void
    {
        $component = Livewire::test('pages::quotes.show', ['quote' => 2])
            ->call('remind')
            ->assertSee('Lembrete enviado.')
            ->assertSee('Cliente lembrado');

        $this->assertSame('Aguardando resposta', app(QuoteRepository::class)->find(2)['status']);

        $component->call('approve')
            ->assertSee('Orçamento aprovado e ordem de serviço criada.')
            ->assertSee('Ordem de serviço #8')
            ->assertSee('Aguardando execução');

        $quote = app(QuoteRepository::class)->find(2);
        $order = app(ServiceOrderRepository::class)->find(8);

        $this->assertSame('Aprovado', $quote['status']);
        $this->assertSame(8, $quote['service_order_id']);
        $this->assertSame(2, $order['quote_id']);
        $this->assertSame('Limpeza de ar-condicionado', $order['service']);
        $this->assertSame(300.0, $order['total']);
        $this->assertNull($order['scheduled_at']);
        $this->assertSame('Cliente ativo', app(ClientRepository::class)->find(2)['status']);

        $this->get(route('inicio'))->assertSee('Serviço aprovado sem data');
        $this->get(route('clientes.show', 2))->assertOk()->assertSee('Sem data');
    }

    public function test_approval_without_order_lets_you_generate_it_later(): void
    {
        $component = Livewire::test('pages::quotes.show', ['quote' => 3])
            ->set('generateOrderOnApproval', false)
            ->call('approve')
            ->assertSee('Gere a ordem de serviço quando quiser.')
            ->assertSee('Gerar ordem de serviço');

        $this->assertNull(app(QuoteRepository::class)->find(3)['service_order_id']);

        $component->call('generateServiceOrder')
            ->assertSee('Ver ordem de serviço');

        $this->assertSame('Instalação de ar-condicionado', app(ServiceOrderRepository::class)->find(8)['service']);
        $this->assertSame(710.0, app(ServiceOrderRepository::class)->find(8)['total']);
    }

    public function test_refusal_and_cancellation_close_the_quote_and_allow_a_new_one(): void
    {
        Livewire::test('pages::quotes.show', ['quote' => 4])
            ->set('refusalReason', 'Vai deixar para o mês que vem')
            ->call('refuse')
            ->assertSee('Orçamento marcado como recusado.')
            ->assertSee('Vai deixar para o mês que vem')
            ->assertSee('Fazer novo orçamento')
            ->assertDontSee('Cliente aprovou');

        Livewire::test('pages::quotes.show', ['quote' => 3])
            ->call('cancel')
            ->assertSee('Orçamento cancelado.')
            ->assertSee('Este orçamento foi cancelado.');

        $this->assertSame('Recusado', app(QuoteRepository::class)->find(4)['status']);
        $this->assertSame('Cancelado', app(QuoteRepository::class)->find(3)['status']);

        Livewire::test('pages::quotes.show', ['quote' => 4])
            ->call('duplicate')
            ->assertRedirect(route('orcamentos.edit', 8));

        $copy = app(QuoteRepository::class)->find(8);
        $this->assertSame('Rascunho', $copy['status']);
        $this->assertSame('Roberto Alves', $copy['client_name']);
        $this->assertSame(app(QuoteRepository::class)->find(4)['items'], $copy['items']);
    }

    public function test_actions_not_allowed_for_the_status_are_ignored(): void
    {
        Livewire::test('pages::quotes.show', ['quote' => 6])
            ->call('approve')
            ->call('send')
            ->call('cancel');

        $this->assertSame('Expirado', app(QuoteRepository::class)->find(6)['status']);

        $this->expectException(InvalidArgumentException::class);
        app(QuoteRepository::class)->approve(1);
    }

    public function test_draft_can_be_deleted(): void
    {
        Livewire::test('pages::quotes.show', ['quote' => 1])
            ->call('deleteDraft')
            ->assertRedirect(route('orcamentos.index'));

        $this->assertNull(app(QuoteRepository::class)->find(1));
    }

    public function test_editing_a_sent_quote_turns_it_back_into_a_draft(): void
    {
        Livewire::test('pages::quotes.form', ['quote' => 3])
            ->assertSet('clientId', '4')
            ->assertCount('items', 3)
            ->assertSee('Este orçamento já foi enviado.')
            ->assertSeeInOrder(['Total', 'R$ 710,00'])
            ->set('items.2.quantity', 5)
            ->assertSeeInOrder(['Total', 'R$ 830,00'])
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('orcamentos.show', 3));

        $quote = app(QuoteRepository::class)->find(3);
        $this->assertSame('Rascunho', $quote['status']);
        $this->assertNull($quote['sent_at']);
        $this->assertSame(830.0, app(QuoteRepository::class)->total($quote));
        $this->assertTrue($quote['created_at']->isSameDay(now()->subDays(3)));
    }

    public function test_closed_quotes_cannot_be_edited(): void
    {
        Livewire::test('pages::quotes.form', ['quote' => 5])
            ->assertRedirect(route('orcamentos.show', 5));

        $this->get(route('orcamentos.edit', 99))->assertNotFound();
    }

    public function test_home_and_client_detail_link_to_the_quote_detail(): void
    {
        $this->get(route('inicio'))
            ->assertSee(route('orcamentos.show', 1), false)
            ->assertSee(route('orcamentos.show', 3), false);

        $this->get(route('clientes.show', 1))
            ->assertSee(route('orcamentos.show', 1), false)
            ->assertSee(e(route('orcamentos.create', ['cliente' => 1, 'conversa' => 1])), false);
    }

    public function test_quote_items_come_from_the_active_catalog(): void
    {
        app(ServiceRepository::class)->toggleActive(4);

        Livewire::test('pages::quotes.form')
            ->call('openPicker')
            ->assertDontSee('Higienização completa')
            ->call('addCatalogItem', 'service', 4)
            ->assertCount('items', 0);
    }
}
